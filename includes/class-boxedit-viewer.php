<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BoxEdit_Viewer extends WP_User {
	public function add_role( $role ) {}

	public function remove_role( $role ) {}

	public function set_role( $role ) {}

	public function update_user_level_from_caps() {}

	public function add_cap( $cap, $grant = true ) {}

	public function remove_cap( $cap ) {}

	public function remove_all_caps() {}
}
