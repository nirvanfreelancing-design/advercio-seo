<?php
/**
 * PSR-4 autoloader (no runtime Composer dependency).
 *
 * @package Advercio\SEO
 */

spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'Advercio\\SEO\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}
		$relative = substr( $class_name, strlen( $prefix ) );
		$file     = __DIR__ . '/' . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);
