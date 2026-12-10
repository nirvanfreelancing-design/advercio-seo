<?php
define( 'ADVERCIO_SEO_VERSION', '0.0.0' );
define( 'ADVERCIO_SEO_DB_VERSION', '4' );
define( 'ADVERCIO_SEO_FILE', __DIR__ . '/../advercio-seo.php' );
define( 'ADVERCIO_SEO_DIR', __DIR__ . '/../' );
define( 'ADVERCIO_SEO_URL', 'https://example.org/wp-content/plugins/advercio-seo/' );

if ( ! class_exists( 'WP_CLI' ) ) {
	/**
	 * Minimal WP-CLI stub for static analysis only.
	 */
	class WP_CLI {
		public static function add_command( $name, $callable ) {}
		public static function log( $message ) {}
		public static function success( $message ) {}
		public static function error( $message ) {}
		public static function confirm( $question, $assoc_args = array() ) {}
	}
}
