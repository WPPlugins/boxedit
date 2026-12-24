<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function boxedit_cli_context( $assoc ) {
	$context = boxedit_valid_context( isset( $assoc['menu'] ) ? (string) $assoc['menu'] : 'site' );
	if ( 'site' !== $context && ! is_multisite() ) {
		WP_CLI::error( 'Only a multisite network has that menu.' );
	}
	return $context;
}

function boxedit_cli_refused() {
	WP_CLI::error( 'The database did not accept the menu.' );
}

function boxedit_cli_list( $args, $assoc ) {
	$context = boxedit_cli_context( $assoc );
	$rows    = array();
	foreach ( boxedit_registry( $context ) as $key => $entry ) {
		$rows[] = array(
			'key'   => boxedit_no_controls( $key ),
			'type'  => isset( $entry['type'] ) ? $entry['type'] : '',
			'label' => boxedit_no_controls( isset( $entry['label'] ) ? $entry['label'] : '' ),
			'url'   => boxedit_no_controls( isset( $entry['url'] ) ? $entry['url'] : '' ),
			'last'  => ! empty( $entry['last'] ) ? gmdate( 'Y-m-d H:i', (int) $entry['last'] ) : '',
		);
	}
	WP_CLI\Utils\format_items( isset( $assoc['format'] ) ? $assoc['format'] : 'table', $rows, array( 'key', 'type', 'label', 'url', 'last' ) );
}

function boxedit_cli_json( $data ) {
	$json = (string) wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	$safe = preg_replace_callback(
		'/[\x{7f}-\x{9f}]/u',
		function ( $m ) {
			return sprintf( '\\u%04x', 1 === strlen( $m[0] ) ? ord( $m[0] ) : ord( $m[0][1] ) );
		},
		$json
	);
	return null === $safe ? '' : $safe;
}

function boxedit_cli_export( $args, $assoc ) {
	WP_CLI::line( boxedit_cli_json( boxedit_get_layout( boxedit_cli_context( $assoc ) ) ) );
}

function boxedit_cli_import( $args, $assoc ) {
	$file = isset( $args[0] ) ? $args[0] : '';
	if ( '' === $file || ! is_readable( $file ) ) {
		WP_CLI::error( 'Give the path of a BoxEdit copy.' );
	}
	$data = wp_json_file_decode( $file, array( 'associative' => true ) );
	$data = is_array( $data ) && isset( $data['layout'] ) && is_array( $data['layout'] ) ? $data['layout'] : $data;
	if ( ! is_array( $data ) || empty( $data['boxes'] ) ) {
		WP_CLI::error( 'That file is not a BoxEdit copy.' );
	}
	$clean = boxedit_save_layout( $data, boxedit_cli_context( $assoc ) );
	if ( null === $clean ) {
		boxedit_cli_refused();
	}
	WP_CLI::success( 'Saved ' . count( $clean['boxes'] ) . ' boxes.' );
}

function boxedit_cli_reset( $args, $assoc ) {
	if ( null === boxedit_clear_layout( boxedit_cli_context( $assoc ) ) ) {
		boxedit_cli_refused();
	}
	WP_CLI::success( 'The side menu is back to the WordPress menu. The previous arrangement is kept as an earlier version.' );
}

function boxedit_cli_sort( $args, $assoc ) {
	$context = boxedit_cli_context( $assoc );
	$tree    = boxedit_tree_from_registry( $context );
	if ( ! $tree['order'] ) {
		WP_CLI::error( 'BoxEdit has not seen the menu yet. Open any admin page as an administrator first.' );
	}
	$why    = array();
	$sorted = boxedit_suggest_sorted( $tree, $context, $why );
	foreach ( $sorted['boxes'] as $box ) {
		$names = array();
		foreach ( $box['items'] as $item ) {
			$names[] = isset( $tree['nodes'][ $item['key'] ]['label'] ) ? $tree['nodes'][ $item['key'] ]['label'] : $item['key'];
		}
		WP_CLI::line( boxedit_no_controls( html_entity_decode( (string) $box['label'], ENT_QUOTES, 'UTF-8' ) . ': ' . implode( ', ', $names ) ) );
	}
	if ( ! empty( $assoc['save'] ) ) {
		$current         = boxedit_get_layout( $context );
		$sorted['items'] = $current['items'];
		$sorted['tint']  = $current['tint'];
		$sorted['bar']   = $current['bar'];
		$sorted['land']  = $current['land'];
		if ( null === boxedit_save_layout( $sorted, $context ) ) {
			boxedit_cli_refused();
		}
		WP_CLI::success( 'Saved.' );
	}
}

$boxedit_menu_arg = array(
	'type'     => 'assoc',
	'name'     => 'menu',
	'optional' => true,
	'default'  => 'site',
	'options'  => array( 'site', 'network', 'user' ),
);

WP_CLI::add_command(
	'boxedit list',
	'boxedit_cli_list',
	array(
		'shortdesc' => 'Lists every menu entry BoxEdit has seen.',
		'synopsis'  => array(
			$boxedit_menu_arg,
			array(
				'type'     => 'assoc',
				'name'     => 'format',
				'optional' => true,
				'default'  => 'table',
			),
		),
	)
);
WP_CLI::add_command(
	'boxedit export',
	'boxedit_cli_export',
	array(
		'shortdesc' => 'Prints the saved arrangement as JSON. Redirect it to a file to keep a copy.',
		'synopsis'  => array( $boxedit_menu_arg ),
	)
);
WP_CLI::add_command(
	'boxedit import',
	'boxedit_cli_import',
	array(
		'shortdesc' => 'Saves an arrangement from a JSON file.',
		'synopsis'  => array(
			array(
				'type' => 'positional',
				'name' => 'file',
			),
			$boxedit_menu_arg,
		),
	)
);
WP_CLI::add_command(
	'boxedit reset',
	'boxedit_cli_reset',
	array(
		'shortdesc' => 'Shows the WordPress menu again and keeps the arrangement as an earlier version.',
		'synopsis'  => array( $boxedit_menu_arg ),
	)
);
WP_CLI::add_command(
	'boxedit sort',
	'boxedit_cli_sort',
	array(
		'shortdesc' => 'Shows how Sort for me would group the menu, and saves it with --save.',
		'synopsis'  => array(
			$boxedit_menu_arg,
			array(
				'type'     => 'flag',
				'name'     => 'save',
				'optional' => true,
			),
		),
	)
);
