<?php
namespace Advercio\SEO\Tests\Integration;

use Advercio\SEO\Frontend\Context;
use Advercio\SEO\Plugin;
use PHPUnit\Framework\TestCase;

/**
 * Minimal WordPress integration harness (real WP + SQLite, no core test suite).
 */
abstract class IntegrationTestCase extends TestCase {

	/** @var int[] */
	protected $created_posts = array();

	protected function setUp(): void {
		parent::setUp();
		wp_set_current_user( 0 );
		$this->settings( array() );
	}

	protected function tearDown(): void {
		foreach ( $this->created_posts as $id ) {
			wp_delete_post( $id, true );
		}
		$this->created_posts = array();
		remove_all_filters( 'advercio_seo_direct_oauth_enabled' );
		remove_all_filters( 'advercio_seo_direct_oauth_client' );
		delete_option( \Advercio\SEO\Core\Settings::OPTION );
		Plugin::instance()->settings()->flush();
		wp_set_current_user( 0 );
		parent::tearDown();
	}

	/**
	 * Switch the (normally disabled) direct Google OAuth connection on with a test client.
	 */
	protected function enable_direct_oauth() {
		add_filter( 'advercio_seo_direct_oauth_enabled', '__return_true' );
		add_filter(
			'advercio_seo_direct_oauth_client',
			static function () {
				return array( 'id' => '123-abc.apps.googleusercontent.com', 'secret' => 'client-secret-value' );
			}
		);
	}

	/**
	 * Replace settings (merged with defaults).
	 */
	protected function settings( array $values ) {
		update_option( \Advercio\SEO\Core\Settings::OPTION, array_merge( \Advercio\SEO\Core\Settings::defaults(), $values ) );
		Plugin::instance()->settings()->flush();
	}

	protected function post( array $args = array(), array $meta = array() ) {
		$id = wp_insert_post(
			array_merge(
				array(
					'post_title'   => 'Test post',
					'post_content' => '<p>Hello world content.</p>',
					'post_status'  => 'publish',
					'post_type'    => 'post',
					'post_author'  => 1,
				),
				$args
			)
		);
		foreach ( $meta as $k => $v ) {
			update_post_meta( $id, '_advercio_seo_' . $k, $v );
		}
		$this->created_posts[] = $id;
		return $id;
	}

	protected function user( $role ) {
		$login = $role . '_' . wp_generate_password( 6, false );
		$id    = wp_insert_user( array( 'user_login' => $login, 'user_pass' => 'x', 'role' => $role, 'user_email' => $login . '@example.org' ) );
		return $id;
	}

	/**
	 * Simulate a frontend request and return the wp_head output.
	 */
	protected function go_to( $url ) {
		$parts = wp_parse_url( $url );
		$_SERVER['REQUEST_URI'] = ( isset( $parts['path'] ) ? $parts['path'] : '/' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
		unset( $_GET );
		$_GET = array();
		if ( isset( $parts['query'] ) ) {
			parse_str( $parts['query'], $_GET );
		}
		foreach ( array( 'query_string', 'id', 'postdata', 'authordata', 'day', 'currentmonth', 'page', 'pages', 'multipage', 'more', 'numpages', 'pagenow', 'current_screen' ) as $v ) {
			unset( $GLOBALS[ $v ] );
		}
		$GLOBALS['wp_the_query'] = new \WP_Query();
		$GLOBALS['wp_query']     = $GLOBALS['wp_the_query'];
		$GLOBALS['wp']           = new \WP();
		$GLOBALS['wp']->main();
		Context::flush();
	}

	protected function head() {
		ob_start();
		do_action( 'wp_head' );
		return (string) ob_get_clean();
	}

	protected function graph( $head ) {
		$this->assertSame( 1, preg_match_all( '#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', $head, $m ), 'Exactly one JSON-LD block.' );
		$data = json_decode( $m[1][0], true );
		$this->assertIsArray( $data );
		return $data['@graph'];
	}
}
