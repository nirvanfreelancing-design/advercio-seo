<?php
/**
 * Renders one frontend URL of the test site in a fresh PHP process, the way a real request
 * is served (wp-blog-header.php, template loader, the theme's templates), and prints JSON:
 * {"html": "...", "errors": ["PHP notices raised from Advercio SEO files"]}.
 *
 * Usage: php tests/compat/render.php <wp-dir> <path-and-query>
 *
 * @package Advercio\SEO
 */

$advercio_wp_dir = $argv[1];
$advercio_path   = $argv[2];
$advercio_src    = realpath( __DIR__ . '/../../src' );
$advercio_errors = array();

$_SERVER['HTTP_HOST']       = 'example.org';
$_SERVER['SERVER_NAME']     = 'example.org';
$_SERVER['SERVER_PORT']     = '80';
$_SERVER['REQUEST_METHOD']  = 'GET';
$_SERVER['REQUEST_URI']     = $advercio_path;
$_SERVER['SCRIPT_NAME']     = '/index.php';
$_SERVER['PHP_SELF']        = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $advercio_wp_dir . '/index.php';
$advercio_query             = (string) parse_url( $advercio_path, PHP_URL_QUERY );
$_SERVER['QUERY_STRING']    = $advercio_query;
parse_str( $advercio_query, $_GET );

set_error_handler(
	static function ( $errno, $errstr, $file, $line ) use ( &$advercio_errors, $advercio_src ) {
		if ( $advercio_src && 0 === strpos( (string) realpath( $file ), $advercio_src ) ) {
			$advercio_errors[] = $errstr . ' in ' . $file . ':' . $line;
		}
		return false;
	}
);
ob_start();
register_shutdown_function(
	static function () use ( &$advercio_errors ) {
		$html = '';
		while ( ob_get_level() > 0 ) {
			$html = ob_get_clean() . $html;
		}
		echo json_encode(
			array(
				'html'   => $html,
				'errors' => $advercio_errors,
			)
		);
	}
);
define( 'WP_USE_THEMES', true );
require $advercio_wp_dir . '/wp-blog-header.php';
