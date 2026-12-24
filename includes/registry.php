<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function boxedit_split_title( $raw ) {
	$raw   = (string) $raw;
	$pos   = stripos( $raw, '<span' );
	$label = '';
	$badge = '';
	if ( false !== $pos && $pos > 0 ) {
		$head = trim( wp_strip_all_tags( substr( $raw, 0, $pos ) ) );
		$tail = substr( $raw, $pos );
		if ( '' !== $head && preg_match( '/<span[^>]+class\s*=\s*["\'][^"\']*(count|update|awaiting|badge|counter|pending|bubble|notif)/i', $tail ) ) {
			$label = $head;
			$badge = $tail;
		}
	}
	if ( '' === $label ) {
		$label = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $raw ) ) );
	}
	$label = boxedit_no_controls( html_entity_decode( $label, ENT_QUOTES, 'UTF-8' ) );
	$count = 0;
	if ( '' !== $badge ) {
		if ( preg_match( '/count-(\d+)/', $badge, $m ) ) {
			$count = (int) $m[1];
		} elseif ( preg_match( '/\d+/', wp_strip_all_tags( $badge ), $m ) ) {
			$count = (int) $m[0];
		}
	}
	return array(
		'label' => $label,
		'badge' => $badge,
		'count' => $count,
	);
}

function boxedit_file_part( $slug ) {
	$slug = (string) $slug;
	$pos  = strpos( $slug, '?' );
	return false === $pos ? $slug : substr( $slug, 0, $pos );
}

function boxedit_is_plugin_file( $slug ) {
	$file = boxedit_file_part( $slug );
	return 'index.php' !== $slug && '' !== $file && file_exists( WP_PLUGIN_DIR . '/' . $file ) && ! file_exists( ABSPATH . 'wp-admin/' . $file );
}

function boxedit_hook_exists( $slug, $parent_slug ) {
	return function_exists( 'get_plugin_page_hook' ) && (bool) get_plugin_page_hook( (string) $slug, (string) $parent_slug );
}

function boxedit_href_ok( $slug, $parent_slug ) {
	$slug = (string) $slug;
	if ( boxedit_hook_exists( $slug, $parent_slug ) || boxedit_is_plugin_file( $slug ) ) {
		return true;
	}
	return wp_kses_bad_protocol( $slug, wp_allowed_protocols() ) === $slug;
}

function boxedit_top_link( array $row, array $subs ) {
	if ( $subs ) {
		$first = reset( $subs );
		$slug  = (string) $first[2];
		if ( boxedit_hook_exists( $slug, $row[2] ) || boxedit_is_plugin_file( $slug ) ) {
			return array( 'admin.php?page=' . $slug, true );
		}
		return array( $slug, false );
	}
	$slug = (string) $row[2];
	if ( boxedit_hook_exists( $slug, 'admin.php' ) || boxedit_is_plugin_file( $slug ) ) {
		return array( 'admin.php?page=' . $slug, true );
	}
	return array( $slug, false );
}

function boxedit_sub_link( $slug, $parent_slug, $admin_is_parent, $context ) {
	$slug        = (string) $slug;
	$parent_slug = (string) $parent_slug;
	if ( boxedit_hook_exists( $slug, $parent_slug ) || boxedit_is_plugin_file( $slug ) ) {
		$menu_file = boxedit_file_part( $parent_slug );
		$local     = '' !== $menu_file && file_exists( boxedit_admin_dir( $context ) . $menu_file );
		$legacy    = ! $admin_is_parent && '' !== $menu_file && file_exists( WP_PLUGIN_DIR . '/' . $menu_file ) && ! is_dir( WP_PLUGIN_DIR . '/' . $parent_slug );
		return add_query_arg( array( 'page' => $slug ), ( $legacy || $local ) ? $parent_slug : 'admin.php' );
	}
	return $slug;
}

function boxedit_stable_slug( $slug ) {
	$slug = (string) $slug;
	$cut  = strpos( $slug, '?' );
	if ( false === $cut || ! preg_match( '/[?&;](?:return|_wpnonce|_wp_http_referer)=/', $slug ) ) {
		return $slug;
	}
	$keep = array();
	$tail = '';
	foreach ( (array) preg_split( '/&(?:amp;|#0*38;)?/', substr( $slug, $cut + 1 ) ) as $part ) {
		if ( preg_match( '/^(?:return|_wpnonce|_wp_http_referer)=[^#]*(.*)$/s', $part, $m ) ) {
			$tail .= $m[1];
			continue;
		}
		$keep[] = $part;
	}
	return substr( $slug, 0, $cut ) . ( $keep ? '?' . implode( '&', $keep ) : '' ) . $tail;
}

function boxedit_stable_key( $key ) {
	return implode( '>', array_map( 'boxedit_stable_slug', explode( '>', (string) $key ) ) );
}

function boxedit_unique_key( $key, array $nodes ) {
	if ( ! isset( $nodes[ $key ] ) ) {
		return $key;
	}
	$n = 2;
	while ( isset( $nodes[ $key . '#' . $n ] ) ) {
		++$n;
	}
	return $key . '#' . $n;
}

function boxedit_pad_row( $row, $size ) {
	$row = is_array( $row ) ? $row : array();
	for ( $i = 0; $i < $size; $i++ ) {
		if ( ! isset( $row[ $i ] ) || ! is_scalar( $row[ $i ] ) ) {
			$row[ $i ] = '';
		}
	}
	return $row;
}

function boxedit_origins() {
	global $_wp_real_parent_file, $admin_page_hooks;
	$origin = array();
	foreach ( (array) $_wp_real_parent_file as $old => $new ) {
		if ( is_string( $new ) && isset( $admin_page_hooks[ $old ] ) ) {
			$origin[ $new ] = (string) $old;
		}
	}
	return $origin;
}

function boxedit_nodes( $menu, $submenu, $context = null ) {
	$menu    = is_array( $menu ) ? $menu : array();
	$submenu = is_array( $submenu ) ? $submenu : array();
	$context = $context ? $context : boxedit_context();
	$origin  = boxedit_origins();
	$nodes   = array();
	$order   = array();
	$n       = 0;
	foreach ( $menu as $raw_row ) {
		if ( ! is_array( $raw_row ) || ! isset( $raw_row[2] ) || ! is_scalar( $raw_row[2] ) ) {
			continue;
		}
		$keep = $raw_row;
		$row  = boxedit_pad_row( $raw_row, 7 );
		$slug = (string) $row[2];
		if ( false !== strpos( (string) $row[4], 'wp-menu-separator' ) ) {
			$key           = boxedit_unique_key( 'sep:' . $slug, $nodes );
			$nodes[ $key ] = array(
				'key'   => $key,
				'type'  => 'sep',
				'slug'  => $slug,
				'order' => $n++,
			);
			$order[]       = $key;
			continue;
		}
		$orig          = isset( $origin[ $slug ] ) ? $origin[ $slug ] : $slug;
		$key           = boxedit_unique_key( boxedit_stable_key( 'm:' . $orig ), $nodes );
		$subs          = isset( $submenu[ $slug ] ) && is_array( $submenu[ $slug ] ) ? array_values( array_filter( $submenu[ $slug ], 'boxedit_valid_sub' ) ) : array();
		$link          = boxedit_top_link( $row, $subs );
		$title         = boxedit_split_title( $row[0] );
		$position      = $n++;
		$children      = array();
		$nodes[ $key ] = array();
		foreach ( $subs as $sub ) {
			$srow           = boxedit_pad_row( $sub, 4 );
			$skey           = boxedit_unique_key( boxedit_stable_key( 's:' . $orig . '>' . $srow[2] ), $nodes );
			$stitle         = boxedit_split_title( $srow[0] );
			$nodes[ $skey ] = array(
				'key'    => $skey,
				'type'   => 'sub',
				'slug'   => (string) $srow[2],
				'parent' => $key,
				'row'    => $sub,
				'raw'    => (string) $srow[0],
				'label'  => $stitle['label'],
				'badge'  => $stitle['badge'],
				'count'  => $stitle['count'],
				'url'    => boxedit_sub_link( $srow[2], $slug, $link[1], $context ),
				'cap'    => (string) $srow[1],
				'order'  => $n++,
			);
			$children[]     = $skey;
		}
		$nodes[ $key ] = array(
			'key'      => $key,
			'type'     => 'top',
			'slug'     => $slug,
			'parent'   => '',
			'row'      => $keep,
			'raw'      => (string) $row[0],
			'label'    => $title['label'],
			'badge'    => $title['badge'],
			'count'    => $title['count'],
			'icon'     => (string) $row[6],
			'id'       => (string) $row[5],
			'url'      => $link[0],
			'cap'      => (string) $row[1],
			'children' => $children,
			'order'    => $position,
		);
		$order[]       = $key;
	}
	return apply_filters(
		'boxedit_nodes',
		array(
			'nodes' => $nodes,
			'order' => $order,
		),
		$context
	);
}

function boxedit_valid_sub( $sub ) {
	return is_array( $sub ) && isset( $sub[2] ) && is_scalar( $sub[2] ) && '' !== (string) $sub[2];
}

function boxedit_registry_entry( array $node ) {
	$entry = array(
		'type'   => $node['type'],
		'slug'   => boxedit_stable_slug( $node['slug'] ),
		'parent' => isset( $node['parent'] ) ? $node['parent'] : '',
		'label'  => isset( $node['label'] ) ? $node['label'] : '',
		'url'    => boxedit_stable_slug( isset( $node['url'] ) ? $node['url'] : '' ),
		'cap'    => isset( $node['cap'] ) ? (string) $node['cap'] : '',
	);
	if ( 'top' === $node['type'] ) {
		$entry['icon']     = $node['icon'];
		$entry['id']       = $node['id'];
		$entry['children'] = $node['children'];
		$entry['plugin']   = boxedit_node_plugin( $node );
	}
	return $entry;
}

function boxedit_registry( $context ) {
	$registry = boxedit_get( 'registry', $context, array() );
	$out      = array();
	foreach ( is_array( $registry ) ? $registry : array() as $key => $entry ) {
		$stable = boxedit_stable_key( $key );
		if ( ! is_array( $entry ) || ( isset( $out[ $stable ] ) && boxedit_by_last( $entry, $out[ $stable ] ) >= 0 ) ) {
			continue;
		}
		foreach ( array( 'slug', 'url' ) as $part ) {
			if ( isset( $entry[ $part ] ) ) {
				$entry[ $part ] = boxedit_stable_slug( $entry[ $part ] );
			}
		}
		if ( isset( $entry['parent'] ) ) {
			$entry['parent'] = boxedit_stable_key( $entry['parent'] );
		}
		if ( isset( $entry['children'] ) ) {
			$entry['children'] = array_values( array_unique( array_map( 'boxedit_stable_key', (array) $entry['children'] ) ) );
		}
		$out[ $stable ] = $entry;
	}
	return $out;
}

function boxedit_registry_remember( array $tree, $context ) {
	$live = array();
	foreach ( $tree['nodes'] as $key => $node ) {
		if ( 'sep' !== $node['type'] ) {
			$live[ $key ] = boxedit_registry_entry( $node );
		}
	}
	$hash  = md5( (string) wp_json_encode( array( $live, $tree['order'] ) ) );
	$day   = gmdate( 'Y-m-d' );
	$marks = boxedit_get( 'marks', $context, array() );
	$today = is_array( $marks ) && isset( $marks['day'], $marks['hashes'] ) && $marks['day'] === $day;
	if ( $today && in_array( $hash, (array) $marks['hashes'], true ) ) {
		return false;
	}
	$registry = boxedit_registry( $context );
	$now      = time();
	foreach ( $live as $key => $entry ) {
		$entry['seen']    = isset( $registry[ $key ]['seen'] ) ? (int) $registry[ $key ]['seen'] : $now;
		$entry['last']    = $now;
		$registry[ $key ] = $entry;
	}
	if ( count( $registry ) > 3000 ) {
		uasort( $registry, 'boxedit_by_last' );
		$registry = array_slice( $registry, 0, 3000, true );
	}
	boxedit_put( 'registry', $context, $registry, false );
	boxedit_put( 'native', $context, $tree['order'], false );
	$hashes   = $today ? (array) $marks['hashes'] : array();
	$hashes[] = $hash;
	boxedit_put(
		'marks',
		$context,
		array(
			'day'    => $day,
			'hashes' => array_slice( array_values( array_unique( $hashes ) ), -8 ),
		),
		true
	);
	return true;
}

function boxedit_by_last( $a, $b ) {
	$x = isset( $a['last'] ) ? (int) $a['last'] : 0;
	$y = isset( $b['last'] ) ? (int) $b['last'] : 0;
	return $y <=> $x;
}

function boxedit_registry_forget( array $keys, $context ) {
	$registry = boxedit_registry( $context );
	$changed  = false;
	foreach ( $keys as $key ) {
		if ( is_string( $key ) && isset( $registry[ $key ] ) ) {
			unset( $registry[ $key ] );
			$changed = true;
		}
	}
	if ( $changed ) {
		boxedit_put( 'registry', $context, $registry, false );
		boxedit_drop( 'marks', $context );
	}
	return $changed;
}

function boxedit_tree_from_registry( $context ) {
	$registry = boxedit_registry( $context );
	$order    = boxedit_get( 'native', $context, array() );
	$nodes    = array();
	foreach ( $registry as $key => $entry ) {
		if ( ! is_array( $entry ) || empty( $entry['type'] ) ) {
			continue;
		}
		$entry['key'] = $key;
		if ( 'top' === $entry['type'] && ! isset( $entry['children'] ) ) {
			$entry['children'] = array();
		}
		$nodes[ $key ] = $entry;
	}
	foreach ( (array) $order as $key ) {
		if ( is_string( $key ) && 0 === strpos( $key, 'sep:' ) ) {
			$nodes[ $key ] = array(
				'key'  => $key,
				'type' => 'sep',
				'slug' => substr( $key, 4 ),
			);
		}
	}
	return array(
		'nodes' => $nodes,
		'order' => array_values( array_filter( (array) $order, 'is_string' ) ),
	);
}
