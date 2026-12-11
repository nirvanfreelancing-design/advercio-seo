<?php
/**
 * Plugin Name:       Advercio SEO
 * Plugin URI:        https://github.com/nirvanfreelancing-design/advercio-seo
 * Description:       SEO intelligence, newsroom optimization and technical monitoring for WordPress publishers. Metadata, schema, sitemaps, redirects and evidence-based content analysis with Hindi support.
 * Version:           0.5.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Advercio
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       advercio-seo
 * Domain Path:       /languages
 * Update URI:        https://github.com/nirvanfreelancing-design/advercio-seo
 *
 * @package Advercio\SEO
 */

defined( 'ABSPATH' ) || exit;

define( 'ADVERCIO_SEO_VERSION', '0.5.0' );
define( 'ADVERCIO_SEO_DB_VERSION', '7' );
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

if ( ! function_exists( 'advercio_seo_output_active' ) ) {
	/**
	 * Whether Advercio SEO prints head tags, schema and sitemaps on this site (false while
	 * another SEO plugin is active, unless output is forced). Themes and builders use this
	 * to decide whether to leave SEO tags to Advercio SEO.
	 *
	 * @return bool
	 */
	function advercio_seo_output_active() {
		return \Advercio\SEO\Core\Conflicts::should_output( advercio_seo()->settings() );
	}
}

if ( ! function_exists( 'advercio_seo_get_post_seo' ) ) {
	/**
	 * Resolved SEO values for a post, as its own page prints them: custom values first,
	 * then the configured templates and fallbacks. For builders and previews.
	 *
	 * @param int|\WP_Post|null $post Post (default: the current post).
	 * @return array{title:string,description:string,canonical:string,robots:array{index:bool,follow:bool},image:array{url:string,width:int,height:int,alt:string}|null}|array{} Empty when the post does not exist.
	 */
	function advercio_seo_get_post_seo( $post = null ) {
		$post = get_post( $post );
		if ( ! $post instanceof \WP_Post ) {
			return array();
		}
		return \Advercio\SEO\Frontend\Context::post_values( advercio_seo()->settings(), $post );
	}
}
