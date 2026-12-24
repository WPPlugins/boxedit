<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function boxedit_self() {
	global $self;
	if ( is_string( $self ) && '' !== $self ) {
		return $self;
	}
	$path = isset( $_SERVER['PHP_SELF'] ) ? sanitize_text_field( wp_unslash( $_SERVER['PHP_SELF'] ) ) : '';
	foreach ( array( '|^.*/wp-admin/network/|i', '|^.*/wp-admin/user/|i', '|^.*/wp-admin/|i', '|^.*/plugins/|i', '|^.*/mu-plugins/|i' ) as $pattern ) {
		$path = (string) preg_replace( $pattern, '', $path );
	}
	return $path;
}

function boxedit_current_key( array $tree, $parent_file, $submenu_file, $context ) {
	global $typenow, $plugin_page;
	$self = boxedit_self();
	$top  = '';
	foreach ( $tree['order'] as $key ) {
		$node = $tree['nodes'][ $key ];
		if ( 'top' !== $node['type'] ) {
			continue;
		}
		if ( ( $parent_file && $node['slug'] === $parent_file ) || ( empty( $typenow ) && $self === $node['slug'] ) ) {
			$top = $key;
			break;
		}
	}
	if ( '' === $top ) {
		return '';
	}
	$parent    = $tree['nodes'][ $top ];
	$menu_file = boxedit_file_part( $parent['slug'] );
	$self_type = ! empty( $typenow ) ? $self . '?post_type=' . $typenow : 'nothing';
	foreach ( $parent['children'] as $child ) {
		$slug = $tree['nodes'][ $child ]['slug'];
		if ( null !== $submenu_file ) {
			if ( $submenu_file === $slug ) {
				return $child;
			}
			continue;
		}
		if ( ( ! isset( $plugin_page ) && $self === $slug )
			|| ( isset( $plugin_page ) && $plugin_page === $slug
				&& ( $parent['slug'] === $self_type || $parent['slug'] === $self || ! file_exists( boxedit_admin_dir( $context ) . $menu_file ) ) )
		) {
			return $child;
		}
	}
	return $top;
}

function boxedit_title_tags() {
	$common = array(
		'class'       => true,
		'id'          => true,
		'title'       => true,
		'style'       => true,
		'role'        => true,
		'aria-hidden' => true,
		'aria-label'  => true,
		'data-*'      => true,
	);
	$tags   = array();
	foreach ( array( 'span', 'b', 'strong', 'em', 'i', 'small', 'sup', 'sub', 'br', 'abbr', 'code', 'mark', 'div' ) as $tag ) {
		$tags[ $tag ] = $common;
	}
	$tags['img'] = array_merge(
		$common,
		array(
			'src'    => true,
			'alt'    => true,
			'width'  => true,
			'height' => true,
		)
	);
	return $tags;
}

function boxedit_title_html( array $node, array $set ) {
	$badge = isset( $node['badge'] ) && '' !== $node['badge'] ? ' ' . wp_kses( $node['badge'], boxedit_title_tags() ) : '';
	if ( isset( $set['label'] ) && '' !== $set['label'] ) {
		return esc_html( $set['label'] ) . $badge;
	}
	return isset( $node['raw'] ) ? wp_kses( $node['raw'], boxedit_title_tags() ) : esc_html( $node['label'] );
}

function boxedit_plain_label( array $node, array $set ) {
	return isset( $set['label'] ) && '' !== $set['label'] ? $set['label'] : $node['label'];
}

function boxedit_emit_slug( $url, $context ) {
	$url    = boxedit_absolute( $url, $context );
	$scheme = preg_match( '#^([a-z][a-z0-9+.-]*):#i', $url, $m ) ? strtolower( $m[1] ) : '';
	if ( '' !== $scheme && ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
		return '';
	}
	return esc_attr( $url );
}

function boxedit_item_link( array $item ) {
	if ( ! empty( $item['children'] ) ) {
		return $item['children'][0]['node']['url'];
	}
	return $item['node']['url'];
}

function boxedit_strip_edge_classes( $classes ) {
	return trim( (string) preg_replace( '/\bmenu-top-(first|last)\b/', '', (string) $classes ) );
}

function boxedit_edge_classes( array $menu ) {
	$keys  = array_keys( $menu );
	$count = count( $keys );
	$open  = true;
	foreach ( $keys as $i => $k ) {
		$row = $menu[ $k ];
		$cls = isset( $row[4] ) ? (string) $row[4] : '';
		if ( false !== strpos( $cls, 'wp-menu-separator' ) || false !== strpos( $cls, 'boxedit-head' ) ) {
			$open = true;
			continue;
		}
		if ( $open ) {
			$menu[ $k ][4] = trim( $cls . ' menu-top-first' );
			$open          = false;
		}
		$next = $i + 1 < $count ? (string) ( isset( $menu[ $keys[ $i + 1 ] ][4] ) ? $menu[ $keys[ $i + 1 ] ][4] : '' ) : 'wp-menu-separator';
		if ( false !== strpos( $next, 'wp-menu-separator' ) || false !== strpos( $next, 'boxedit-head' ) ) {
			$menu[ $k ][4] = trim( $menu[ $k ][4] . ' menu-top-last' );
		}
	}
	return $menu;
}

function boxedit_build( array $tree, array $effective, $current, $context, $is_manager ) {
	$menu  = array();
	$sub   = array();
	$where = array();
	$first = true;
	foreach ( $effective as $entry ) {
		$box   = $entry['box'];
		$bid   = boxedit_box_id( $box['id'] );
		$color = 'boxedit-c-' . $bid;
		$label = isset( $box['label'] ) ? trim( (string) $box['label'] ) : '';
		if ( 'fold' === $box['mode'] ) {
			$slug = 'boxedit-box-' . $bid;
			$rows = array();
			foreach ( $entry['items'] as $item ) {
				$own                   = boxedit_emit_slug( $item['node']['url'], $context );
				$rows[]                = array( boxedit_title_html( $item['node'], $item['set'] ), 'exist', $own, boxedit_plain_label( $item['node'], $item['set'] ), 'boxedit-fold-item' );
				$where[ $item['key'] ] = array( $slug, $own );
				foreach ( $item['children'] as $kid ) {
					$cs                   = boxedit_emit_slug( $kid['node']['url'], $context );
					$rows[]               = array( boxedit_title_html( $kid['node'], $kid['set'] ), 'exist', $cs, boxedit_plain_label( $kid['node'], $kid['set'] ), 'boxedit-fold-child' );
					$where[ $kid['key'] ] = array( $slug, $cs );
				}
			}
			$name = '' !== $label ? $label : __( 'Menu', 'boxedit' );
			if ( ! $first ) {
				$menu[] = array( '', 'read', 'separator-boxedit-' . $bid, '', 'wp-menu-separator' );
			}
			$fold_icon    = boxedit_icon_ok( $box['icon'] );
			$menu[]       = array( esc_html( $name ), 'exist', $slug, esc_html( $name ), 'menu-top boxedit-fold ' . $color, $slug, '' !== $fold_icon ? $fold_icon : 'dashicons-category' );
			$sub[ $slug ] = $rows;
			$first        = false;
			continue;
		}
		if ( 'section' === $box['mode'] && '' !== $label ) {
			$menu[] = array( esc_html( $label ), 'do_not_allow', 'boxedit-head-' . $bid, '', 'boxedit-head ' . $color, 'boxedit-head-' . $bid, '' );
		} elseif ( ! $first ) {
			$menu[] = array( '', 'read', 'separator-boxedit-' . $bid, '', 'wp-menu-separator' );
		}
		$first = false;
		foreach ( $entry['items'] as $item ) {
			$node  = $item['node'];
			$extra = ' ' . $color . ( ! empty( $item['set']['color'] ) ? ' boxedit-k-' . boxedit_short( $item['key'] ) : '' );
			if ( 'top' === $node['type'] ) {
				$row    = boxedit_pad_row( $node['row'], 7 );
				$row[0] = boxedit_title_html( $node, $item['set'] );
				$row[1] = 'exist';
				$row[4] = trim( boxedit_strip_edge_classes( $row[4] ) . $extra );
				if ( ! empty( $item['set']['icon'] ) && '' !== boxedit_icon_ok( $item['set']['icon'] ) ) {
					$row[6] = boxedit_icon_ok( $item['set']['icon'] );
				} elseif ( 0 === strpos( (string) $row[6], 'data:' ) && '' === boxedit_icon_ok( $row[6] ) ) {
					$row[6] = 'dashicons-admin-generic';
				}
				$slug = (string) $row[2];
				$rows = array();
				foreach ( $item['children'] as $kid ) {
					$cn = $kid['node'];
					if ( 'sub' === $cn['type'] && $cn['parent'] === $item['key'] ) {
						$crow = boxedit_pad_row( $cn['row'], 4 );
						if ( ! boxedit_href_ok( (string) $crow[2], $slug ) ) {
							continue;
						}
						$crow[0]              = boxedit_title_html( $cn, $kid['set'] );
						$crow[1]              = 'exist';
						$rows[]               = $crow;
						$where[ $kid['key'] ] = array( $slug, (string) $crow[2] );
					} else {
						$cs                   = boxedit_emit_slug( $cn['url'], $context );
						$rows[]               = array( boxedit_title_html( $cn, $kid['set'] ), 'exist', $cs, boxedit_plain_label( $cn, $kid['set'] ), 'boxedit-moved' );
						$where[ $kid['key'] ] = array( $slug, $cs );
					}
				}
				if ( ! $rows && ! boxedit_href_ok( $slug, 'admin.php' ) ) {
					continue;
				}
				$menu[] = $row;
				if ( $rows ) {
					$sub[ $slug ] = $rows;
				}
				$where[ $item['key'] ] = array( $slug, null );
				continue;
			}
			$own   = boxedit_emit_slug( $node['url'], $context );
			$id    = 'boxedit-item-' . boxedit_short( $item['key'] );
			$icon  = ! empty( $item['set']['icon'] ) ? boxedit_icon_ok( $item['set']['icon'] ) : '';
			$icon  = '' !== $icon ? $icon : 'dashicons-admin-generic';
			$title = boxedit_title_html( $node, $item['set'] );
			$plain = boxedit_plain_label( $node, $item['set'] );
			if ( $item['children'] ) {
				$rows = array( array( $title, 'exist', $own, $plain, '' ) );
				foreach ( $item['children'] as $kid ) {
					$cs                   = boxedit_emit_slug( $kid['node']['url'], $context );
					$rows[]               = array( boxedit_title_html( $kid['node'], $kid['set'] ), 'exist', $cs, boxedit_plain_label( $kid['node'], $kid['set'] ), 'boxedit-moved' );
					$where[ $kid['key'] ] = array( $id, $cs );
				}
				$menu[]                = array( $title, 'exist', $id, $plain, 'menu-top boxedit-promoted' . $extra, $id, $icon );
				$sub[ $id ]            = $rows;
				$where[ $item['key'] ] = array( $id, $own );
			} else {
				$menu[]                = array( $title, 'exist', $own, $plain, 'menu-top boxedit-promoted' . $extra, $id, $icon );
				$where[ $item['key'] ] = array( $own, null );
			}
		}
	}
	if ( $is_manager ) {
		$menu = boxedit_keep_door( $tree, $menu, $sub, $where );
	}
	$parent_file  = null;
	$submenu_file = null;
	if ( '' !== $current && isset( $where[ $current ] ) ) {
		$parent_file  = $where[ $current ][0];
		$submenu_file = $where[ $current ][1];
	} elseif ( '' !== $current && ! empty( $tree['nodes'][ $current ]['parent'] ) && isset( $where[ $tree['nodes'][ $current ]['parent'] ] ) ) {
		$parent_file  = $where[ $tree['nodes'][ $current ]['parent'] ][0];
		$submenu_file = '';
	}
	return array(
		'menu'         => boxedit_edge_classes( array_values( $menu ) ),
		'submenu'      => $sub,
		'parent_file'  => $parent_file,
		'submenu_file' => $submenu_file,
		'where'        => $where,
	);
}

function boxedit_keep_door( array $tree, array $menu, array &$sub, array &$where ) {
	$door = 'm:boxedit';
	if ( isset( $where[ $door ] ) || ! isset( $tree['nodes'][ $door ] ) ) {
		return $menu;
	}
	foreach ( $tree['nodes'][ $door ]['children'] as $child ) {
		if ( isset( $where[ $child ] ) ) {
			return $menu;
		}
	}
	$node   = $tree['nodes'][ $door ];
	$row    = boxedit_pad_row( $node['row'], 7 );
	$menu[] = array( '', 'read', 'separator-boxedit-door', '', 'wp-menu-separator' );
	$menu[] = $row;
	$rows   = array();
	foreach ( $node['children'] as $child ) {
		$cn   = $tree['nodes'][ $child ];
		$crow = boxedit_pad_row( $cn['row'], 4 );
		if ( ! boxedit_href_ok( (string) $crow[2], (string) $row[2] ) ) {
			continue;
		}
		$crow[0]         = boxedit_title_html( $cn, array() );
		$rows[]          = $crow;
		$where[ $child ] = array( $row[2], (string) $cn['slug'] );
	}
	if ( $rows ) {
		$sub[ $row[2] ] = $rows;
	}
	$where[ $door ] = array( $row[2], null );
	return $menu;
}

function boxedit_submenu_file( $submenu_file, $parent_file = '' ) {
	global $menu, $submenu;
	if ( BoxEdit_State::$active || BoxEdit_State::$done || ! is_array( $menu ) ) {
		return $submenu_file;
	}
	$context = boxedit_context();
	try {
		$tree = boxedit_nodes( $menu, $submenu, $context );
	} catch ( Throwable $e ) {
		return $submenu_file;
	}
	BoxEdit_State::$tree = $tree;
	if ( '' === BoxEdit_State::$as && current_user_can( 'site' === $context ? 'manage_options' : 'manage_network_options' ) ) {
		boxedit_registry_remember( $tree, $context );
	}
	if ( boxedit_paused() ) {
		return $submenu_file;
	}
	$layout = boxedit_get_layout( $context );
	if ( ! boxedit_has_layout( $layout ) ) {
		return $submenu_file;
	}
	try {
		$effective = boxedit_effective( $tree, $layout, boxedit_view_opts( $context ) );
		$current   = boxedit_current_key( $tree, $parent_file, $submenu_file, $context );
		$built     = boxedit_build( $tree, $effective, $current, $context, boxedit_can_manage( $context ) );
		$built     = apply_filters( 'boxedit_built_menu', $built, $tree, $layout, $context );
	} catch ( Throwable $e ) {
		return $submenu_file;
	}
	if ( empty( $built['menu'] ) || ! is_array( $built['menu'] ) ) {
		return $submenu_file;
	}
	BoxEdit_State::$saved  = array(
		'menu'         => $menu,
		'submenu'      => $submenu,
		'parent_file'  => isset( $GLOBALS['parent_file'] ) ? $GLOBALS['parent_file'] : null,
		'submenu_file' => $submenu_file,
	);
	BoxEdit_State::$built  = $built;
	BoxEdit_State::$active = true;
	$menu                  = $built['menu']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- side menu swap, restored on adminmenu
	$submenu               = $built['submenu']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- side menu swap, restored on adminmenu
	if ( null !== $built['parent_file'] ) {
		$GLOBALS['parent_file'] = $built['parent_file']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- side menu swap, restored on adminmenu
		return null === $built['submenu_file'] ? '' : $built['submenu_file'];
	}
	return $submenu_file;
}
add_filter( 'submenu_file', 'boxedit_submenu_file', PHP_INT_MAX, 2 );

function boxedit_restore() {
	if ( ! BoxEdit_State::$active ) {
		BoxEdit_State::$done = true;
		return;
	}
	global $menu, $submenu;
	$saved                   = BoxEdit_State::$saved;
	$menu                    = $saved['menu']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- side menu swap, restored on adminmenu
	$submenu                 = $saved['submenu']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- side menu swap, restored on adminmenu
	$GLOBALS['parent_file']  = $saved['parent_file']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- side menu swap, restored on adminmenu
	$GLOBALS['submenu_file'] = $saved['submenu_file']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- side menu swap, restored on adminmenu
	BoxEdit_State::$active   = false;
	BoxEdit_State::$done     = true;
}
add_action( 'adminmenu', 'boxedit_restore', -999999 );

function boxedit_hex_rgb( $hex ) {
	$hex = ltrim( (string) $hex, '#' );
	if ( 3 === strlen( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	if ( ! preg_match( '/^[0-9a-f]{6}$/i', $hex ) ) {
		return array( 71, 85, 105 );
	}
	return array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) );
}

function boxedit_mix( $hex, $with, $share ) {
	$a = boxedit_hex_rgb( $hex );
	$b = boxedit_hex_rgb( $with );
	$c = array();
	for ( $i = 0; $i < 3; $i++ ) {
		$c[] = (int) round( $a[ $i ] * ( 1 - $share ) + $b[ $i ] * $share );
	}
	return sprintf( '#%02x%02x%02x', $c[0], $c[1], $c[2] );
}

function boxedit_luminance( $hex ) {
	$lum = array();
	foreach ( boxedit_hex_rgb( $hex ) as $v ) {
		$v     = $v / 255;
		$lum[] = $v <= 0.03928 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 );
	}
	return 0.2126 * $lum[0] + 0.7152 * $lum[1] + 0.0722 * $lum[2];
}

function boxedit_ink( $hex ) {
	$l     = boxedit_luminance( $hex );
	$white = 1.05 / ( $l + 0.05 );
	$dark  = ( $l + 0.05 ) / ( boxedit_luminance( '#111827' ) + 0.05 );
	return $white >= $dark ? '#ffffff' : '#111827';
}

function boxedit_css_string( $text ) {
	$text = (string) $text;
	$out  = '';
	$len  = function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : strlen( $text );
	for ( $i = 0; $i < $len; $i++ ) {
		$ch = function_exists( 'mb_substr' ) ? mb_substr( $text, $i, 1, 'UTF-8' ) : $text[ $i ];
		if ( preg_match( '/^[A-Za-z0-9 ]$/', $ch ) ) {
			$out .= $ch;
			continue;
		}
		$code = function_exists( 'mb_ord' ) ? mb_ord( $ch, 'UTF-8' ) : boxedit_utf8_ord( $ch );
		$out .= '\\' . dechex( (int) $code ) . ' ';
	}
	return '"' . $out . '"';
}

function boxedit_utf8_ord( $ch ) {
	$b = array_values( (array) unpack( 'C*', (string) $ch ) );
	switch ( count( $b ) ) {
		case 2:
			return ( ( $b[0] & 0x1F ) << 6 ) | ( $b[1] & 0x3F );
		case 3:
			return ( ( $b[0] & 0x0F ) << 12 ) | ( ( $b[1] & 0x3F ) << 6 ) | ( $b[2] & 0x3F );
		case 4:
			return ( ( $b[0] & 0x07 ) << 18 ) | ( ( $b[1] & 0x3F ) << 12 ) | ( ( $b[2] & 0x3F ) << 6 ) | ( $b[3] & 0x3F );
	}
	return isset( $b[0] ) ? (int) $b[0] : 0;
}

function boxedit_css_id( $id ) {
	$id = str_replace( array( '.', ':' ), array( '\\.', '\\:' ), (string) preg_replace( '|[^a-zA-Z0-9_:.]|', '-', (string) $id ) );
	return preg_match( '/^(-?)([0-9])(.*)$/s', $id, $m ) ? $m[1] . '\\3' . $m[2] . ' ' . $m[3] : $id;
}

function boxedit_scheme() {
	$scheme = (string) get_user_option( 'admin_color' );
	return '' === $scheme ? 'fresh' : $scheme;
}

function boxedit_dashicon_codes() {
	return boxedit_dashicon_list();
}

function boxedit_sidebar_css( array $layout, array $registry ) {
	$scheme = boxedit_scheme();
	$dark   = in_array( $scheme, array( 'fresh', 'modern', 'midnight', 'coffee', 'ectoplasm', 'ocean' ), true );
	$light  = 'light' === $scheme;
	$tint   = ! empty( $layout['tint'] ) && ( $dark || $light );
	$text   = $light ? '#50575e' : 'rgba(240,246,252,.72)';
	$css    = '#adminmenu li.boxedit-head::before{color:' . $text . '}';
	foreach ( (array) $layout['boxes'] as $box ) {
		$bid   = boxedit_box_id( $box['id'] );
		$tone  = boxedit_sanitize_color( $box['color'] );
		$label = trim( (string) $box['label'] );
		if ( 'section' === $box['mode'] && '' !== $label ) {
			$css .= '#adminmenu li#boxedit-head-' . $bid . '::before{content:' . boxedit_css_string( html_entity_decode( $label, ENT_QUOTES, 'UTF-8' ) ) . '}';
		}
		if ( $tint && '' !== $tone ) {
			$shade = $light ? boxedit_mix( $tone, '#000000', 0.1 ) : boxedit_mix( $tone, '#ffffff', 0.42 );
			$css  .= '#adminmenu li#boxedit-head-' . $bid . '::before{color:' . $shade . '}';
			$css  .= '#adminmenu li#boxedit-head-' . $bid . '::after{background:' . $shade . '}';
			$css  .= '#adminmenu li.boxedit-c-' . $bid . ':not(.current):not(.wp-has-current-submenu) div.wp-menu-image,#adminmenu li.boxedit-c-' . $bid . ':not(.current):not(.wp-has-current-submenu) div.wp-menu-image::before{color:' . $shade . '}';
		}
	}
	$codes = null;
	foreach ( (array) $layout['items'] as $key => $set ) {
		$tone = boxedit_sanitize_color( isset( $set['color'] ) ? $set['color'] : '' );
		if ( '' !== $tone && ( $dark || $light ) ) {
			$shade = $light ? boxedit_mix( $tone, '#000000', 0.1 ) : boxedit_mix( $tone, '#ffffff', 0.42 );
			$kid   = boxedit_short( $key );
			$css  .= '#adminmenu li.boxedit-k-' . $kid . ':not(.current):not(.wp-has-current-submenu) div.wp-menu-image,#adminmenu li.boxedit-k-' . $kid . ':not(.current):not(.wp-has-current-submenu) div.wp-menu-image::before{color:' . $shade . '}';
		}
		if ( empty( $set['icon'] ) || 0 !== strpos( $set['icon'], 'dashicons-' ) || empty( $registry[ $key ]['id'] ) || 'top' !== ( isset( $registry[ $key ]['type'] ) ? $registry[ $key ]['type'] : '' ) ) {
			continue;
		}
		$orig = isset( $registry[ $key ]['icon'] ) ? (string) $registry[ $key ]['icon'] : '';
		if ( '' !== $orig && 'none' !== $orig && 'div' !== $orig ) {
			continue;
		}
		if ( null === $codes ) {
			$codes = boxedit_dashicon_codes();
		}
		if ( empty( $codes[ $set['icon'] ] ) ) {
			continue;
		}
		$id   = boxedit_css_id( $registry[ $key ]['id'] );
		$css .= '#adminmenu li#' . $id . ' div.wp-menu-image{background-image:none!important}';
		$css .= '#adminmenu li#' . $id . ' div.wp-menu-image::before{content:"\\' . $codes[ $set['icon'] ] . '"!important;font-family:dashicons!important;font-size:20px!important;background:none!important}';
	}
	return $css;
}

function boxedit_svg_masks( array $layout, $context ) {
	global $menu, $submenu;
	$scheme = boxedit_scheme();
	$light  = 'light' === $scheme;
	if ( ! $light && ! in_array( $scheme, array( 'fresh', 'modern', 'midnight', 'coffee', 'ectoplasm', 'ocean' ), true ) ) {
		return '';
	}
	if ( ! is_array( $menu ) ) {
		return '';
	}
	$found = false;
	foreach ( $menu as $row ) {
		if ( isset( $row[6] ) && 0 === strpos( (string) $row[6], 'data:image/svg+xml;base64,' ) ) {
			$found = true;
			break;
		}
	}
	foreach ( array_merge( (array) $layout['items'], (array) $layout['boxes'] ) as $set ) {
		if ( ! empty( $set['icon'] ) && 0 === strpos( (string) $set['icon'], 'data:image/svg+xml;base64,' ) ) {
			$found = true;
			break;
		}
	}
	if ( ! $found ) {
		return '';
	}
	try {
		$tree      = boxedit_nodes( $menu, is_array( $submenu ) ? $submenu : array(), $context );
		$effective = boxedit_effective( $tree, $layout, boxedit_view_opts( $context ) );
	} catch ( Throwable $e ) {
		return '';
	}
	$paint = array();
	foreach ( $effective as $entry ) {
		$box      = $entry['box'];
		$box_tone = empty( $layout['tint'] ) ? '' : boxedit_sanitize_color( $box['color'] );
		if ( 'fold' === $box['mode'] ) {
			$paint[] = array( 'boxedit-box-' . boxedit_box_id( $box['id'] ), boxedit_icon_ok( $box['icon'] ), $box_tone );
			continue;
		}
		foreach ( $entry['items'] as $item ) {
			if ( 'top' !== $item['node']['type'] ) {
				continue;
			}
			$row     = boxedit_pad_row( $item['node']['row'], 7 );
			$own     = empty( $item['set']['icon'] ) ? '' : boxedit_icon_ok( $item['set']['icon'] );
			$tone    = boxedit_sanitize_color( isset( $item['set']['color'] ) ? $item['set']['color'] : '' );
			$paint[] = array( (string) $row[5], '' !== $own ? $own : boxedit_icon_ok( (string) $row[6] ), '' !== $tone ? $tone : $box_tone );
		}
	}
	$css = '';
	foreach ( $paint as $one ) {
		list( $id, $icon, $tone ) = $one;
		if ( '' === $id || '' === $tone || ! preg_match( '#^data:image/svg\+xml;base64,[A-Za-z0-9+/]+={0,2}$#', $icon ) ) {
			continue;
		}
		$shade = $light ? boxedit_mix( $tone, '#000000', 0.1 ) : boxedit_mix( $tone, '#ffffff', 0.42 );
		$mask  = 'url("' . $icon . '") center/20px auto no-repeat';
		$css  .= '#adminmenu li#' . boxedit_css_id( $id ) . ':not(.current):not(.wp-has-current-submenu) div.wp-menu-image.svg{background:' . $shade . '!important;-webkit-mask:' . $mask . ';mask:' . $mask . '}';
	}
	return $css;
}

function boxedit_sidebar_assets() {
	$context = boxedit_context();
	if ( boxedit_paused() ) {
		return;
	}
	$layout = boxedit_get_layout( $context );
	if ( ! boxedit_has_layout( $layout ) ) {
		return;
	}
	wp_enqueue_style( 'boxedit-sidebar', BOXEDIT_URL . 'assets/sidebar.css', array(), BOXEDIT_VERSION );
	$registry = array();
	foreach ( (array) $layout['items'] as $set ) {
		if ( ! empty( $set['icon'] ) && 0 === strpos( $set['icon'], 'dashicons-' ) ) {
			$registry = boxedit_registry( $context );
			break;
		}
	}
	wp_add_inline_style( 'boxedit-sidebar', boxedit_sidebar_css( $layout, $registry ) . boxedit_svg_masks( $layout, $context ) );
}
add_action( 'admin_enqueue_scripts', 'boxedit_sidebar_assets' );
