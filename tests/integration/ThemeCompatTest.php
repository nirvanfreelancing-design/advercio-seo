<?php
namespace Advercio\SEO\Tests\Integration;

use Advercio\SEO\Frontend\ThemeCompat;

/**
 * Theme support detection, the live theme check, the integration registry and the public
 * API for Advercio products (advercio_seo_get_post_seo, post-seo REST route).
 */
class ThemeCompatTest extends IntegrationTestCase {

	/** @var array<string, string> URL => HTML */
	private $pages = array();

	protected function tearDown(): void {
		remove_theme_support( ThemeCompat::FEATURE );
		remove_all_filters( 'advercio_seo_integrations' );
		remove_all_filters( 'pre_http_request' );
		delete_option( ThemeCompat::OPTION );
		parent::tearDown();
	}

	public function test_declared_theme_support_is_normalised() {
		$this->assertFalse( ThemeCompat::declared_support()['declared'] );
		add_theme_support( ThemeCompat::FEATURE );
		$this->assertSame(
			array(
				'declared'    => true,
				'breadcrumbs' => false,
				'schema'      => false,
			),
			ThemeCompat::declared_support()
		);
		remove_theme_support( ThemeCompat::FEATURE );
		add_theme_support( ThemeCompat::FEATURE, array( 'breadcrumbs' => true, 'schema' => true ) );
		$support = ThemeCompat::declared_support();
		$this->assertTrue( $support['breadcrumbs'] );
		$this->assertTrue( $support['schema'] );
		$status = ThemeCompat::status();
		$this->assertNotSame( '', $status['name'] );
		$this->assertTrue( $status['support']['declared'] );
	}

	public function test_integrations_are_sanitised() {
		add_filter(
			'advercio_seo_integrations',
			static function ( $items ) {
				$items['story-studio'] = array(
					'label'       => 'Story Studio <b>Pro</b>',
					'version'     => '2.1',
					'description' => 'Web story schema',
					'url'         => admin_url( 'admin.php?page=story-studio' ),
				);
				$items['evil']         = array(
					'label' => 'Evil',
					'url'   => 'https://evil.example/',
				);
				$items['broken']       = 'not an array';
				$items['nolabel']      = array( 'version' => '1' );
				return $items;
			}
		);
		$items = ThemeCompat::integrations();
		$this->assertSame( array( 'evil', 'story-studio' ), array_keys( $items ) );
		$this->assertSame( 'Story Studio Pro', $items['story-studio']['label'] );
		$this->assertSame( admin_url( 'admin.php?page=story-studio' ), $items['story-studio']['url'] );
		$this->assertSame( '', $items['evil']['url'], 'Links outside this admin are dropped.' );
	}

	public function fake( $pre, $args, $url ) {
		$body = isset( $this->pages[ $url ] ) ? $this->pages[ $url ] : '';
		return array( 'headers' => array(), 'body' => $body, 'response' => array( 'code' => '' === $body ? 404 : 200, 'message' => '' ), 'cookies' => array() );
	}

	public function test_live_check_finds_duplicates_and_is_tied_to_the_theme() {
		$post = $this->post( array( 'post_title' => 'Theme check post' ) );
		$home = home_url( '/' );
		$this->pages[ $home ]                    = '<html><head><title>A</title><!-- Advercio SEO 0.5.0 --><link rel="canonical" href="' . $home . '"></head><body></body></html>';
		$this->pages[ get_permalink( $post ) ] = '<html><head><title>A</title><title>B</title><link rel="canonical" href="x"><link rel="canonical" href="y"><!-- Advercio SEO 0.5.0 --></head><body></body></html>';
		add_filter( 'pre_http_request', array( $this, 'fake' ), 10, 3 );

		$this->assertNull( ThemeCompat::last_check() );
		$urls = ThemeCompat::sample_urls();
		$this->assertSame( $home, $urls[0] );
		$this->assertContains( get_permalink( $post ), $urls );
		$this->assertLessThanOrEqual( ThemeCompat::MAX_URLS, count( $urls ) );

		$result = ThemeCompat::run_check();
		$by     = array();
		foreach ( $result['pages'] as $page ) {
			$by[ $page['url'] ] = $page;
		}
		$this->assertSame( array(), $by[ $home ]['duplicates'] );
		$this->assertTrue( $by[ $home ]['ours'] );
		$this->assertSame(
			array(
				'<title>'   => 2,
				'canonical' => 2,
			),
			$by[ get_permalink( $post ) ]['duplicates']
		);
		$this->assertNotNull( ThemeCompat::last_check() );

		// A check made for another theme (or version) is not shown.
		$stored          = get_option( ThemeCompat::OPTION );
		$stored['theme'] = 'other-theme@1.0';
		update_option( ThemeCompat::OPTION, $stored );
		$this->assertNull( ThemeCompat::last_check() );
	}

	public function test_post_seo_api_resolves_values_outside_the_query() {
		$this->settings( array( 'auto_description' => true ) );
		$id = $this->post(
			array(
				'post_title'   => 'API post',
				'post_content' => '<p>Automatic description from the body.</p>',
			),
			array( 'title' => '%title% – Custom' )
		);
		$this->go_to( home_url( '/?s=nothing' ) ); // Unrelated main query.
		$seo = advercio_seo_get_post_seo( $id );
		$this->assertSame( 'API post – Custom', $seo['title'] );
		$this->assertSame( 'Automatic description from the body.', $seo['description'] );
		$this->assertSame( get_permalink( $id ), $seo['canonical'] );
		$this->assertTrue( $seo['robots']['index'] );

		update_post_meta( $id, '_advercio_seo_robots_index', 'noindex' );
		$seo = advercio_seo_get_post_seo( $id );
		$this->assertFalse( $seo['robots']['index'] );
		$this->assertSame( '', $seo['canonical'], 'No canonical for noindex posts, as on the page.' );
		$this->assertSame( array(), advercio_seo_get_post_seo( 999999 ) );
		$this->assertTrue( advercio_seo_output_active() );
	}

	public function test_post_seo_rest_route_checks_permissions() {
		$id = $this->post( array( 'post_title' => 'REST SEO' ), array( 'description' => 'REST description' ) );
		do_action( 'rest_api_init' );

		$request = new \WP_REST_Request( 'GET', '/advercio-seo/v1/post-seo/' . $id );
		$this->assertSame( 401, rest_do_request( $request )->get_status() );

		wp_set_current_user( $this->user( 'subscriber' ) );
		$this->assertSame( 403, rest_do_request( $request )->get_status() );

		wp_set_current_user( $this->user( 'editor' ) );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( 'REST description', $data['description'] );
		$this->assertSame( $id, $data['post_id'] );
		$this->assertTrue( $data['output_active'] );
	}
}
