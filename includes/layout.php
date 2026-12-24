<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function boxedit_palette() {
	return array( '#2563eb', '#7c3aed', '#db2777', '#dc2626', '#ea580c', '#ca8a04', '#65a30d', '#16a34a', '#0d9488', '#0891b2', '#4f46e5', '#475569' );
}

function boxedit_layout_defaults() {
	return array(
		'v'     => 1,
		'boxes' => array(),
		'items' => array(),
		'new'   => 'auto',
		'tint'  => true,
		'bar'   => true,
		'land'  => false,
		'saved' => 0,
		'by'    => 0,
	);
}

function boxedit_stable_layout( array $layout ) {
	$used  = array();
	$boxes = array();
	foreach ( is_array( $layout['boxes'] ) ? $layout['boxes'] : array() as $box ) {
		if ( ! is_array( $box ) ) {
			continue;
		}
		$items = array();
		foreach ( isset( $box['items'] ) && is_array( $box['items'] ) ? $box['items'] : array() as $item ) {
			if ( ! is_array( $item ) || ! isset( $item['key'] ) || ! is_scalar( $item['key'] ) ) {
				continue;
			}
			$item['key'] = boxedit_stable_key( $item['key'] );
			$kids        = array();
			foreach ( isset( $item['children'] ) && is_array( $item['children'] ) ? $item['children'] : array() as $kid ) {
				$kid = is_scalar( $kid ) ? boxedit_stable_key( $kid ) : '';
				if ( '' !== $kid && ! isset( $used[ $kid ] ) ) {
					$used[ $kid ] = true;
					$kids[]       = $kid;
				}
			}
			$item['children'] = $kids;
			if ( ! isset( $used[ $item['key'] ] ) ) {
				$used[ $item['key'] ] = true;
				$items[]              = $item;
			}
		}
		$box['items'] = $items;
		$boxes[]      = $box;
	}
	$sets = array();
	foreach ( is_array( $layout['items'] ) ? $layout['items'] : array() as $key => $set ) {
		if ( ! is_array( $set ) ) {
			continue;
		}
		foreach ( array( 'label', 'icon', 'color' ) as $part ) {
			if ( isset( $set[ $part ] ) && ! is_string( $set[ $part ] ) ) {
				unset( $set[ $part ] );
			}
		}
		$sets[ boxedit_stable_key( $key ) ] = $set;
	}
	$layout['boxes'] = $boxes;
	$layout['items'] = $sets;
	return $layout;
}

function boxedit_get_layout( $context ) {
	$layout = boxedit_get( 'layout', $context, array() );
	$layout = boxedit_stable_layout( array_merge( boxedit_layout_defaults(), is_array( $layout ) ? $layout : array() ) );
	return apply_filters( 'boxedit_layout', $layout, $context );
}

function boxedit_has_layout( array $layout ) {
	return ! empty( $layout['boxes'] );
}

function boxedit_sanitize_key_ref( $key ) {
	$key = is_string( $key ) ? (string) boxedit_stable_key( preg_replace( '/[\x00-\x1f\x7f]/', '', $key ) ) : '';
	if ( strlen( $key ) > 400 || ! preg_match( '/^(m|s):./s', $key ) ) {
		return '';
	}
	return $key;
}

function boxedit_sanitize_color( $color ) {
	$color = is_string( $color ) ? strtolower( trim( $color ) ) : '';
	return preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/', $color ) ? $color : '';
}

function boxedit_svg_elements() {
	return array( 'svg', 'g', 'path', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'rect', 'defs', 'title', 'desc', 'lineargradient', 'radialgradient', 'stop', 'clippath', 'mask', 'symbol', 'text', 'tspan' );
}

function boxedit_svg_attributes() {
	return array( 'id', 'class', 'viewbox', 'width', 'height', 'x', 'y', 'x1', 'y1', 'x2', 'y2', 'cx', 'cy', 'r', 'rx', 'ry', 'fx', 'fy', 'd', 'points', 'transform', 'fill', 'fill-opacity', 'fill-rule', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit', 'stroke-dasharray', 'stroke-dashoffset', 'stroke-opacity', 'opacity', 'clip-path', 'clip-rule', 'mask', 'offset', 'stop-color', 'stop-opacity', 'gradientunits', 'gradienttransform', 'spreadmethod', 'preserveaspectratio', 'version', 'font-size', 'font-family', 'font-weight', 'text-anchor', 'dominant-baseline', 'maskunits', 'maskcontentunits', 'clippathunits', 'vector-effect', 'color', 'display', 'visibility' );
}

function boxedit_svg_value_ok( $value ) {
	$value = strtolower( (string) preg_replace( '/[\s\x00-\x1f]+/', '', (string) $value ) );
	if ( preg_match( '#javascript:|data:|https?:|//|\\\\|expression\(|image[a-z-]*\(#', $value ) ) {
		return false;
	}
	return ! preg_match( '/url\((?![\'"]?#)/', $value );
}

function boxedit_svg_walk( DOMElement $node ) {
	$elements   = boxedit_svg_elements();
	$attributes = boxedit_svg_attributes();
	$drop       = array();
	foreach ( iterator_to_array( $node->attributes ) as $attr ) {
		$name = strtolower( $attr->nodeName );
		if ( ! in_array( $name, $attributes, true ) || ! boxedit_svg_value_ok( $attr->nodeValue ) ) {
			$drop[] = $attr;
		}
	}
	foreach ( $drop as $attr ) {
		$node->removeAttributeNode( $attr );
	}
	foreach ( iterator_to_array( $node->childNodes ) as $child ) {
		if ( $child instanceof DOMElement ) {
			$ns = (string) $child->namespaceURI;
			if ( ( '' === $ns || 'http://www.w3.org/2000/svg' === $ns ) && in_array( strtolower( $child->localName ), $elements, true ) ) {
				boxedit_svg_walk( $child );
				continue;
			}
			$node->removeChild( $child );
			continue;
		}
		if ( ! $child instanceof DOMText || $child instanceof DOMCdataSection ) {
			$node->removeChild( $child );
		}
	}
}

function boxedit_clean_svg( $svg ) {
	$svg = trim( (string) $svg );
	if ( '' === $svg || strlen( $svg ) > 30000 || ! class_exists( 'DOMDocument' ) || preg_match( '/<!(DOCTYPE|ENTITY)/i', $svg ) ) {
		return '';
	}
	$doc  = new DOMDocument();
	$prev = libxml_use_internal_errors( true );
	$ok   = $doc->loadXML( $svg, LIBXML_NONET );
	libxml_clear_errors();
	libxml_use_internal_errors( $prev );
	$root = $ok ? $doc->documentElement : null;
	if ( ! $root instanceof DOMElement || 'svg' !== strtolower( $root->localName ) || ! in_array( (string) $root->namespaceURI, array( '', 'http://www.w3.org/2000/svg' ), true ) ) {
		return '';
	}
	boxedit_svg_walk( $root );
	if ( '' === (string) $root->namespaceURI ) {
		$root->setAttribute( 'xmlns', 'http://www.w3.org/2000/svg' );
	}
	$out = $doc->saveXML( $root );
	return is_string( $out ) ? $out : '';
}

function boxedit_sanitize_icon( $icon ) {
	$icon = is_string( $icon ) ? trim( $icon ) : '';
	if ( '' === $icon ) {
		return '';
	}
	if ( preg_match( '/^dashicons-[a-z0-9-]{1,60}$/', $icon ) ) {
		return $icon;
	}
	$prefix = 'data:image/svg+xml;base64,';
	if ( 0 === strpos( $icon, $prefix ) && strlen( $icon ) <= 40000 ) {
		$svg = base64_decode( substr( $icon, strlen( $prefix ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- reads a pasted SVG icon so it can be cleaned
		$svg = false === $svg ? '' : boxedit_clean_svg( $svg );
		return '' === $svg ? '' : $prefix . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- WordPress menu icons take SVG as a base64 data URI
	}
	if ( preg_match( '#^https://\S+$#i', $icon ) && strlen( $icon ) <= 2000 ) {
		return esc_url_raw( $icon, array( 'https' ) );
	}
	return '';
}

function boxedit_icon_ok( $icon ) {
	$icon = is_string( $icon ) ? $icon : '';
	if ( preg_match( '/^dashicons-[a-z0-9-]{1,60}$/', $icon ) ) {
		return $icon;
	}
	if ( preg_match( '#^data:image/svg\+xml;base64,[A-Za-z0-9+/]+={0,2}$#', $icon ) ) {
		return $icon;
	}
	if ( preg_match( '#^https?://#i', $icon ) ) {
		return esc_url_raw( $icon, array( 'http', 'https' ) );
	}
	return '';
}

function boxedit_box_id( $id ) {
	return substr( (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( is_scalar( $id ) ? (string) $id : '' ) ), 0, 24 );
}

function boxedit_box_ids( array $ids ) {
	$out = array();
	foreach ( $ids as $id ) {
		if ( is_string( $id ) && preg_match( '/^[a-z0-9_-]{1,24}$/', $id ) ) {
			$out[] = $id;
		}
	}
	return array_slice( array_values( array_unique( $out ) ), 0, 100 );
}

function boxedit_sanitize_roles( $roles, $context ) {
	if ( 'site' !== $context || ! is_array( $roles ) ) {
		return array();
	}
	$valid = array_keys( wp_roles()->roles );
	return array_values( array_unique( array_intersect( array_map( 'strval', array_filter( $roles, 'is_scalar' ) ), $valid ) ) );
}

function boxedit_flag( $value, $fallback ) {
	if ( null === $value ) {
		return $fallback;
	}
	return (bool) filter_var( $value, FILTER_VALIDATE_BOOLEAN );
}

function boxedit_sanitize_layout( $raw, $context ) {
	$raw    = is_array( $raw ) ? $raw : array();
	$out    = boxedit_layout_defaults();
	$used   = array();
	$ids    = array();
	$placed = 0;
	$boxes  = isset( $raw['boxes'] ) && is_array( $raw['boxes'] ) ? array_slice( $raw['boxes'], 0, 60 ) : array();
	foreach ( $boxes as $i => $box ) {
		if ( ! is_array( $box ) ) {
			continue;
		}
		$id = substr( (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( isset( $box['id'] ) && is_scalar( $box['id'] ) ? (string) $box['id'] : '' ) ), 0, 24 );
		if ( '' === $id || isset( $ids[ $id ] ) ) {
			$id = 'b' . ( $i + 1 );
			while ( isset( $ids[ $id ] ) ) {
				$id .= 'x';
			}
		}
		$ids[ $id ] = true;
		$mode       = isset( $box['mode'] ) && in_array( $box['mode'], array( 'section', 'plain', 'fold' ), true ) ? $box['mode'] : 'section';
		$items      = array();
		$list       = isset( $box['items'] ) && is_array( $box['items'] ) ? array_slice( $box['items'], 0, 400 ) : array();
		foreach ( $list as $item ) {
			$key = boxedit_sanitize_key_ref( is_array( $item ) && isset( $item['key'] ) ? $item['key'] : $item );
			if ( '' === $key || isset( $used[ $key ] ) || $placed >= 3000 ) {
				continue;
			}
			$used[ $key ] = true;
			++$placed;
			$children = array();
			$kids     = is_array( $item ) && isset( $item['children'] ) && is_array( $item['children'] ) ? array_slice( $item['children'], 0, 300 ) : array();
			foreach ( $kids as $child ) {
				$ckey = boxedit_sanitize_key_ref( $child );
				if ( '' === $ckey || isset( $used[ $ckey ] ) || $placed >= 3000 ) {
					continue;
				}
				$used[ $ckey ] = true;
				++$placed;
				$children[] = $ckey;
			}
			$items[] = array(
				'key'      => $key,
				'children' => $children,
			);
		}
		$out['boxes'][] = array(
			'id'    => $id,
			'label' => boxedit_text( isset( $box['label'] ) ? $box['label'] : '', 60 ),
			'color' => boxedit_sanitize_color( isset( $box['color'] ) ? $box['color'] : '' ),
			'icon'  => boxedit_sanitize_icon( isset( $box['icon'] ) ? $box['icon'] : '' ),
			'mode'  => $mode,
			'roles' => boxedit_sanitize_roles( isset( $box['roles'] ) ? $box['roles'] : array(), $context ),
			'items' => $items,
		);
	}
	$sets = isset( $raw['items'] ) && is_array( $raw['items'] ) ? $raw['items'] : array();
	foreach ( $sets as $key => $set ) {
		if ( count( $out['items'] ) >= 3000 ) {
			break;
		}
		$key = boxedit_sanitize_key_ref( (string) $key );
		if ( '' === $key || ! is_array( $set ) ) {
			continue;
		}
		$clean = array();
		$label = boxedit_text( isset( $set['label'] ) ? $set['label'] : '', 80 );
		$icon  = boxedit_sanitize_icon( isset( $set['icon'] ) ? $set['icon'] : '' );
		$color = boxedit_sanitize_color( isset( $set['color'] ) ? $set['color'] : '' );
		$roles = boxedit_sanitize_roles( isset( $set['roles'] ) ? $set['roles'] : array(), $context );
		if ( '' !== $label ) {
			$clean['label'] = $label;
		}
		if ( '' !== $icon ) {
			$clean['icon'] = $icon;
		}
		if ( '' !== $color ) {
			$clean['color'] = $color;
		}
		if ( $roles ) {
			$clean['roles'] = $roles;
		}
		if ( ! empty( $set['hide'] ) && boxedit_flag( $set['hide'], false ) ) {
			$clean['hide'] = true;
		}
		if ( $clean ) {
			$out['items'][ $key ] = $clean;
		}
	}
	$new        = isset( $raw['new'] ) && is_string( $raw['new'] ) ? $raw['new'] : 'auto';
	$out['new'] = in_array( $new, array( 'auto', 'near' ), true ) || isset( $ids[ $new ] ) ? $new : 'auto';
	foreach ( array( 'tint', 'bar', 'land' ) as $flag ) {
		$out[ $flag ] = boxedit_flag( isset( $raw[ $flag ] ) ? $raw[ $flag ] : null, $out[ $flag ] );
	}
	return $out;
}

function boxedit_revisions( $context ) {
	$list = boxedit_get( 'revisions', $context, array() );
	return is_array( $list ) ? $list : array();
}

function boxedit_push_revision( array $layout, $context ) {
	if ( ! boxedit_has_layout( $layout ) ) {
		return true;
	}
	$list = boxedit_revisions( $context );
	array_unshift( $list, $layout );
	foreach ( array( 20, 15, 10, 5, 1 ) as $max ) {
		if ( boxedit_put( 'revisions', $context, array_slice( $list, 0, $max ), false ) ) {
			return true;
		}
	}
	return false;
}

function boxedit_replace_layout( array $old, array $layout, $context ) {
	$kept = boxedit_revisions( $context );
	if ( ! boxedit_push_revision( $old, $context ) ) {
		return false;
	}
	if ( boxedit_put( 'layout', $context, $layout, true ) ) {
		return true;
	}
	boxedit_put( 'revisions', $context, $kept, false );
	return false;
}

function boxedit_save_layout( $raw, $context ) {
	$clean = boxedit_sanitize_layout( $raw, $context );
	$old   = boxedit_get( 'layout', $context, array() );
	$clean['saved'] = time();
	$clean['by']    = get_current_user_id();
	if ( ! boxedit_replace_layout( array_merge( boxedit_layout_defaults(), is_array( $old ) ? $old : array() ), $clean, $context ) ) {
		return null;
	}
	do_action( 'boxedit_saved', $clean, $context );
	return $clean;
}

function boxedit_clear_layout( $context ) {
	$old           = boxedit_get_layout( $context );
	$keep          = boxedit_layout_defaults();
	$keep['bar']   = $old['bar'];
	$keep['land']  = $old['land'];
	$keep['tint']  = $old['tint'];
	$keep['saved'] = time();
	$keep['by']    = get_current_user_id();
	if ( ! boxedit_replace_layout( $old, $keep, $context ) ) {
		return null;
	}
	do_action( 'boxedit_saved', $keep, $context );
	return $keep;
}

function boxedit_sort_rules() {
	$rules = array(
		'home'     => array(
			'label' => __( 'Home', 'boxedit' ),
			'icon'  => 'dashicons-admin-home',
			'color' => '#2563eb',
			'exact' => array( 'index.php', 'my-sites.php' ),
			'names' => array( 'dashboard', 'today', 'overview', 'welcome', 'start here' ),
			'words' => array( 'getting-started', 'boxedit' ),
		),
		'content'  => array(
			'label' => __( 'Content', 'boxedit' ),
			'icon'  => 'dashicons-admin-post',
			'color' => '#16a34a',
			'exact' => array( 'edit.php', 'edit.php?post_type=page', 'edit-comments.php', 'post-new.php' ),
			'words' => array( 'comment', 'writing', 'article', 'table', 'spreadsheet', 'blog', 'news', 'message', 'sermon', 'event', 'calendar', 'series', 'resource', 'review', 'docs', 'knowledge', 'faq', 'portfolio', 'testimonial', 'course', 'lesson', 'recipe', 'listing', 'project' ),
		),
		'media'    => array(
			'label' => __( 'Pictures and media', 'boxedit' ),
			'icon'  => 'dashicons-format-gallery',
			'color' => '#0891b2',
			'exact' => array( 'upload.php' ),
			'words' => array( 'media', 'gallery', 'video', 'photo', 'image', 'audio', 'podcast', 'slider', 'transcri', 'album', 'music', 'stream' ),
		),
		'people'   => array(
			'label' => __( 'People and messages', 'boxedit' ),
			'icon'  => 'dashicons-groups',
			'color' => '#db2777',
			'exact' => array( 'users.php', 'profile.php' ),
			'words' => array( 'forms', 'wpcf7', 'contact', 'mail', 'newsletter', 'broadcast', 'campaign', 'subscriber', 'member', 'team', 'directory', 'community', 'prayer', 'chat', 'inbox', 'ticket', 'support', 'crm', 'lead', 'survey', 'poll', 'people', 'customer', 'volunteer', 'group' ),
		),
		'store'    => array(
			'label' => __( 'Shop and money', 'boxedit' ),
			'icon'  => 'dashicons-cart',
			'color' => '#ca8a04',
			'exact' => array(),
			'words' => array( 'woocommerce', 'product', 'shop', 'store', 'cart', 'checkout', 'order', 'payment', 'paypal', 'stripe', 'paid', 'wallet', 'donat', 'give', 'invoice', 'subscription', 'coupon', 'price', 'sale', 'billing', 'fund' ),
		),
		'growth'   => array(
			'label' => __( 'Visitors and search engines', 'boxedit' ),
			'icon'  => 'dashicons-chart-area',
			'color' => '#7c3aed',
			'exact' => array(),
			'words' => array( 'seo', 'yoast', 'rank', 'analytic', 'insight', 'stats', 'social', 'share', 'redirect', 'sitemap', 'marketing', 'ads', 'search', 'discover', 'traffic', 'tracking' ),
		),
		'design'   => array(
			'label' => __( 'Look and design', 'boxedit' ),
			'icon'  => 'dashicons-admin-appearance',
			'color' => '#ea580c',
			'exact' => array( 'themes.php', 'site-editor.php', 'customize.php' ),
			'words' => array( 'appearance', 'theme', 'customiz', 'elementor', 'builder', 'design', 'style', 'template', 'widget', 'font', 'color', 'header', 'footer', 'layout', 'block' ),
		),
		'settings' => array(
			'label'  => __( 'Settings and tools', 'boxedit' ),
			'icon'   => 'dashicons-admin-settings',
			'color'  => '#475569',
			'exact'  => array( 'plugins.php', 'tools.php', 'options-general.php', 'settings.php', 'update-core.php', 'sites.php' ),
			'strong' => array( 'license', 'setting', 'option', 'config', 'toolkit' ),
			'words'  => array( 'tool', 'license', 'security', 'backup', 'cache', 'update', 'plugin', 'role', 'permission', 'debug', 'health', 'import', 'export', 'migrat', 'wordfence', 'updraft', 'jetpack', 'firewall', 'performance', 'speed' ),
		),
		'more'     => array(
			'label' => _x( 'More', 'box name', 'boxedit' ),
			'icon'  => 'dashicons-screenoptions',
			'color' => '#0d9488',
			'exact' => array(),
			'words' => array(),
		),
	);
	return apply_filters( 'boxedit_sort_rules', $rules );
}

function boxedit_word_in( $hay, $word ) {
	return '' !== $hay && '' !== $word && 1 === preg_match( '/(?<![\p{L}\p{N}])(?:wp)?' . preg_quote( $word, '/' ) . '/u', $hay );
}

function boxedit_score_rules( array $rules, array $sources, $slug, $url, $name, $own ) {
	$best  = '';
	$score = 0;
	foreach ( $rules as $id => $rule ) {
		$points = 0;
		if ( $own ) {
			foreach ( isset( $rule['exact'] ) ? (array) $rule['exact'] : array() as $exact ) {
				if ( $exact === $slug || $exact === $url ) {
					$points += 100;
				}
			}
			foreach ( isset( $rule['names'] ) ? (array) $rule['names'] : array() as $word ) {
				if ( boxedit_word_in( $name, $word ) ) {
					$points += 2;
				}
			}
		}
		$strong = isset( $rule['strong'] ) ? (array) $rule['strong'] : array();
		foreach ( array_merge( isset( $rule['words'] ) ? (array) $rule['words'] : array(), $strong ) as $word ) {
			if ( '' === $word ) {
				continue;
			}
			$found = 0;
			foreach ( $sources as $source ) {
				if ( boxedit_word_in( $source[0], $word ) ) {
					$found = max( $found, $source[1] );
				}
			}
			$points += $found * ( in_array( $word, $strong, true ) ? 3 : 1 );
		}
		if ( $points > $score ) {
			$score = $points;
			$best  = $id;
		}
	}
	return array( $best, $score );
}

function boxedit_classify_tier( array $node, array $rules, array $hints = array() ) {
	$slug = isset( $node['slug'] ) ? strtolower( (string) $node['slug'] ) : '';
	$url  = isset( $node['url'] ) ? strtolower( (string) $node['url'] ) : '';
	$name = strtolower( isset( $node['label'] ) ? (string) $node['label'] : '' );
	$own  = boxedit_score_rules(
		$rules,
		array(
			array( $name, 2 ),
			array( $slug . ' ' . $url, 1 ),
		),
		$slug,
		$url,
		$name,
		true
	);
	if ( $own[1] > 0 ) {
		return array( $own[0], 'own' );
	}
	$declared = boxedit_score_rules(
		$rules,
		array(
			array( strtolower( (string) ( $hints['tags'] ?? '' ) ), 3 ),
			array( strtolower( (string) ( $hints['name'] ?? '' ) ), 2 ),
			array( strtolower( (string) ( $hints['about'] ?? '' ) ), 1 ),
		),
		$slug,
		$url,
		$name,
		false
	);
	if ( $declared[1] > 0 ) {
		return array( $declared[0], 'declared' );
	}
	if ( ( 0 === strpos( $slug, 'edit.php' ) || 0 === strpos( $url, 'edit.php' ) ) && isset( $rules['content'] ) ) {
		return array( 'content', 'own' );
	}
	return array( isset( $rules['more'] ) ? 'more' : (string) key( array_slice( $rules, -1, 1, true ) ), 'none' );
}

function boxedit_classify( array $node, array $rules, array $hints = array() ) {
	return boxedit_classify_tier( $node, $rules, $hints )[0];
}

function boxedit_tops_in_order( array $tree ) {
	$tops = array();
	foreach ( $tree['order'] as $key ) {
		if ( isset( $tree['nodes'][ $key ] ) && 'top' === $tree['nodes'][ $key ]['type'] ) {
			$tops[] = $key;
		}
	}
	return $tops;
}

function boxedit_item_entry( array $tree, $key ) {
	$node = $tree['nodes'][ $key ];
	return array(
		'key'      => $key,
		'children' => isset( $node['children'] ) ? array_values( array_filter( (array) $node['children'], 'is_string' ) ) : array(),
	);
}

function boxedit_suggest_native( array $tree ) {
	$rules = boxedit_sort_rules();
	$runs  = array();
	$run   = array();
	foreach ( $tree['order'] as $key ) {
		if ( ! isset( $tree['nodes'][ $key ] ) ) {
			continue;
		}
		if ( 'sep' === $tree['nodes'][ $key ]['type'] ) {
			if ( $run ) {
				$runs[] = $run;
			}
			$run = array();
			continue;
		}
		if ( 'top' === $tree['nodes'][ $key ]['type'] ) {
			$run[] = $key;
		}
	}
	if ( $run ) {
		$runs[] = $run;
	}
	$layout  = boxedit_layout_defaults();
	$names   = array();
	$colors  = array();
	$palette = boxedit_palette();
	foreach ( $runs as $i => $keys ) {
		$tally = array();
		foreach ( $keys as $key ) {
			$cat           = boxedit_classify( $tree['nodes'][ $key ], $rules );
			$tally[ $cat ] = isset( $tally[ $cat ] ) ? $tally[ $cat ] + 1 : 1;
		}
		$first = boxedit_classify( $tree['nodes'][ $keys[0] ], $rules );
		$top   = max( $tally );
		$cat   = $tally[ $first ] === $top ? $first : (string) array_search( $top, $tally, true );
		$label = $rules[ $cat ]['label'];
		if ( isset( $names[ $label ] ) ) {
			$label = $tree['nodes'][ $keys[0] ]['label'];
		}
		$names[ $label ] = true;
		$color           = $rules[ $cat ]['color'];
		if ( isset( $colors[ $color ] ) ) {
			foreach ( $palette as $pick ) {
				if ( ! isset( $colors[ $pick ] ) ) {
					$color = $pick;
					break;
				}
			}
		}
		$colors[ $color ] = true;
		$items            = array();
		foreach ( $keys as $key ) {
			$items[] = boxedit_item_entry( $tree, $key );
		}
		$layout['boxes'][] = array(
			'id'    => 'b' . ( $i + 1 ),
			'label' => $label,
			'color' => $color,
			'icon'  => $rules[ $cat ]['icon'],
			'mode'  => 'section',
			'roles' => array(),
			'items' => $items,
		);
	}
	return $layout;
}

function boxedit_suggest_sorted( array $tree, $context = 'site', &$why = null ) {
	$rules   = boxedit_sort_rules();
	$learned = boxedit_learned( $context );
	$why     = array();
	$groups  = array();
	foreach ( boxedit_tops_in_order( $tree ) as $key ) {
		$node               = $tree['nodes'][ $key ];
		$pick               = boxedit_sort_pick( $node, boxedit_node_hints( $node ), $learned, $rules );
		$group              = '' !== $pick['box'] ? 'l:' . $pick['box'] : 'r:' . $pick['rule'];
		$groups[ $group ][] = $key;
		$why[ $key ]        = $pick['why'];
	}
	$order = array();
	foreach ( array_merge( (array) $learned['order'], array_keys( (array) $learned['boxes'] ) ) as $slug ) {
		if ( isset( $groups[ 'l:' . $slug ] ) && ! in_array( 'l:' . $slug, $order, true ) ) {
			$order[] = 'l:' . $slug;
		}
	}
	foreach ( array_keys( $rules ) as $cat ) {
		if ( isset( $groups[ 'r:' . $cat ] ) ) {
			$order[] = 'r:' . $cat;
		}
	}
	$layout = boxedit_layout_defaults();
	foreach ( $order as $group ) {
		$items = array();
		foreach ( $groups[ $group ] as $key ) {
			$items[] = boxedit_item_entry( $tree, $key );
		}
		if ( 0 === strpos( $group, 'l:' ) ) {
			$slug              = substr( $group, 2 );
			$box               = $learned['boxes'][ $slug ];
			$layout['boxes'][] = array(
				'id'    => boxedit_learned_box_id( $slug ),
				'label' => (string) $box['label'],
				'color' => (string) $box['color'],
				'icon'  => (string) $box['icon'],
				'mode'  => in_array( $box['mode'], array( 'section', 'plain', 'fold' ), true ) ? $box['mode'] : 'section',
				'roles' => array(),
				'items' => $items,
			);
			continue;
		}
		$cat               = substr( $group, 2 );
		$layout['boxes'][] = array(
			'id'    => preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $cat ) ),
			'label' => $rules[ $cat ]['label'],
			'color' => $rules[ $cat ]['color'],
			'icon'  => $rules[ $cat ]['icon'],
			'mode'  => 'section',
			'roles' => array(),
			'items' => $items,
		);
	}
	return $layout;
}

function boxedit_locate( array $boxes, $key ) {
	foreach ( $boxes as $bi => $box ) {
		foreach ( $box['items'] as $ii => $item ) {
			if ( $item['key'] === $key ) {
				return array( $bi, $ii, -1 );
			}
			foreach ( $item['children'] as $ci => $child ) {
				if ( $child === $key ) {
					return array( $bi, $ii, $ci );
				}
			}
		}
	}
	return null;
}

function boxedit_spot_for_new( array $boxes, array $tops, $index, array $placed, $rule, array $node = array(), $context = 'site' ) {
	if ( 'auto' === $rule && $node ) {
		$rules = boxedit_sort_rules();
		$pick  = boxedit_sort_pick( $node, boxedit_node_hints( $node ), boxedit_learned( $context ), $rules );
		$want  = '' !== $pick['box'] ? $pick['box'] : boxedit_box_slug( $rules[ $pick['rule'] ]['label'] );
		foreach ( $boxes as $bi => $box ) {
			if ( boxedit_box_slug( (string) $box['label'] ) === $want ) {
				return array( $bi, count( $box['items'] ) );
			}
		}
	} elseif ( 'near' !== $rule && 'auto' !== $rule ) {
		foreach ( $boxes as $bi => $box ) {
			if ( $box['id'] === $rule ) {
				return array( $bi, count( $box['items'] ) );
			}
		}
	}
	for ( $j = $index - 1; $j >= 0; $j-- ) {
		if ( isset( $placed[ $tops[ $j ] ] ) ) {
			$at = boxedit_locate( $boxes, $tops[ $j ] );
			if ( $at ) {
				return array( $at[0], $at[1] + 1 );
			}
		}
	}
	$total = count( $tops );
	for ( $j = $index + 1; $j < $total; $j++ ) {
		if ( isset( $placed[ $tops[ $j ] ] ) ) {
			$at = boxedit_locate( $boxes, $tops[ $j ] );
			if ( $at ) {
				return array( $at[0], $at[1] );
			}
		}
	}
	$last = count( $boxes ) - 1;
	return array( $last, count( $boxes[ $last ]['items'] ) );
}

function boxedit_roles_allow( $roles, array $opts ) {
	if ( empty( $roles ) || ! empty( $opts['all_roles'] ) ) {
		return true;
	}
	return (bool) array_intersect( (array) $roles, (array) $opts['roles'] );
}

function boxedit_place( array $tree, array $layout, $context = null ) {
	$context = null === $context ? boxedit_context() : $context;
	$nodes   = $tree['nodes'];
	$boxes   = array();
	$placed  = array();
	$fresh   = array();
	foreach ( (array) $layout['boxes'] as $box ) {
		$entry          = $box;
		$entry['items'] = array();
		foreach ( (array) $box['items'] as $item ) {
			$key = $item['key'];
			if ( ! isset( $nodes[ $key ] ) || 'sep' === $nodes[ $key ]['type'] || isset( $placed[ $key ] ) ) {
				continue;
			}
			$placed[ $key ] = true;
			$kids           = array();
			foreach ( (array) $item['children'] as $child ) {
				if ( ! isset( $nodes[ $child ] ) || 'sep' === $nodes[ $child ]['type'] || isset( $placed[ $child ] ) ) {
					continue;
				}
				$placed[ $child ] = true;
				$kids[]           = $child;
			}
			$entry['items'][] = array(
				'key'      => $key,
				'children' => $kids,
			);
		}
		$boxes[] = $entry;
	}
	if ( ! $boxes ) {
		return array(
			'boxes' => array(),
			'fresh' => array(),
		);
	}
	$tops = boxedit_tops_in_order( $tree );
	foreach ( $tops as $index => $key ) {
		if ( isset( $placed[ $key ] ) ) {
			continue;
		}
		$spot = boxedit_spot_for_new( $boxes, $tops, $index, $placed, isset( $layout['new'] ) ? $layout['new'] : 'auto', $tree['nodes'][ $key ], $context );
		array_splice(
			$boxes[ $spot[0] ]['items'],
			$spot[1],
			0,
			array(
				array(
					'key'      => $key,
					'children' => array(),
				),
			)
		);
		$placed[ $key ] = true;
		$fresh[ $key ]  = true;
	}
	foreach ( $tops as $parent ) {
		$after = $parent;
		foreach ( (array) $nodes[ $parent ]['children'] as $child ) {
			if ( isset( $placed[ $child ] ) || ! isset( $nodes[ $child ] ) ) {
				continue;
			}
			$at = boxedit_locate( $boxes, $parent );
			if ( ! $at ) {
				continue;
			}
			if ( -1 === $at[2] ) {
				$boxes[ $at[0] ]['items'][ $at[1] ]['children'][] = $child;
			} else {
				$pos = boxedit_locate( $boxes, $after );
				$ci  = ( $pos && $pos[0] === $at[0] && $pos[1] === $at[1] ) ? $pos[2] + 1 : $at[2] + 1;
				array_splice( $boxes[ $at[0] ]['items'][ $at[1] ]['children'], $ci, 0, array( $child ) );
				$after = $child;
			}
			$placed[ $child ] = true;
			$fresh[ $child ]  = true;
		}
	}
	return array(
		'boxes' => $boxes,
		'fresh' => $fresh,
	);
}

function boxedit_effective( array $tree, array $layout, array $opts ) {
	$placed = boxedit_place( $tree, $layout, isset( $opts['context'] ) ? $opts['context'] : null );
	$sets   = isset( $layout['items'] ) && is_array( $layout['items'] ) ? $layout['items'] : array();
	$out    = array();
	foreach ( $placed['boxes'] as $box ) {
		$box_ok = boxedit_roles_allow( isset( $box['roles'] ) ? $box['roles'] : array(), $opts );
		if ( ! $box_ok ) {
			continue;
		}
		$items = array();
		foreach ( $box['items'] as $item ) {
			$set = isset( $sets[ $item['key'] ] ) ? $sets[ $item['key'] ] : array();
			if ( ! empty( $set['hide'] ) || ! boxedit_roles_allow( isset( $set['roles'] ) ? $set['roles'] : array(), $opts ) ) {
				continue;
			}
			$kids = array();
			foreach ( $item['children'] as $child ) {
				$cset = isset( $sets[ $child ] ) ? $sets[ $child ] : array();
				if ( ! empty( $cset['hide'] ) || ! boxedit_roles_allow( isset( $cset['roles'] ) ? $cset['roles'] : array(), $opts ) ) {
					continue;
				}
				$kids[] = array(
					'key'  => $child,
					'node' => $tree['nodes'][ $child ],
					'set'  => $cset,
				);
			}
			$items[] = array(
				'key'      => $item['key'],
				'node'     => $tree['nodes'][ $item['key'] ],
				'set'      => $set,
				'children' => $kids,
			);
		}
		if ( $items ) {
			$out[] = array(
				'box'   => $box,
				'items' => $items,
			);
		}
	}
	return $out;
}

function boxedit_state_from_place( array $placed, array $layout ) {
	$state          = array_merge( boxedit_layout_defaults(), $layout );
	$state['boxes'] = $placed['boxes'];
	unset( $state['saved'], $state['by'] );
	return $state;
}
