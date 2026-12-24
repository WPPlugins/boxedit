<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BoxEdit_State {
	public static $tree       = null;
	public static $saved      = null;
	public static $active     = false;
	public static $done       = false;
	public static $built      = null;
	public static $board      = '';
	public static $arrange    = '';
	public static $as         = '';
	public static $as_key     = '';
	public static $as_preview = false;
	public static $as_layout  = null;
	public static $as_roles   = null;
}
