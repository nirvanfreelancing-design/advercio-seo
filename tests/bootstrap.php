<?php
/**
 * Test bootstrap. Unit tests need no WordPress; integration tests load a real
 * WordPress install pointed to by ADVERCIO_WP_DIR (see TESTING.md).
 *
 * @package Advercio\SEO
 */

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

$advercio_is_integration = (bool) array_intersect( array( 'integration', 'compat' ), $_SERVER['argv'] ?? array() );

if ( $advercio_is_integration ) {
	require __DIR__ . '/integration/bootstrap-wp.php';
	return;
}

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', sys_get_temp_dir() . '/' );
}
