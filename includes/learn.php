<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function boxedit_callable_file( $callback ) {
	try {
		if ( is_string( $callback ) && false !== strpos( $callback, '::' ) ) {
			$callback = explode( '::', $callback, 2 );
		}
		if ( is_array( $callback ) && 2 === count( $callback ) ) {
			$reflect = new ReflectionMethod( $callback[0], (string) $callback[1] );
		} elseif ( $callback instanceof Closure || ( is_string( $callback ) && function_exists( $callback ) ) ) {
			$reflect = new ReflectionFunction( $callback );
		} elseif ( is_object( $callback ) && method_exists( $callback, '__invoke' ) ) {
			$reflect = new ReflectionMethod( $callback, '__invoke' );
		} else {
			return '';
		}
		return (string) $reflect->getFileName();
	} catch ( ReflectionException $e ) {
		return '';
	}
}

function boxedit_plugin_from_file( $file ) {
	$file = wp_normalize_path( (string) $file );
	$dir  = trailingslashit( wp_normalize_path( WP_PLUGIN_DIR ) );
	if ( '' === $file || 0 !== strpos( $file, $dir ) ) {
		return '';
	}
	$rel  = substr( $file, strlen( $dir ) );
	$cut  = strpos( $rel, '/' );
	$slug = false === $cut ? basename( $rel, '.php' ) : substr( $rel, 0, $cut );
	return dirname( plugin_basename( BOXEDIT_FILE ) ) === $slug ? '' : sanitize_key( $slug );
}

function boxedit_hook_plugin( $hookname ) {
	global $wp_filter;
	if ( '' === (string) $hookname || empty( $wp_filter[ $hookname ] ) || ! $wp_filter[ $hookname ] instanceof WP_Hook ) {
		return '';
	}
	foreach ( $wp_filter[ $hookname ]->callbacks as $callbacks ) {
		foreach ( $callbacks as $callback ) {
			$slug = boxedit_plugin_from_file( boxedit_callable_file( $callback['function'] ) );
			if ( '' !== $slug ) {
				return $slug;
			}
		}
	}
	return '';
}

function boxedit_plugin_info( $slug ) {
	static $cache = array();
	$slug         = sanitize_key( (string) $slug );
	if ( '' === $slug ) {
		return array(
			'name'  => '',
			'about' => '',
			'tags'  => '',
		);
	}
	if ( isset( $cache[ $slug ] ) ) {
		return $cache[ $slug ];
	}
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$info = array(
		'name'  => '',
		'about' => '',
		'tags'  => '',
	);
	foreach ( get_plugins() as $file => $data ) {
		$cut    = strpos( $file, '/' );
		$folder = false === $cut ? basename( $file, '.php' ) : substr( $file, 0, $cut );
		if ( sanitize_key( $folder ) !== $slug ) {
			continue;
		}
		$info['name']  = wp_strip_all_tags( (string) $data['Name'] );
		$info['about'] = wp_strip_all_tags( (string) $data['Description'] );
		$readme        = WP_PLUGIN_DIR . '/' . $folder . '/readme.txt';
		if ( false !== $cut && is_readable( $readme ) ) {
			$header       = get_file_data( $readme, array( 'tags' => 'Tags' ) );
			$info['tags'] = (string) $header['tags'];
		}
		break;
	}
	$cache[ $slug ] = $info;
	return $info;
}

function boxedit_node_plugin( array $node ) {
	if ( isset( $node['plugin'] ) ) {
		return sanitize_key( (string) $node['plugin'] );
	}
	$slug = (string) ( $node['slug'] ?? '' );
	if ( 'top' !== ( $node['type'] ?? '' ) || '' === $slug || ! function_exists( 'get_plugin_page_hookname' ) || preg_match( '/^[a-z-]+\.php/', $slug ) ) {
		return '';
	}
	$plugin = boxedit_hook_plugin( get_plugin_page_hookname( $slug, '' ) );
	if ( '' === $plugin && ! empty( $node['children'] ) && is_array( $node['children'] ) ) {
		$first  = (string) reset( $node['children'] );
		$cut    = strpos( $first, '>' );
		$plugin = false === $cut ? '' : boxedit_hook_plugin( get_plugin_page_hookname( substr( $first, $cut + 1 ), $slug ) );
	}
	return $plugin;
}

function boxedit_node_hints( array $node ) {
	$hints = array(
		'plugin' => '',
		'name'   => '',
		'about'  => '',
		'tags'   => '',
	);
	if ( 'top' !== ( $node['type'] ?? '' ) || empty( $node['slug'] ) ) {
		return $hints;
	}
	$slug = (string) $node['slug'];
	if ( preg_match( '/^edit\.php\?post_type=([a-z0-9_-]+)/i', $slug, $m ) ) {
		$type = get_post_type_object( $m[1] );
		if ( $type ) {
			$hints['about'] = trim( (string) $type->description . ' ' . (string) $type->labels->name . ' ' . str_replace( array( '_', '-' ), ' ', $m[1] ) );
		}
		return $hints;
	}
	$plugin = boxedit_node_plugin( $node );
	if ( '' !== $plugin ) {
		$info            = boxedit_plugin_info( $plugin );
		$hints['plugin'] = $plugin;
		$hints['name']   = $info['name'];
		$hints['about']  = $info['about'];
		$hints['tags']   = $info['tags'];
	}
	return $hints;
}

function boxedit_learn_words( $text ) {
	$text  = strtolower( remove_accents( wp_strip_all_tags( (string) $text ) ) );
	$words = preg_split( '/[^a-z0-9]+/', $text, -1, PREG_SPLIT_NO_EMPTY );
	$stop  = array( 'the', 'and', 'for', 'with', 'your', 'you', 'all', 'new', 'add', 'from', 'that', 'this', 'are', 'plugin', 'wordpress', 'page', 'pages', 'admin', 'settings' );
	$out   = array();
	foreach ( (array) $words as $word ) {
		if ( strlen( $word ) >= 3 && ! in_array( $word, $stop, true ) && ! ctype_digit( $word ) ) {
			$out[ $word ] = true;
		}
	}
	return array_slice( array_keys( $out ), 0, 40 );
}

function boxedit_learned_defaults() {
	return array(
		'v'       => 1,
		'items'   => array(),
		'plugins' => array(),
		'words'   => array(),
		'boxes'   => array(),
		'order'   => array(),
	);
}

function boxedit_learned( $context, $fresh = null ) {
	static $cache = array();
	if ( is_array( $fresh ) ) {
		$cache[ $context ] = $fresh;
	}
	if ( ! isset( $cache[ $context ] ) ) {
		$learned           = boxedit_get( 'learned', $context, array() );
		$cache[ $context ] = array_merge( boxedit_learned_defaults(), is_array( $learned ) ? $learned : array() );
	}
	return $cache[ $context ];
}

function boxedit_box_slug( $label ) {
	return substr( sanitize_title( (string) $label ), 0, 60 );
}

function boxedit_decay( array $table, array $fresh ) {
	$out = array();
	foreach ( $table as $key => $row ) {
		foreach ( (array) $row as $box => $n ) {
			$value = round( (float) $n * 0.5, 2 );
			if ( $value >= 0.25 ) {
				$out[ $key ][ $box ] = $value;
			}
		}
	}
	foreach ( $fresh as $key => $row ) {
		foreach ( $row as $box => $n ) {
			$out[ $key ][ $box ] = ( $out[ $key ][ $box ] ?? 0 ) + $n;
		}
	}
	if ( count( $out ) > 3000 ) {
		uasort(
			$out,
			function ( $a, $b ) {
				return array_sum( $b ) <=> array_sum( $a );
			}
		);
		$out = array_slice( $out, 0, 3000, true );
	}
	return $out;
}

function boxedit_learn( array $layout, array $tree, $context ) {
	$learned = boxedit_learned( $context );
	$plugins = array();
	$words   = array();
	$order   = array();
	foreach ( (array) $layout['boxes'] as $box ) {
		$label = trim( (string) $box['label'] );
		$slug  = boxedit_box_slug( $label );
		if ( '' === $slug ) {
			continue;
		}
		$order[]                   = $slug;
		$learned['boxes'][ $slug ] = array(
			'label' => $label,
			'color' => (string) $box['color'],
			'icon'  => (string) $box['icon'],
			'mode'  => (string) $box['mode'],
		);
		foreach ( (array) $box['items'] as $item ) {
			$key = (string) $item['key'];
			if ( ! isset( $tree['nodes'][ $key ] ) || 'top' !== $tree['nodes'][ $key ]['type'] ) {
				continue;
			}
			$node                     = $tree['nodes'][ $key ];
			$learned['items'][ $key ] = $slug;
			$hints                    = boxedit_node_hints( $node );
			if ( '' !== $hints['plugin'] ) {
				$plugins[ $hints['plugin'] ][ $slug ] = ( $plugins[ $hints['plugin'] ][ $slug ] ?? 0 ) + 1;
			}
			foreach ( boxedit_learn_words( $node['label'] . ' ' . $hints['tags'] . ' ' . $hints['name'] ) as $word ) {
				$words[ $word ][ $slug ] = ( $words[ $word ][ $slug ] ?? 0 ) + 1;
			}
		}
	}
	if ( count( $learned['items'] ) > 3000 ) {
		$learned['items'] = array_slice( $learned['items'], -3000, null, true );
	}
	if ( count( $learned['boxes'] ) > 200 ) {
		$learned['boxes'] = array_slice( $learned['boxes'], -200, null, true );
	}
	$learned['plugins'] = boxedit_decay( (array) $learned['plugins'], $plugins );
	$learned['words']   = boxedit_decay( (array) $learned['words'], $words );
	$learned['order']   = $order;
	boxedit_put( 'learned', $context, $learned, false );
	return boxedit_learned( $context, $learned );
}

function boxedit_best( array $scores ) {
	if ( ! $scores ) {
		return array( '', 0 );
	}
	arsort( $scores );
	return array( (string) key( $scores ), (float) reset( $scores ) );
}

function boxedit_sort_pick( array $node, array $hints, array $learned, array $rules ) {
	$key   = (string) $node['key'];
	$boxes = (array) $learned['boxes'];
	if ( isset( $learned['items'][ $key ], $boxes[ $learned['items'][ $key ] ] ) ) {
		return array(
			'box' => $learned['items'][ $key ],
			'why' => __( 'You put it here before.', 'boxedit' ),
		);
	}
	if ( '' !== $hints['plugin'] && ! empty( $learned['plugins'][ $hints['plugin'] ] ) ) {
		list( $box, $score ) = boxedit_best( (array) $learned['plugins'][ $hints['plugin'] ] );
		if ( $score >= 0.5 && isset( $boxes[ $box ] ) ) {
			return array(
				'box' => $box,
				/* translators: %s: plugin name */
				'why' => '' !== $hints['name'] ? sprintf( __( 'You keep the other menus of %s here.', 'boxedit' ), $hints['name'] ) : __( 'You keep the other menus of the same plugin here.', 'boxedit' ),
			);
		}
	}
	$scores = array();
	foreach ( boxedit_learn_words( $node['label'] . ' ' . $hints['tags'] . ' ' . $hints['name'] ) as $word ) {
		foreach ( (array) ( $learned['words'][ $word ] ?? array() ) as $box => $n ) {
			$scores[ $box ] = ( $scores[ $box ] ?? 0 ) + (float) $n;
		}
	}
	list( $box, $score ) = boxedit_best( $scores );
	if ( $score >= 2 && isset( $boxes[ $box ] ) ) {
		return array(
			'box' => $box,
			'why' => __( 'Menus like it are in this box.', 'boxedit' ),
		);
	}
	list( $cat, $tier ) = boxedit_classify_tier( $node, $rules, $hints );
	$tags               = trim( (string) $hints['tags'] );
	if ( 'declared' === $tier && '' !== $tags ) {
		/* translators: %s: words the plugin uses to describe itself */
		$why = sprintf( __( 'Its plugin describes itself as: %s.', 'boxedit' ), wp_trim_words( $tags, 6, '' ) );
	} elseif ( 'declared' === $tier ) {
		$why = __( 'From what its plugin or post type says it does.', 'boxedit' );
	} elseif ( 'own' === $tier ) {
		$why = __( 'From its name and address.', 'boxedit' );
	} else {
		$why = __( 'Nothing about it fits another box.', 'boxedit' );
	}
	$slug = boxedit_box_slug( $rules[ $cat ]['label'] );
	return array(
		'box'  => isset( $boxes[ $slug ] ) ? $slug : '',
		'rule' => $cat,
		'why'  => $why,
	);
}

function boxedit_learned_box_id( $slug ) {
	return 'l' . substr( md5( (string) $slug ), 0, 10 );
}
