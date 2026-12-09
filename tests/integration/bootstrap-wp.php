<?php
/**
 * Loads a real WordPress install prepared by bin/setup-wp-tests.sh.
 *
 * @package Advercio\SEO
 */

$advercio_wp_dir = getenv( 'ADVERCIO_WP_DIR' );
if ( ! $advercio_wp_dir || ! file_exists( $advercio_wp_dir . '/wp-load.php' ) ) {
	fwrite( STDERR, "Set ADVERCIO_WP_DIR to a WordPress install created by bin/setup-wp-tests.sh\n" );
	exit( 1 );
}
$_SERVER['HTTP_HOST']   = 'example.org';
$_SERVER['SERVER_NAME'] = 'example.org';
$_SERVER['REQUEST_URI'] = '/';
define( 'WP_USE_THEMES', false );
require $advercio_wp_dir . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';

if ( ! function_exists( 'advercio_seo' ) ) {
	fwrite( STDERR, "Advercio SEO is not active in the test install.\n" );
	exit( 1 );
}
require_once __DIR__ . '/IntegrationTestCase.php';
