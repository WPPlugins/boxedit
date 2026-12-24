<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function boxedit_register_pages() {
	$context = boxedit_context();
	$view    = boxedit_view_cap( $context );
	$board   = add_menu_page( __( 'Your boxes', 'boxedit' ), 'BoxEdit', $view, 'boxedit', 'boxedit_board_page', 'dashicons-screenoptions', 81 );
	add_submenu_page( 'boxedit', __( 'Your boxes', 'boxedit' ), __( 'Your boxes', 'boxedit' ), $view, 'boxedit', 'boxedit_board_page' );
	$arrange = add_submenu_page( 'boxedit', __( 'Arrange the menu', 'boxedit' ), __( 'Arrange', 'boxedit' ), boxedit_manage_cap( $context ), 'boxedit-arrange', 'boxedit_arrange_page' );

	BoxEdit_State::$board   = (string) $board;
	BoxEdit_State::$arrange = (string) $arrange;
}
add_action( 'admin_menu', 'boxedit_register_pages' );
add_action( 'network_admin_menu', 'boxedit_register_pages' );

function boxedit_page_assets( $hook ) {
	if ( '' !== BoxEdit_State::$board && BoxEdit_State::$board === $hook ) {
		wp_enqueue_style( 'boxedit-ui', BOXEDIT_URL . 'assets/ui.css', array( 'dashicons' ), BOXEDIT_VERSION );
		wp_enqueue_style( 'boxedit-board', BOXEDIT_URL . 'assets/board.css', array( 'boxedit-ui' ), BOXEDIT_VERSION );
		wp_enqueue_script( 'boxedit-board', BOXEDIT_URL . 'assets/board.js', array(), BOXEDIT_VERSION, true );
	}
	if ( '' !== BoxEdit_State::$arrange && BoxEdit_State::$arrange === $hook ) {
		$context = boxedit_context();
		if ( ! boxedit_can_manage( $context ) ) {
			return;
		}
		wp_enqueue_style( 'boxedit-ui', BOXEDIT_URL . 'assets/ui.css', array( 'dashicons' ), BOXEDIT_VERSION );
		wp_enqueue_style( 'boxedit-arrange', BOXEDIT_URL . 'assets/arrange.css', array( 'boxedit-ui' ), BOXEDIT_VERSION );
		wp_enqueue_script( 'boxedit-arrange', BOXEDIT_URL . 'assets/arrange.js', array(), BOXEDIT_VERSION, true );
		wp_add_inline_script( 'boxedit-arrange', 'window.boxeditData = ' . wp_json_encode( boxedit_arrange_payload( $context ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
	}
}
add_action( 'admin_enqueue_scripts', 'boxedit_page_assets' );

function boxedit_prefs() {
	$prefs = get_user_meta( get_current_user_id(), 'boxedit_prefs', true );
	$prefs = is_array( $prefs ) ? $prefs : array();
	return array(
		'closed' => isset( $prefs['closed'] ) && is_array( $prefs['closed'] ) ? array_values( array_filter( $prefs['closed'], 'is_string' ) ) : array(),
		'pages'  => isset( $prefs['pages'] ) ? (bool) $prefs['pages'] : true,
	);
}

function boxedit_live_tree( $context ) {
	global $menu, $submenu;
	if ( is_array( BoxEdit_State::$tree ) ) {
		return BoxEdit_State::$tree;
	}
	return boxedit_nodes( $menu, $submenu, $context );
}

function boxedit_dom_id( $id ) {
	return (string) preg_replace( '|[^a-zA-Z0-9_:.]|', '-', (string) $id );
}

function boxedit_print_icon( $icon, $label, $clone_id = '' ) {
	$icon = boxedit_icon_ok( $icon );
	if ( 0 === strpos( $icon, 'dashicons-' ) ) {
		echo '<span class="bx-ico dashicons ' . esc_attr( $icon ) . '" aria-hidden="true"></span>';
		return;
	}
	if ( 0 === strpos( $icon, 'data:image/svg+xml;base64,' ) ) {
		echo '<span class="bx-ico bx-ico-mask" aria-hidden="true"><span style="' . esc_attr( '-webkit-mask-image:url("' . $icon . '");mask-image:url("' . $icon . '")' ) . '"></span></span>';
		return;
	}
	if ( preg_match( '#^https?://#i', $icon ) ) {
		echo '<span class="bx-ico bx-ico-img" aria-hidden="true"><img src="' . esc_url( $icon ) . '" alt=""></span>';
		return;
	}
	$first  = mb_substr( html_entity_decode( (string) $label, ENT_QUOTES, 'UTF-8' ), 0, 1, 'UTF-8' );
	$letter = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $first, 'UTF-8' ) : strtoupper( $first );
	echo '<span class="bx-ico bx-ico-letter" data-clone="' . esc_attr( boxedit_dom_id( $clone_id ) ) . '" aria-hidden="true">' . esc_html( $letter ) . '</span>';
}

function boxedit_item_icon( array $item, array $tree ) {
	if ( ! empty( $item['set']['icon'] ) ) {
		return $item['set']['icon'];
	}
	$node = $item['node'];
	if ( 'top' === $node['type'] ) {
		return (string) $node['icon'];
	}
	if ( ! empty( $node['parent'] ) && isset( $tree['nodes'][ $node['parent'] ]['icon'] ) ) {
		return (string) $tree['nodes'][ $node['parent'] ]['icon'];
	}
	return 'dashicons-admin-generic';
}

function boxedit_box_style( $color ) {
	$color = boxedit_sanitize_color( $color );
	$color = '' !== $color ? $color : '#475569';
	$rgb   = boxedit_hex_rgb( $color );
	return '--bx:' . $color . ';--bx-rgb:' . implode( ',', $rgb ) . ';--bx-ink:' . boxedit_ink( $color ) . ';--bx-deep:' . boxedit_mix( $color, '#000000', 0.42 );
}

function boxedit_page_head( $title, $sub, array $actions = array() ) {
	echo '<header class="bx-ui-head">';
	echo '<div class="bx-brand"><img class="bx-brand-mark" src="' . esc_url( BOXEDIT_URL . 'assets/boxedit-mark.svg' ) . '" width="40" height="40" alt="">';
	/* translators: %s: name of the company that makes the plugin */
	echo '<span class="bx-brand-text"><span class="bx-brand-name">BoxEdit</span><span class="bx-brand-by">' . esc_html( sprintf( __( 'by %s', 'boxedit' ), 'WalletUp' ) ) . '</span></span></div>';
	echo '<div class="bx-head-main"><h1>' . esc_html( $title ) . '</h1>';
	if ( '' !== $sub ) {
		echo '<p class="bx-head-sub">' . esc_html( $sub ) . '</p>';
	}
	echo '</div>';
	if ( $actions ) {
		echo '<div class="bx-head-actions">';
		foreach ( $actions as $action ) {
			$class = 'bx-btn' . ( ! empty( $action['primary'] ) ? ' bx-btn--primary' : '' ) . ( ! empty( $action['quiet'] ) ? ' bx-btn--quiet' : '' ) . ( ! empty( $action['class'] ) ? ' ' . $action['class'] : '' );
			echo '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $action['href'] ) . '">';
			if ( ! empty( $action['icon'] ) ) {
				echo '<span class="dashicons ' . esc_attr( $action['icon'] ) . '" aria-hidden="true"></span>';
			}
			echo '<span>' . esc_html( $action['label'] ) . '</span></a>';
		}
		echo '</div>';
	}
	echo '</header><hr class="wp-header-end">';
}

function boxedit_board_page() {
	$context = boxedit_context();
	$tree    = boxedit_live_tree( $context );
	$layout  = boxedit_get_layout( $context );
	$active  = boxedit_has_layout( $layout ) && ! boxedit_paused();
	$plan    = $active ? $layout : array_merge( $layout, array( 'boxes' => boxedit_suggest_native( $tree )['boxes'] ) );
	$as      = BoxEdit_State::$as;
	$opts    = boxedit_view_opts( $context );
	if ( '' !== $as ) {
		$opts = array(
			'roles'     => array( $as ),
			'all_roles' => false,
		);
	}
	$opts['context'] = $context;
	$effective       = boxedit_effective( $tree, $plan, $opts );
	$prefs           = boxedit_prefs();
	$manager         = boxedit_can_manage( $context );
	$watcher         = $manager || '' !== $as;
	$arrange         = boxedit_admin_url( 'admin.php?page=boxedit-arrange', $context );
	$show            = __( 'Show the pages inside', 'boxedit' );
	$hide            = __( 'Hide the pages inside', 'boxedit' );

	echo '<div class="wrap bx-ui bx-board' . ( $prefs['pages'] ? '' : ' bx-no-pages' ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'boxedit-prefs' ) ) . '" data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '">';
	$actions = array();
	if ( $manager && '' === $as && boxedit_has_layout( $layout ) && ! boxedit_off_requested() ) {
		$actions[] = array(
			'href'  => boxedit_off_url(),
			'label' => __( 'Show the WordPress menu here', 'boxedit' ),
			'icon'  => 'dashicons-menu',
			'quiet' => true,
			'class' => 'bx-off-link',
		);
	}
	if ( $manager ) {
		$actions[] = array(
			'href'    => $arrange,
			'label'   => __( 'Arrange the menu', 'boxedit' ),
			'icon'    => 'dashicons-move',
			'primary' => true,
			'class'   => 'bx-arrange-link',
		);
	}
	boxedit_page_head(
		__( 'Your boxes', 'boxedit' ),
		__( 'Every page of this site, in the boxes of your side menu.', 'boxedit' ),
		$actions
	);
	echo '<div class="bx-ui-toolbar bx-board-tools">';
	echo '<div class="bx-search bx-find"><span class="dashicons dashicons-search" aria-hidden="true"></span>';
	echo '<label class="screen-reader-text" for="bx-q">' . esc_html__( 'Find a page', 'boxedit' ) . '</label>';
	echo '<input id="bx-q" class="bx-input" type="search" autocomplete="off" placeholder="' . esc_attr__( 'Find a page', 'boxedit' ) . '"></div>';
	echo '<button type="button" class="bx-btn bx-pages-toggle" aria-pressed="' . ( $prefs['pages'] ? 'true' : 'false' ) . '" data-show="' . esc_attr( $show ) . '" data-hide="' . esc_attr( $hide ) . '" data-shown="' . esc_attr__( 'The pages inside each item are showing.', 'boxedit' ) . '" data-hidden="' . esc_attr__( 'The pages inside each item are hidden.', 'boxedit' ) . '">';
	echo '<span class="dashicons ' . esc_attr( $prefs['pages'] ? 'dashicons-hidden' : 'dashicons-visibility' ) . '" aria-hidden="true"></span><span class="bx-pages-label">' . esc_html( $prefs['pages'] ? $hide : $show ) . '</span></button>';
	if ( $watcher && 'site' === $context ) {
		echo '<form class="bx-as bx-inline-field" method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '"><input type="hidden" name="page" value="boxedit"><input type="hidden" name="boxedit_as_nonce" value="' . esc_attr( '' !== BoxEdit_State::$as_key ? BoxEdit_State::$as_key : wp_create_nonce( 'boxedit-as' ) ) . '">';
		echo '<label for="bx-as-role">' . esc_html__( 'See it as', 'boxedit' ) . '</label><select id="bx-as-role" class="bx-select" name="boxedit_as" data-bx-autosubmit><option value="">' . esc_html__( 'Me', 'boxedit' ) . '</option>';
		$viewable = boxedit_viewable_roles();
		foreach ( wp_roles()->get_names() as $role => $name ) {
			if ( ! in_array( (string) $role, $viewable, true ) ) {
				continue;
			}
			echo '<option value="' . esc_attr( $role ) . '"' . selected( $as, $role, false ) . '>' . esc_html( translate_user_role( $name ) ) . '</option>';
		}
		echo '</select><button class="bx-btn bx-as-go">' . esc_html__( 'Show', 'boxedit' ) . '</button></form>';
	}
	echo '</div>';
	echo '<p class="bx-said screen-reader-text" role="status" aria-live="polite"></p>';

	if ( $watcher && 'site' === $context ) {
		if ( '' !== $as ) {
			$names = wp_roles()->get_names();
			/* translators: %s: name of a user role, such as Editor */
			echo '<div class="bx-callout bx-as-note"><p>' . esc_html( sprintf( __( 'This is exactly what someone with the %s role sees, the side menu included. WordPress built it for that role.', 'boxedit' ), translate_user_role( $names[ $as ] ) ) ) . '</p>';
			echo '<a class="bx-btn" href="' . esc_url( admin_url( 'admin.php?page=boxedit' ) ) . '"><span class="dashicons dashicons-undo" aria-hidden="true"></span><span>' . esc_html__( 'Back to my own view', 'boxedit' ) . '</span></a></div>';
		}
	}

	if ( $manager && ! $active ) {
		echo '<div class="bx-callout"><p>' . esc_html__( 'These boxes show your side menu as it is now, split where it has dividers. Arrange them once and the side menu will match your boxes.', 'boxedit' ) . '</p></div>';
	}

	echo '<div class="bx-grid">';
	foreach ( $effective as $entry ) {
		$box    = $entry['box'];
		$bid    = boxedit_box_id( $box['id'] );
		$closed = in_array( $bid, $prefs['closed'], true );
		$name   = '' !== trim( (string) $box['label'] ) ? $box['label'] : __( 'Menu', 'boxedit' );
		$body   = 'bx-body-' . $bid;
		echo '<section class="bx-box' . ( $closed ? ' is-closed' : '' ) . '" data-box="' . esc_attr( $bid ) . '" style="' . esc_attr( boxedit_box_style( (string) $box['color'] ) ) . '">';
		echo '<h2 class="bx-lid"><button type="button" class="bx-lid-btn" aria-expanded="' . ( $closed ? 'false' : 'true' ) . '" aria-controls="' . esc_attr( $body ) . '">';
		boxedit_print_icon( '' !== $box['icon'] ? $box['icon'] : 'dashicons-screenoptions', $name );
		echo '<span class="bx-lid-name">' . esc_html( $name ) . '</span>';
		echo '<span class="bx-lid-count">' . esc_html( number_format_i18n( count( $entry['items'] ) ) ) . '</span>';
		echo '<span class="bx-lid-caret dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button></h2>';
		echo '<ul class="bx-body" id="' . esc_attr( $body ) . '"' . ( $closed ? ' hidden' : '' ) . '>';
		foreach ( $entry['items'] as $item ) {
			$label = boxedit_plain_label( $item['node'], $item['set'] );
			$label = '' !== $label ? $label : __( '(no name)', 'boxedit' );
			$find  = array( $label );
			foreach ( $item['children'] as $kid ) {
				$find[] = boxedit_plain_label( $kid['node'], $kid['set'] );
			}
			$clone = 'top' === $item['node']['type'] ? (string) $item['node']['id'] : '';
			echo '<li class="bx-tile" data-find="' . esc_attr( strtolower( implode( ' ', $find ) ) ) . '"';
			if ( ! empty( $item['set']['color'] ) ) {
				echo ' style="' . esc_attr( boxedit_box_style( $item['set']['color'] ) ) . '"';
			}
			echo '>';
			echo '<a class="bx-tile-main" href="' . esc_url( boxedit_absolute( boxedit_item_link( $item ), $context ) ) . '">';
			boxedit_print_icon( boxedit_item_icon( $item, $tree ), $label, $clone );
			echo '<span class="bx-name">' . esc_html( $label ) . '</span>';
			if ( ! empty( $item['node']['count'] ) ) {
				echo '<span class="bx-badge">' . esc_html( number_format_i18n( (int) $item['node']['count'] ) ) . '</span>';
			}
			echo '</a>';
			if ( $item['children'] ) {
				echo '<ul class="bx-pages">';
				foreach ( $item['children'] as $kid ) {
					$klabel = boxedit_plain_label( $kid['node'], $kid['set'] );
					if ( '' === $klabel ) {
						continue;
					}
					echo '<li><a href="' . esc_url( boxedit_absolute( $kid['node']['url'], $context ) ) . '" data-find="' . esc_attr( strtolower( $klabel ) ) . '">' . esc_html( $klabel );
					if ( ! empty( $kid['node']['count'] ) ) {
						echo ' <span class="bx-badge">' . esc_html( number_format_i18n( (int) $kid['node']['count'] ) ) . '</span>';
					}
					echo '</a></li>';
				}
				echo '</ul>';
			}
			echo '</li>';
		}
		echo '</ul></section>';
	}
	echo '</div>';
	/* translators: %s: the words someone typed in the search box */
	echo '<p class="bx-nothing" hidden data-template="' . esc_attr__( 'Nothing matches “%s”. Try a shorter word.', 'boxedit' ) . '"></p>';
	echo '</div>';
}

function boxedit_arrange_strings() {
	return array(
		'save'          => __( 'Save the menu', 'boxedit' ),
		'saving'        => __( 'Saving…', 'boxedit' ),
		'savedFlash'    => __( 'Saved. The side menu now matches your boxes.', 'boxedit' ),
		'allSaved'      => __( 'All changes saved', 'boxedit' ),
		'unsaved'       => __( 'Unsaved changes', 'boxedit' ),
		'notYet'        => __( 'This is your side menu as it is now, split where it has dividers. Save it to make the side menu match your boxes.', 'boxedit' ),
		'undo'          => __( 'Undo', 'boxedit' ),
		'redo'          => __( 'Redo', 'boxedit' ),
		'sort'          => __( 'Sort for me', 'boxedit' ),
		'sortedNote'    => __( 'Sorted by what each plugin says about itself and by where you put things before. Look it over, then save.', 'boxedit' ),
		/* translators: %s: the reason an item was put in its box */
		'why'           => __( 'Why here: %s', 'boxedit' ),
		'addBox'        => __( 'Add a box', 'boxedit' ),
		'newBox'        => __( 'New box', 'boxedit' ),
		'more'          => _x( 'More', 'toolbar button', 'boxedit' ),
		'startOver'     => __( 'Start from the WordPress order', 'boxedit' ),
		'startOverAsk'  => __( 'Put every menu back in the WordPress order, with the original names, icons and colors? Nothing changes on the site until you save.', 'boxedit' ),
		'startOverYes'  => __( 'Start over', 'boxedit' ),
		'versions'      => __( 'Earlier versions', 'boxedit' ),
		'noVersions'    => __( 'No earlier versions yet. Each save keeps the one before it.', 'boxedit' ),
		'load'          => __( 'Load', 'boxedit' ),
		'loaded'        => __( 'Loaded. Save to use it.', 'boxedit' ),
		'download'      => __( 'Download a copy', 'boxedit' ),
		'upload'        => __( 'Load a copy from a file', 'boxedit' ),
		'badFile'       => __( 'That file is not a BoxEdit copy.', 'boxedit' ),
		'wpMenu'        => __( 'Go back to the WordPress menu', 'boxedit' ),
		'wpMenuAsk'     => __( 'Turn off your boxes and show the WordPress menu again? Your arrangement stays under Earlier versions.', 'boxedit' ),
		'wpMenuYes'     => __( 'Show the WordPress menu', 'boxedit' ),
		'wpMenuDone'    => __( 'The side menu is back to the WordPress menu.', 'boxedit' ),
		'cancel'        => __( 'Cancel', 'boxedit' ),
		'close'         => __( 'Close', 'boxedit' ),
		'done'          => __( 'Done', 'boxedit' ),
		/* translators: %s: item or box name */
		'moveHandle'    => __( 'Move %s', 'boxedit' ),
		/* translators: %s: item or box name */
		'options'       => __( 'Options for %s', 'boxedit' ),
		'rename'        => __( 'Rename', 'boxedit' ),
		'name'          => __( 'Name', 'boxedit' ),
		'icon'          => __( 'Change the icon', 'boxedit' ),
		'iconFind'      => __( 'Find an icon', 'boxedit' ),
		'iconImage'     => __( 'Or paste an image address or SVG code', 'boxedit' ),
		'iconUse'       => __( 'Use this image', 'boxedit' ),
		'iconOriginal'  => __( 'Use the original icon', 'boxedit' ),
		'iconBad'       => __( 'Paste an address that starts with https:// or SVG code that starts with <svg.', 'boxedit' ),
		'color'         => __( 'Change the color', 'boxedit' ),
		'colorBox'      => __( 'Same as its box', 'boxedit' ),
		'colorAny'      => __( 'Any color', 'boxedit' ),
		'who'           => __( 'Who sees it', 'boxedit' ),
		'whoAll'        => __( 'Everyone who is allowed to open it', 'boxedit' ),
		'whoSome'       => __( 'Only these roles', 'boxedit' ),
		'whoNone'       => __( 'Nobody: hide it from the side menu', 'boxedit' ),
		'whoNote'       => __( 'This only changes the side menu. The page itself still opens for anyone allowed to use it.', 'boxedit' ),
		'hide'          => __( 'Hide from the side menu', 'boxedit' ),
		'show'          => __( 'Show in the side menu', 'boxedit' ),
		'moveTo'        => __( 'Move to…', 'boxedit' ),
		'moveBoxes'     => __( 'Into a box', 'boxedit' ),
		'moveInside'    => __( 'Inside another item', 'boxedit' ),
		'reset'         => __( 'Put it back as it was', 'boxedit' ),
		'open'          => __( 'Open the page', 'boxedit' ),
		/* translators: %s: item name */
		'showPages'     => __( 'Show the pages inside %s', 'boxedit' ),
		'style'         => __( 'Side menu style', 'boxedit' ),
		'styleSection'  => __( 'A titled section', 'boxedit' ),
		'styleSecNote'  => __( 'The box name shows as a small title above its items.', 'boxedit' ),
		'stylePlain'    => __( 'A plain divider', 'boxedit' ),
		'stylePlNote'   => __( 'A thin line separates this box from the one above. No title.', 'boxedit' ),
		'styleFold'     => __( 'One menu with everything inside', 'boxedit' ),
		'styleFdNote'   => __( 'The box becomes one entry in the side menu, and its items open from it.', 'boxedit' ),
		'removeBox'     => __( 'Remove this box', 'boxedit' ),
		/* translators: %s: name of the box that received the items */
		'removedBox'    => __( 'Box removed. Its items moved to %s.', 'boxedit' ),
		'lastBox'       => __( 'Keep at least one box. Add another box first.', 'boxedit' ),
		'boxName'       => __( 'Box name', 'boxedit' ),
		'renameBox'     => __( 'Rename the box', 'boxedit' ),
		'emptyBox'      => __( 'Drag items here', 'boxedit' ),
		'tagNew'        => __( 'New', 'boxedit' ),
		'tagHidden'     => __( 'Hidden', 'boxedit' ),
		'tagSome'       => __( 'Some roles', 'boxedit' ),
		'tagGone'       => __( 'Plugin off', 'boxedit' ),
		'goneTitle'     => __( 'Not here right now', 'boxedit' ),
		'goneNote'      => __( 'These came from plugins that are switched off. Each one goes back to its place when its plugin is on again.', 'boxedit' ),
		'forget'        => __( 'Forget them', 'boxedit' ),
		'forgotten'     => __( 'They will be forgotten when you save.', 'boxedit' ),
		'preview'       => __( 'Side menu preview', 'boxedit' ),
		'previewAs'     => __( 'Preview as', 'boxedit' ),
		'seesNote'      => __( 'Exactly what someone with this role can open, in the order they see it.', 'boxedit' ),
		/* translators: %s: web address */
		'away'          => __( 'Someone with this role never sees the admin. They are sent to %s instead.', 'boxedit' ),
		/* translators: %s: list of role names */
		'canOpen'       => __( 'Can open this page now: %s.', 'boxedit' ),
		'nobodyOpen'    => __( 'No role on this site can open this page.', 'boxedit' ),
		'newAuto'       => __( 'Sort it into the right box for me', 'boxedit' ),
		'arrangers'     => __( 'Who can arrange the menu', 'boxedit' ),
		'arrangersNote' => __( 'Administrators always can.', 'boxedit' ),
		'settings'      => __( 'Settings', 'boxedit' ),
		'newGo'         => __( 'When a plugin adds a new menu', 'boxedit' ),
		'newNear'       => __( 'Put it next to where WordPress places it', 'boxedit' ),
		/* translators: %s: box name */
		'newIn'         => __( 'Put it in “%s”', 'boxedit' ),
		'tint'          => __( 'Color the side menu icons and titles', 'boxedit' ),
		'bar'           => __( 'Show BoxEdit in the top toolbar', 'boxedit' ),
		'land'          => __( 'Open your boxes right after signing in', 'boxedit' ),
		/* translators: 1: item name, 2: box name */
		'movedTo'       => __( '%1$s moved to %2$s.', 'boxedit' ),
		/* translators: 1: box name, 2: its new position, 3: number of boxes */
		'boxMoved'      => __( 'The %1$s box is now number %2$s of %3$s.', 'boxedit' ),
		/* translators: 1: item name, 2: name of the item it went into */
		'nestedIn'      => __( '%1$s is now inside %2$s.', 'boxedit' ),
		/* translators: %s: reason given by the server */
		'error'         => __( 'Saving did not work: %s', 'boxedit' ),
		'errorNet'      => __( 'Saving did not work. Check your connection, then press Save the menu again.', 'boxedit' ),
		'noName'        => __( '(no name)', 'boxedit' ),
		'locked'        => __( 'BoxEdit always stays in your menu, so you can come back here.', 'boxedit' ),
		'keys'          => __( 'To move without dragging, focus a handle and press the arrow keys.', 'boxedit' ),
		'board'         => __( 'See your boxes', 'boxedit' ),
		/* translators: %s: original menu name */
		'renamedFrom'   => __( 'was %s', 'boxedit' ),
		'leave'         => __( 'You have unsaved changes. Leave anyway?', 'boxedit' ),
	);
}

function boxedit_payload_node( array $node, $live, $context ) {
	$top = 'top' === $node['type'];
	return array(
		'type'   => $node['type'],
		'label'  => isset( $node['label'] ) ? (string) $node['label'] : '',
		'icon'   => $top && isset( $node['icon'] ) ? boxedit_icon_ok( $node['icon'] ) : '',
		'sid'    => $top && isset( $node['id'] ) ? boxedit_dom_id( $node['id'] ) : '',
		'url'    => esc_url_raw( boxedit_absolute( isset( $node['url'] ) ? $node['url'] : '', $context ) ),
		'parent' => isset( $node['parent'] ) ? (string) $node['parent'] : '',
		'kids'   => $top && isset( $node['children'] ) ? array_values( (array) $node['children'] ) : array(),
		'live'   => (bool) $live,
		'count'  => isset( $node['count'] ) ? (int) $node['count'] : 0,
	);
}

function boxedit_when( $stamp ) {
	return $stamp ? date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $stamp ) : '';
}

function boxedit_arrange_payload( $context ) {
	$tree     = boxedit_live_tree( $context );
	$registry = boxedit_registry( $context );
	$all      = $tree;
	foreach ( $registry as $key => $entry ) {
		if ( isset( $all['nodes'][ $key ] ) || ! is_array( $entry ) || empty( $entry['type'] ) || 'sep' === $entry['type'] ) {
			continue;
		}
		$entry['key'] = $key;
		if ( 'top' === $entry['type'] && ! isset( $entry['children'] ) ) {
			$entry['children'] = array();
		}
		$entry['ghost']       = true;
		$all['nodes'][ $key ] = $entry;
	}
	$layout   = boxedit_get_layout( $context );
	$has      = boxedit_has_layout( $layout );
	$native   = boxedit_suggest_native( $tree );
	$why      = array();
	$sorted   = boxedit_suggest_sorted( $tree, $context, $why );
	$start    = boxedit_place( $all, $has ? $layout : array_merge( $layout, array( 'boxes' => $native['boxes'] ) ) );
	$settings = array_intersect_key( $layout, array_flip( array( 'items', 'new', 'tint', 'bar', 'land' ) ) );
	$nodes    = array();
	foreach ( $all['nodes'] as $key => $node ) {
		if ( 'sep' !== $node['type'] ) {
			$nodes[ $key ] = boxedit_payload_node( $node, empty( $node['ghost'] ), $context );
		}
	}
	$roles = array();
	$sees  = array();
	if ( 'site' === $context ) {
		foreach ( wp_roles()->get_names() as $id => $name ) {
			$roles[]     = array(
				'id'   => (string) $id,
				'name' => translate_user_role( $name ),
				'view' => boxedit_role_viewable( $id ),
			);
			$view        = boxedit_tree_for_role( $all, $id );
			$sees[ $id ] = array_keys(
				array_filter(
					$view['nodes'],
					function ( $node ) {
						return 'sep' !== $node['type'];
					}
				)
			);
		}
	}
	$versions = array();
	foreach ( boxedit_revisions( $context ) as $i => $rev ) {
		$who        = ! empty( $rev['by'] ) ? get_userdata( (int) $rev['by'] ) : false;
		$versions[] = array(
			'i'     => $i,
			'when'  => boxedit_when( isset( $rev['saved'] ) ? $rev['saved'] : 0 ),
			'who'   => $who ? $who->display_name : '',
			'boxes' => isset( $rev['boxes'] ) ? count( (array) $rev['boxes'] ) : 0,
		);
	}
	return array(
		'context'  => $context,
		'ajax'     => admin_url( 'admin-ajax.php' ),
		'nonce'    => wp_create_nonce( 'boxedit-save' ),
		'boardUrl' => boxedit_admin_url( 'admin.php?page=boxedit', $context ),
		'saved'    => $has,
		'state'    => boxedit_state_from_place( $start, $settings ),
		'native'   => $native['boxes'],
		'sorted'   => $sorted['boxes'],
		'why'      => $why,
		'sees'     => $sees,
		'grant'    => 'site' === $context && current_user_can( 'manage_options' ),
		'asUrl'    => 'site' === $context ? admin_url( 'admin.php' ) : '',
		'asNonce'  => wp_create_nonce( 'boxedit-as' ),
		'arrange'  => 'site' === $context ? boxedit_arranger_roles() : array(),
		'fresh'    => $has ? array_keys( $start['fresh'] ) : array(),
		'nodes'    => $nodes,
		'roles'    => $roles,
		'myRoles'  => boxedit_user_roles(),
		'palette'  => boxedit_palette(),
		'icons'    => array_keys( boxedit_dashicon_list() ),
		'locked'   => array( 'm:boxedit', 's:boxedit>boxedit', 's:boxedit>boxedit-arrange' ),
		'versions' => $versions,
		't'        => boxedit_arrange_strings(),
	);
}

function boxedit_arrange_page() {
	$context = boxedit_context();
	if ( ! boxedit_can_manage( $context ) ) {
		wp_die( esc_html__( 'You are not allowed to arrange the menu.', 'boxedit' ), 403 );
	}
	echo '<div class="wrap bx-ui bx-arrange">';
	boxedit_page_head(
		__( 'Arrange the menu', 'boxedit' ),
		__( 'Drag pages between boxes, rename them and choose who sees them. Nothing changes until you save.', 'boxedit' ),
		array(
			array(
				'href'  => boxedit_admin_url( 'admin.php?page=boxedit', $context ),
				'label' => __( 'Your boxes', 'boxedit' ),
				'icon'  => 'dashicons-screenoptions',
				'quiet' => true,
			),
		)
	);
	echo '<div id="boxedit-app" class="bx-app"><p class="bx-nojs">' . esc_html__( 'Arranging the menu needs JavaScript. Turn it on in your browser, then reload this page.', 'boxedit' ) . '</p></div>';
	echo '</div>';
}

function boxedit_admin_bar( $bar ) {
	if ( ! is_user_logged_in() || ! is_object( $bar ) ) {
		return;
	}
	$context = is_network_admin() ? 'network' : 'site';
	if ( ! current_user_can( boxedit_view_cap( $context ) ) ) {
		return;
	}
	$layout = boxedit_get_layout( $context );
	if ( empty( $layout['bar'] ) ) {
		return;
	}
	$bar->add_node(
		array(
			'id'    => 'boxedit',
			'title' => '<span class="ab-icon dashicons dashicons-screenoptions" aria-hidden="true"></span><span class="ab-label">' . esc_html__( 'Boxes', 'boxedit' ) . '</span>',
			'href'  => boxedit_admin_url( 'admin.php?page=boxedit', $context ),
			'meta'  => array( 'title' => __( 'See every page of your site in boxes', 'boxedit' ) ),
		)
	);
	if ( ! is_admin() || ! boxedit_has_layout( $layout ) || boxedit_off_requested() || ! boxedit_can_manage( $context ) ) {
		return;
	}
	$bar->add_node(
		array(
			'parent' => 'boxedit',
			'id'     => 'boxedit-off',
			'title'  => esc_html__( 'Show the WordPress menu here', 'boxedit' ),
			'href'   => boxedit_off_url(),
		)
	);
}
add_action( 'admin_bar_menu', 'boxedit_admin_bar', 70 );

function boxedit_bar_style() {
	if ( ! is_admin_bar_showing() ) {
		return;
	}
	wp_add_inline_style( 'admin-bar', '#wpadminbar #wp-admin-bar-boxedit .ab-icon{top:2px}#wpadminbar #wp-admin-bar-boxedit .ab-icon::before{content:"\f180"}' );
}
add_action( 'admin_enqueue_scripts', 'boxedit_bar_style' );
add_action( 'wp_enqueue_scripts', 'boxedit_bar_style' );

function boxedit_login_redirect( $to, $requested, $user ) {
	if ( ! $user instanceof WP_User || ! $user->has_cap( boxedit_view_cap( 'site' ) ) ) {
		return $to;
	}
	$layout = boxedit_get_layout( 'site' );
	if ( empty( $layout['land'] ) ) {
		return $to;
	}
	$admin = admin_url();
	if ( '' !== (string) $requested && untrailingslashit( (string) $requested ) !== untrailingslashit( $admin ) ) {
		return $to;
	}
	if ( untrailingslashit( (string) $to ) !== untrailingslashit( $admin ) && untrailingslashit( (string) $to ) !== untrailingslashit( admin_url( 'index.php' ) ) ) {
		return $to;
	}
	return admin_url( 'admin.php?page=boxedit' );
}
add_filter( 'login_redirect', 'boxedit_login_redirect', 30, 3 );

function boxedit_action_links( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=boxedit-arrange' ) ) . '">' . esc_html__( 'Arrange the menu', 'boxedit' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( BOXEDIT_FILE ), 'boxedit_action_links' );

function boxedit_paused_notice() {
	if ( ! boxedit_off_requested() || ! boxedit_can_manage( boxedit_context() ) ) {
		return;
	}
	echo '<div class="notice notice-info"><p>' . esc_html__( 'BoxEdit is paused on this page, so the side menu shows the WordPress menu. Leave the page to bring your boxes back.', 'boxedit' ) . '</p></div>';
}
add_action( 'admin_notices', 'boxedit_paused_notice' );
add_action( 'network_admin_notices', 'boxedit_paused_notice' );

function boxedit_preview_rows( array $menu, array $submenu ) {
	$rows = array();
	foreach ( $menu as $raw ) {
		$row = boxedit_pad_row( $raw, 7 );
		$cls = (string) $row[4];
		$box = preg_match( '/boxedit-c-([a-z0-9_-]+)/', $cls, $m ) ? $m[1] : '';
		if ( false !== strpos( $cls, 'wp-menu-separator' ) ) {
			if ( $rows && 'sep' !== end( $rows )['kind'] ) {
				$rows[] = array( 'kind' => 'sep' );
			}
			continue;
		}
		$title = boxedit_split_title( $row[0] );
		if ( false !== strpos( $cls, 'boxedit-head' ) ) {
			$rows[] = array(
				'kind'  => 'head',
				'label' => $title['label'],
				'box'   => $box,
			);
			continue;
		}
		$kids = array();
		foreach ( isset( $submenu[ $row[2] ] ) ? (array) $submenu[ $row[2] ] : array() as $sub ) {
			$sub    = boxedit_pad_row( $sub, 4 );
			$kids[] = boxedit_split_title( $sub[0] )['label'];
		}
		$rows[] = array(
			'kind'  => 'item',
			'label' => $title['label'],
			'count' => $title['count'],
			'icon'  => boxedit_icon_ok( (string) $row[6] ),
			'id'    => boxedit_dom_id( $row[5] ),
			'box'   => $box,
			'fold'  => false !== strpos( $cls, 'boxedit-fold' ),
			'kids'  => $kids,
		);
	}
	if ( $rows && 'sep' === end( $rows )['kind'] ) {
		array_pop( $rows );
	}
	return $rows;
}

function boxedit_preview_json() {
	if ( '' === BoxEdit_State::$as || ! BoxEdit_State::$as_preview ) {
		return;
	}
	global $menu, $submenu;
	$tree   = boxedit_nodes( $menu, $submenu, 'site' );
	$raw    = BoxEdit_State::$as_layout;
	$layout = is_array( $raw ) ? boxedit_sanitize_layout( $raw, 'site' ) : boxedit_get_layout( 'site' );
	if ( boxedit_has_layout( $layout ) ) {
		$effective = boxedit_effective(
			$tree,
			$layout,
			array(
				'roles'     => array( BoxEdit_State::$as ),
				'all_roles' => false,
				'context'   => 'site',
			)
		);
		$built     = boxedit_build( $tree, $effective, '', 'site', false );
		$rows      = boxedit_preview_rows( $built['menu'], $built['submenu'] );
	} else {
		$rows = boxedit_preview_rows( (array) $menu, (array) $submenu );
	}
	$keys = array();
	foreach ( $tree['nodes'] as $key => $node ) {
		if ( 'sep' !== $node['type'] ) {
			$keys[] = $key;
		}
	}
	wp_send_json_success(
		array(
			'role' => BoxEdit_State::$as,
			'rows' => $rows,
			'keys' => $keys,
		)
	);
}
add_action( 'admin_init', 'boxedit_preview_json', PHP_INT_MAX );

function boxedit_as_redirect( $location ) {
	if ( '' === BoxEdit_State::$as ) {
		return $location;
	}
	$location = (string) $location;
	$admin    = admin_url();
	if ( 0 === strpos( $location, $admin ) || ! preg_match( '#^[a-z][a-z0-9+.-]*://#i', $location ) ) {
		return $location;
	}
	if ( BoxEdit_State::$as_preview ) {
		wp_send_json_success(
			array(
				'role' => BoxEdit_State::$as,
				'rows' => array(),
				'keys' => array(),
				'away' => esc_url_raw( $location ),
			)
		);
	}
	$names = wp_roles()->get_names();
	$name  = isset( $names[ BoxEdit_State::$as ] ) ? translate_user_role( $names[ BoxEdit_State::$as ] ) : BoxEdit_State::$as;
	wp_die(
		'<p>' . esc_html(
			sprintf(
				/* translators: 1: name of a user role, 2: web address they are sent to */
				__( 'Someone with the %1$s role never sees the admin. They are sent to %2$s instead.', 'boxedit' ),
				$name,
				$location
			)
		) . '</p><p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=boxedit' ) ) . '">' . esc_html__( 'Back to my own view', 'boxedit' ) . '</a></p>',
		esc_html__( 'Your boxes', 'boxedit' ),
		array( 'response' => 200 )
	);
	return $location;
}
add_filter( 'wp_redirect', 'boxedit_as_redirect', PHP_INT_MAX );
