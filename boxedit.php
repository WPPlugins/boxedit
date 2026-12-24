<?php
/**
 * Plugin Name:       BoxEdit
 * Plugin URI:        https://walletup.app/boxedit/
 * Description:       See every admin menu as colorful boxes. Drag, rename, recolor, hide and regroup any of them, including the ones plugins add later.
 * Version:           1.3.3
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            WalletUp
 * Author URI:        https://walletup.app/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       boxedit
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'BOXEDIT_VERSION' ) ) {
	return;
}

define( 'BOXEDIT_VERSION', '1.3.3' );
define( 'BOXEDIT_FILE', __FILE__ );
define( 'BOXEDIT_DIR', plugin_dir_path( __FILE__ ) );
define( 'BOXEDIT_URL', plugin_dir_url( __FILE__ ) );

require_once BOXEDIT_DIR . 'includes/class-boxedit-state.php';
require_once BOXEDIT_DIR . 'includes/class-boxedit-viewer.php';
require_once BOXEDIT_DIR . 'includes/store.php';
require_once BOXEDIT_DIR . 'includes/registry.php';
require_once BOXEDIT_DIR . 'includes/dashicons.php';
require_once BOXEDIT_DIR . 'includes/learn.php';
require_once BOXEDIT_DIR . 'includes/layout.php';
require_once BOXEDIT_DIR . 'includes/render.php';
require_once BOXEDIT_DIR . 'includes/admin.php';
require_once BOXEDIT_DIR . 'includes/ajax.php';

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once BOXEDIT_DIR . 'includes/cli.php';
}

register_activation_hook( __FILE__, 'boxedit_activate' );
