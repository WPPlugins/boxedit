<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function boxedit_ajax_expired() {
	wp_send_json_error( array( 'message' => __( 'This page has expired. Reload it and try again.', 'boxedit' ) ), 403 );
}

function boxedit_ajax_denied() {
	wp_send_json_error( array( 'message' => __( 'You are not allowed to arrange the menu.', 'boxedit' ) ), 403 );
}

function boxedit_ajax_refused() {
	wp_send_json_error( array( 'message' => __( 'The database did not accept the menu.', 'boxedit' ) ), 500 );
}

function boxedit_ajax_save() {
	if ( ! check_ajax_referer( 'boxedit-save', 'nonce', false ) ) {
		boxedit_ajax_expired();
	}
	$context = boxedit_valid_context( isset( $_POST['context'] ) ? sanitize_key( wp_unslash( $_POST['context'] ) ) : 'site' );
	if ( ! boxedit_can_manage( $context ) ) {
		boxedit_ajax_denied();
	}
	$layout = boxedit_decode_json( isset( $_POST['layout'] ) ? wp_strip_all_tags( wp_unslash( $_POST['layout'] ) ) : '' );
	if ( null === $layout ) {
		wp_send_json_error( array( 'message' => __( 'The menu arrived empty. Reload the page and try again.', 'boxedit' ) ), 400 );
	}
	$clean = boxedit_has_layout( boxedit_sanitize_layout( $layout, $context ) ) ? boxedit_save_layout( $layout, $context ) : boxedit_clear_layout( $context );
	if ( null === $clean ) {
		boxedit_ajax_refused();
	}
	$forget = boxedit_decode_json( isset( $_POST['forget'] ) ? wp_strip_all_tags( wp_unslash( $_POST['forget'] ) ) : '' );
	if ( is_array( $forget ) ) {
		$keys = array_filter( array_map( 'boxedit_sanitize_key_ref', array_filter( $forget, 'is_string' ) ) );
		boxedit_registry_forget( array_slice( array_values( $keys ), 0, 3000 ), $context );
	}
	if ( boxedit_has_layout( $clean ) ) {
		boxedit_learn( $clean, boxedit_tree_from_registry( $context ), $context );
	}
	$arrangers = boxedit_decode_json( isset( $_POST['arrangers'] ) ? wp_strip_all_tags( wp_unslash( $_POST['arrangers'] ) ) : '' );
	if ( 'site' === $context && is_array( $arrangers ) && current_user_can( 'manage_options' ) ) {
		boxedit_set_arrangers( boxedit_sanitize_roles( $arrangers, $context ) );
	}
	wp_send_json_success(
		array(
			'layout' => $clean,
			'boxes'  => count( $clean['boxes'] ),
		)
	);
}
add_action( 'wp_ajax_boxedit_save', 'boxedit_ajax_save' );

function boxedit_ajax_clear() {
	if ( ! check_ajax_referer( 'boxedit-save', 'nonce', false ) ) {
		boxedit_ajax_expired();
	}
	$context = boxedit_valid_context( isset( $_POST['context'] ) ? sanitize_key( wp_unslash( $_POST['context'] ) ) : 'site' );
	if ( ! boxedit_can_manage( $context ) ) {
		boxedit_ajax_denied();
	}
	if ( null === boxedit_clear_layout( $context ) ) {
		boxedit_ajax_refused();
	}
	wp_send_json_success( array( 'cleared' => true ) );
}
add_action( 'wp_ajax_boxedit_clear', 'boxedit_ajax_clear' );

function boxedit_ajax_version() {
	if ( ! check_ajax_referer( 'boxedit-save', 'nonce', false ) ) {
		boxedit_ajax_expired();
	}
	$context = boxedit_valid_context( isset( $_POST['context'] ) ? sanitize_key( wp_unslash( $_POST['context'] ) ) : 'site' );
	if ( ! boxedit_can_manage( $context ) ) {
		boxedit_ajax_denied();
	}
	$index = isset( $_POST['index'] ) ? absint( wp_unslash( $_POST['index'] ) ) : 0;
	$list  = boxedit_revisions( $context );
	if ( ! isset( $list[ $index ] ) || ! is_array( $list[ $index ] ) ) {
		wp_send_json_error( array( 'message' => __( 'That version is no longer kept.', 'boxedit' ) ), 404 );
	}
	wp_send_json_success( array( 'state' => boxedit_placed_state( $list[ $index ], $context ) ) );
}
add_action( 'wp_ajax_boxedit_version', 'boxedit_ajax_version' );

function boxedit_placed_state( $raw, $context ) {
	$layout = boxedit_sanitize_layout( $raw, $context );
	$tree   = boxedit_tree_from_registry( $context );
	return boxedit_state_from_place( boxedit_place( $tree, $layout ), $layout );
}

function boxedit_ajax_place() {
	if ( ! check_ajax_referer( 'boxedit-save', 'nonce', false ) ) {
		boxedit_ajax_expired();
	}
	$context = boxedit_valid_context( isset( $_POST['context'] ) ? sanitize_key( wp_unslash( $_POST['context'] ) ) : 'site' );
	if ( ! boxedit_can_manage( $context ) ) {
		boxedit_ajax_denied();
	}
	$layout = boxedit_decode_json( isset( $_POST['layout'] ) ? wp_strip_all_tags( wp_unslash( $_POST['layout'] ) ) : '' );
	if ( null === $layout || empty( $layout['boxes'] ) ) {
		wp_send_json_error( array( 'message' => __( 'That file is not a BoxEdit copy.', 'boxedit' ) ), 400 );
	}
	wp_send_json_success( array( 'state' => boxedit_placed_state( $layout, $context ) ) );
}
add_action( 'wp_ajax_boxedit_place', 'boxedit_ajax_place' );

function boxedit_ajax_prefs() {
	if ( ! check_ajax_referer( 'boxedit-prefs', 'nonce', false ) ) {
		wp_send_json_error( array(), 403 );
	}
	if ( ! current_user_can( boxedit_view_cap( 'site' ) ) ) {
		wp_send_json_error( array(), 403 );
	}
	$closed = boxedit_decode_json( isset( $_POST['closed'] ) ? wp_strip_all_tags( wp_unslash( $_POST['closed'] ) ) : '' );
	$prefs  = boxedit_prefs();
	if ( is_array( $closed ) ) {
		$prefs['closed'] = boxedit_box_ids( $closed );
	}
	if ( isset( $_POST['pages'] ) ) {
		$prefs['pages'] = '1' === sanitize_key( wp_unslash( $_POST['pages'] ) );
	}
	update_user_meta( get_current_user_id(), 'boxedit_prefs', $prefs );
	wp_send_json_success( $prefs );
}
add_action( 'wp_ajax_boxedit_prefs', 'boxedit_ajax_prefs' );
