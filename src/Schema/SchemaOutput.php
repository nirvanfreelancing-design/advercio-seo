<?php
/**
 * Prints the JSON-LD graph.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Schema;

use Advercio\SEO\Core\AbstractModule;
use Advercio\SEO\Core\Conflicts;
use Advercio\SEO\Frontend\Context;

defined( 'ABSPATH' ) || exit;

/**
 * Outputs exactly one <script type="application/ld+json"> block per page.
 */
class SchemaOutput extends AbstractModule {

	/**
	 * Module id.
	 *
	 * @return string
	 */
	public function id() {
		return 'schema';
	}

	/**
	 * Active when schema is enabled and no other SEO plugin prints schema.
	 *
	 * @return bool
	 */
	public function is_active() {
		return ! is_admin() && $this->settings->get( 'schema_enabled' ) && Conflicts::should_output( $this->settings );
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'wp_head', array( $this, 'output' ), 90 );
	}

	/**
	 * Build graph for current request.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function graph() {
		return ( new GraphBuilder( $this->settings, Context::current( $this->settings ) ) )->build();
	}

	/**
	 * Print.
	 *
	 * @return void
	 */
	public function output() {
		if ( is_feed() || is_404() ) {
			return;
		}
		$graph = $this->graph();
		if ( empty( $graph ) ) {
			return;
		}
		$json = wp_json_encode(
			array(
				'@context' => 'https://schema.org',
				'@graph'   => $graph,
			),
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
		);
		if ( false === $json ) {
			return;
		}
		echo '<script type="application/ld+json" class="advercio-seo-schema">' . $json . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with JSON_HEX_TAG cannot break out of the script element.
	}
}
