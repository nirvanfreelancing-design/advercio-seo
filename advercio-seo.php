<?php
/**
 * Plugin Name:       Advercio SEO
 * Plugin URI:        https://github.com/nirvanfreelancing-design/advercio-seo
 * Description:       SEO intelligence, newsroom optimization and technical monitoring for WordPress publishers. Metadata, schema, sitemaps, redirects and evidence-based content analysis with Hindi support.
 * Version:           0.1.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Advercio
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       advercio-seo
 * Domain Path:       /languages
 *
 * @package Advercio\SEO
 */

defined( 'ABSPATH' ) || exit;

define( 'ADVERCIO_SEO_VERSION', '0.1.0' );
define( 'ADVERCIO_SEO_DB_VERSION', '1' );
define( 'ADVERCIO_SEO_FILE', __FILE__ );
define( 'ADVERCIO_SEO_DIR', plugin_dir_path( __FILE__ ) );
define( 'ADVERCIO_SEO_URL', plugin_dir_url( __FILE__ ) );
define( 'ADVERCIO_SEO_MIN_PHP', '7.4' );

if ( version_compare( PHP_VERSION, ADVERCIO_SEO_MIN_PHP, '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Advercio SEO requires PHP 7.4 or newer.', 'advercio-seo' ) . '</p></div>';
		}
	);
	return;
}

require_once ADVERCIO_SEO_DIR . 'src/autoload.php';

register_activation_hook( __FILE__, array( \Advercio\SEO\Core\Installer::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \Advercio\SEO\Core\Installer::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( \Advercio\SEO\Plugin::class, 'boot' ), 5 );

if ( ! function_exists( 'advercio_seo' ) ) {
	/**
	 * Access the plugin instance.
	 *
	 * @return \Advercio\SEO\Plugin
	 */
	function advercio_seo() {
		return \Advercio\SEO\Plugin::instance();
	}
}

if ( ! function_exists( 'advercio_seo_breadcrumbs' ) ) {
	/**
	 * Template tag: print breadcrumbs.
	 *
	 * @param bool $display Echo (true) or only return.
	 * @return string
	 */
	function advercio_seo_breadcrumbs( $display = true ) {
		$html = \Advercio\SEO\Frontend\Breadcrumbs::render();
		if ( $display ) {
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render().
		}
		return $html;
	}
}
