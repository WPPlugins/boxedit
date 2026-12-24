<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function boxedit_context() {
	if ( function_exists( 'is_network_admin' ) && is_network_admin() ) {
		return 'network';
	}
	if ( function_exists( 'is_user_admin' ) && is_user_admin() ) {
		return 'user';
	}
	return 'site';
}

function boxedit_valid_context( $context ) {
	return in_array( $context, array( 'site', 'network', 'user' ), true ) ? $context : 'site';
}

function boxedit_option_name( $name, $context ) {
	return 'boxedit_' . $name . ( 'site' === $context ? '' : '_' . $context );
}

function boxedit_get( $name, $context, $fallback = null ) {
	$key = boxedit_option_name( $name, $context );
	return 'site' === $context ? get_option( $key, $fallback ) : get_site_option( $key, $fallback );
}

function boxedit_put( $name, $context, $value, $autoload = true ) {
	$key = boxedit_option_name( $name, $context );
	$done = 'site' === $context ? update_option( $key, $value, $autoload ) : update_site_option( $key, $value );
	return $done || boxedit_get( $name, $context ) === $value;
}

function boxedit_drop( $name, $context ) {
	$key = boxedit_option_name( $name, $context );
	return 'site' === $context ? delete_option( $key ) : delete_site_option( $key );
}

const BOXEDIT_CAP = 'manage_boxedit';

function boxedit_manage_cap( $context ) {
	$cap = 'site' === $context ? BOXEDIT_CAP : 'manage_network_options';
	return (string) apply_filters( 'boxedit_capability', $cap, $context );
}

function boxedit_view_cap( $context ) {
	$cap = 'site' === $context ? 'read' : 'manage_network';
	return (string) apply_filters( 'boxedit_view_capability', $cap, $context );
}

function boxedit_can_manage( $context ) {
	return current_user_can( boxedit_manage_cap( $context ) );
}

function boxedit_admin_dir( $context ) {
	if ( 'network' === $context ) {
		return ABSPATH . 'wp-admin/network/';
	}
	if ( 'user' === $context ) {
		return ABSPATH . 'wp-admin/user/';
	}
	return ABSPATH . 'wp-admin/';
}

function boxedit_admin_url( $path, $context ) {
	if ( 'network' === $context ) {
		return network_admin_url( $path );
	}
	if ( 'user' === $context ) {
		return user_admin_url( $path );
	}
	return admin_url( $path );
}

function boxedit_absolute( $url, $context ) {
	$url = (string) $url;
	if ( '' === $url || preg_match( '#^[a-z][a-z0-9+.-]*:#i', $url ) || 0 === strpos( $url, '/' ) || 0 === strpos( $url, '#' ) ) {
		return $url;
	}
	return boxedit_admin_url( $url, $context );
}

function boxedit_paused() {
	if ( defined( 'BOXEDIT_DISABLE' ) && BOXEDIT_DISABLE ) {
		return true;
	}
	$context = boxedit_context();
	if ( boxedit_off_requested() && boxedit_can_manage( $context ) ) {
		return true;
	}
	return ! apply_filters( 'boxedit_active', true, $context );
}

function boxedit_user_roles() {
	$user = wp_get_current_user();
	return $user && $user->exists() ? array_values( (array) $user->roles ) : array();
}

function boxedit_view_opts( $context ) {
	return array(
		'roles'     => boxedit_user_roles(),
		'all_roles' => 'site' !== $context || ( is_multisite() && is_super_admin() ),
	);
}

function boxedit_short( $key ) {
	return substr( md5( (string) $key ), 0, 10 );
}

function boxedit_no_controls( $value ) {
	$value = (string) $value;
	$clean = preg_replace( '/\p{Cc}+/u', '', $value );
	return null === $clean ? (string) preg_replace( '/[\x00-\x1f\x7f]+/', '', $value ) : $clean;
}

function boxedit_text( $value, $max ) {
	$value = boxedit_no_controls( sanitize_text_field( is_scalar( $value ) ? (string) $value : '' ) );
	return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $max ) : substr( $value, 0, $max );
}

function boxedit_off_requested() {
	static $off = null;
	if ( null !== $off ) {
		return $off;
	}
	$nonce = isset( $_GET['boxedit_off'] ) ? sanitize_key( wp_unslash( $_GET['boxedit_off'] ) ) : '';
	$off   = false !== wp_verify_nonce( $nonce, 'boxedit-off' );
	return $off;
}

function boxedit_off_url() {
	return add_query_arg( 'boxedit_off', wp_create_nonce( 'boxedit-off' ) );
}

function boxedit_grant_cap( $allcaps ) {
	if ( ! empty( $allcaps['manage_options'] ) && ! isset( $allcaps[ BOXEDIT_CAP ] ) ) {
		$allcaps[ BOXEDIT_CAP ] = true;
	}
	return $allcaps;
}
add_filter( 'user_has_cap', 'boxedit_grant_cap' );

function boxedit_role_can( $role, $cap ) {
	$cap = (string) $cap;
	if ( '' === $cap || 'exist' === $cap ) {
		return true;
	}
	if ( ! $role instanceof WP_Role ) {
		return false;
	}
	if ( BOXEDIT_CAP === $cap && $role->has_cap( 'manage_options' ) ) {
		return true;
	}
	return $role->has_cap( $cap );
}

function boxedit_arranger_roles() {
	$out = array();
	foreach ( wp_roles()->role_objects as $name => $role ) {
		if ( boxedit_role_can( $role, BOXEDIT_CAP ) ) {
			$out[] = (string) $name;
		}
	}
	return $out;
}

function boxedit_set_arrangers( array $roles ) {
	foreach ( wp_roles()->role_objects as $name => $role ) {
		if ( $role->has_cap( 'manage_options' ) ) {
			$role->add_cap( BOXEDIT_CAP );
			continue;
		}
		if ( in_array( (string) $name, $roles, true ) ) {
			$role->add_cap( BOXEDIT_CAP );
		} elseif ( $role->has_cap( BOXEDIT_CAP ) ) {
			$role->remove_cap( BOXEDIT_CAP );
		}
	}
	return boxedit_arranger_roles();
}

function boxedit_activate() {
	$admin = get_role( 'administrator' );
	if ( $admin ) {
		$admin->add_cap( BOXEDIT_CAP );
	}
}

function boxedit_tree_for_role( array $tree, $role_name ) {
	$role = get_role( (string) $role_name );
	$out  = array(
		'nodes' => array(),
		'order' => array(),
	);
	foreach ( $tree['order'] as $key ) {
		$node = $tree['nodes'][ $key ] ?? null;
		if ( ! $node ) {
			continue;
		}
		if ( 'sep' === $node['type'] ) {
			$out['nodes'][ $key ] = $node;
			$out['order'][]       = $key;
			continue;
		}
		$kids = array();
		foreach ( (array) ( $node['children'] ?? array() ) as $child ) {
			if ( isset( $tree['nodes'][ $child ] ) && boxedit_role_can( $role, $tree['nodes'][ $child ]['cap'] ?? '' ) ) {
				$kids[]                 = $child;
				$out['nodes'][ $child ] = $tree['nodes'][ $child ];
			}
		}
		$own = boxedit_role_can( $role, $node['cap'] ?? '' );
		if ( 'm:users.php' === $key && ! $own ) {
			$node['label']        = __( 'Profile', 'boxedit' );
			$node['url']          = 'profile.php';
			$node['children']     = array();
			$out['nodes'][ $key ] = $node;
			$out['order'][]       = $key;
			continue;
		}
		if ( ! $own && ! $kids ) {
			continue;
		}
		$node['children'] = $kids;
		if ( ! $own && $kids ) {
			$node['url'] = $tree['nodes'][ $kids[0] ]['url'];
		}
		$out['nodes'][ $key ] = $node;
		$out['order'][]       = $key;
	}
	foreach ( $tree['nodes'] as $key => $node ) {
		if ( ! isset( $out['nodes'][ $key ] ) && 'sub' === $node['type'] && isset( $out['nodes'][ $node['parent'] ] ) && boxedit_role_can( $role, $node['cap'] ?? '' ) ) {
			$out['nodes'][ $key ] = $node;
		}
	}
	return $out;
}

function boxedit_role_viewable( $role_name, $user = null ) {
	$role = get_role( (string) $role_name );
	if ( ! $role ) {
		return false;
	}
	$user = $user instanceof WP_User ? $user : wp_get_current_user();
	if ( ! $user->exists() ) {
		return false;
	}
	if ( get_current_user_id() === $user->ID && user_can( $user, 'promote_users' ) ) {
		if ( ! function_exists( 'get_editable_roles' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}
		if ( array_key_exists( (string) $role_name, (array) get_editable_roles() ) ) {
			return true;
		}
	}
	foreach ( (array) $role->capabilities as $cap => $granted ) {
		if ( $granted && empty( $user->allcaps[ $cap ] ) && ! $user->has_cap( $cap ) ) {
			return false;
		}
	}
	return true;
}

function boxedit_viewable_roles() {
	if ( is_array( BoxEdit_State::$as_roles ) ) {
		return BoxEdit_State::$as_roles;
	}
	$out = array();
	foreach ( array_keys( wp_roles()->roles ) as $name ) {
		if ( boxedit_role_viewable( $name ) ) {
			$out[] = (string) $name;
		}
	}
	return $out;
}

function boxedit_become_role() {
	if ( ! is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
		return;
	}
	if ( ! isset( $GLOBALS['pagenow'] ) || 'admin.php' !== $GLOBALS['pagenow'] ) {
		return;
	}
	$nonce = isset( $_GET['boxedit_as_nonce'] ) ? sanitize_key( wp_unslash( $_GET['boxedit_as_nonce'] ) ) : '';
	if ( ! wp_verify_nonce( $nonce, 'boxedit-as' ) ) {
		return;
	}
	if ( ! current_user_can( boxedit_manage_cap( 'site' ) ) ) {
		return;
	}
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
	if ( 'boxedit' !== $page ) {
		return;
	}
	$role = isset( $_GET['boxedit_as'] ) ? sanitize_key( wp_unslash( $_GET['boxedit_as'] ) ) : '';
	if ( '' === $role || ! boxedit_role_viewable( $role ) ) {
		return;
	}
	$preview = isset( $_GET['boxedit_preview'] ) ? sanitize_key( wp_unslash( $_GET['boxedit_preview'] ) ) : '';
	$posted  = isset( $_POST['boxedit_layout'] ) ? wp_strip_all_tags( wp_unslash( $_POST['boxedit_layout'] ) ) : '';
	$real    = wp_get_current_user();

	BoxEdit_State::$as_key     = wp_create_nonce( 'boxedit-as' );
	BoxEdit_State::$as_roles   = boxedit_viewable_roles();
	BoxEdit_State::$as_preview = '1' === $preview;
	BoxEdit_State::$as_layout  = BoxEdit_State::$as_preview ? boxedit_decode_json( $posted ) : null;
	$view                      = new BoxEdit_Viewer( is_multisite() && is_super_admin( $real->ID ) ? 0 : $real->ID );
	$view->caps                = array( $role => true );
	$view->get_role_caps();
	$GLOBALS['current_user'] = $view; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- admin.php only, a role the user already holds or may assign
	BoxEdit_State::$as       = $role;
}
add_action( 'init', 'boxedit_become_role', 1 );

function boxedit_decode_json( $json ) {
	if ( ! is_string( $json ) || '' === $json || strlen( $json ) > 2000000 ) {
		return null;
	}
	$data = json_decode( $json, true );
	return is_array( $data ) ? $data : null;
}
