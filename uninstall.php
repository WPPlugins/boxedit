<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

function boxedit_uninstall_site() {
	foreach ( array( 'layout', 'registry', 'native', 'marks', 'revisions', 'learned' ) as $name ) {
		delete_option( 'boxedit_' . $name );
	}
	foreach ( wp_roles()->role_objects as $role ) {
		$role->remove_cap( 'manage_boxedit' );
	}
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $boxedit_site ) {
		switch_to_blog( (int) $boxedit_site );
		boxedit_uninstall_site();
		restore_current_blog();
	}
	foreach ( array( 'layout', 'registry', 'native', 'marks', 'revisions', 'learned' ) as $boxedit_name ) {
		foreach ( array( 'network', 'user' ) as $boxedit_context ) {
			delete_site_option( 'boxedit_' . $boxedit_name . '_' . $boxedit_context );
		}
	}
} else {
	boxedit_uninstall_site();
}
delete_metadata( 'user', 0, 'boxedit_prefs', '', true );
