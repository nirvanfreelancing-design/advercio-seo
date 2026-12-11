<?php
namespace Advercio\SEO\Tests\Integration;

use Advercio\SEO\Core\Updater;
use Advercio\SEO\Plugin;

/**
 * WordPress update check against a fake GitHub API (pre_http_request).
 */
class UpdaterTest extends IntegrationTestCase {

	/** @var int */
	private $calls = 0;

	/** @var string */
	private $tag = 'v9.9.9';

	protected function setUp(): void {
		parent::setUp();
		Updater::flush();
		$this->calls = 0;
		add_filter( 'pre_http_request', array( $this, 'github' ), 10, 3 );
	}

	protected function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'github' ), 10 );
		Updater::flush();
		parent::tearDown();
	}

	public function github( $pre, $args, $url ) {
		if ( Updater::API !== $url ) {
			return $pre;
		}
		++$this->calls;
		$body = array(
			'tag_name' => $this->tag,
			'html_url' => 'https://github.com/nirvanfreelancing-design/advercio-seo/releases/tag/' . $this->tag,
			'body'     => 'Release notes <b>here</b>',
			'assets'   => array(
				array(
					'name'                 => 'advercio-seo.zip',
					'browser_download_url' => 'https://github.com/nirvanfreelancing-design/advercio-seo/releases/download/' . $this->tag . '/advercio-seo.zip',
				),
			),
		);
		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( $body ),
			'response' => array( 'code' => 200, 'message' => 'OK' ),
			'cookies'  => array(),
		);
	}

	public function test_header_declares_github_update_uri_and_module_loads() {
		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$data = get_plugin_data( ADVERCIO_SEO_FILE, false, false );
		$this->assertSame( 'https://github.com/nirvanfreelancing-design/advercio-seo', $data['UpdateURI'] );
		$this->assertSame( 'github.com', wp_parse_url( $data['UpdateURI'], PHP_URL_HOST ) );
		$this->assertInstanceOf( Updater::class, Plugin::instance()->module( 'updater' ) );
		$this->assertNotFalse( has_filter( 'update_plugins_github.com' ) );
	}

	public function test_update_check_returns_latest_release_and_caches_it() {
		$file   = Updater::basename();
		$update = apply_filters( 'update_plugins_github.com', false, array( 'UpdateURI' => 'https://github.com/nirvanfreelancing-design/advercio-seo', 'Version' => ADVERCIO_SEO_VERSION ), $file, array() );
		$this->assertIsArray( $update );
		$this->assertSame( '9.9.9', $update['version'] );
		$this->assertSame( 'advercio-seo', $update['slug'] );
		$this->assertSame( 'https://github.com/nirvanfreelancing-design/advercio-seo/releases/download/v9.9.9/advercio-seo.zip', $update['package'] );
		$this->assertTrue( version_compare( $update['version'], ADVERCIO_SEO_VERSION, '>' ) );

		apply_filters( 'update_plugins_github.com', false, array(), $file, array() );
		$this->assertSame( 1, $this->calls, 'Release is cached' );

		$this->assertFalse( apply_filters( 'update_plugins_github.com', false, array(), 'other/other.php', array() ) );
	}

	public function test_failed_lookup_offers_nothing() {
		remove_filter( 'pre_http_request', array( $this, 'github' ), 10 );
		$fail = static function ( $pre, $args, $url ) {
			return Updater::API === $url ? new \WP_Error( 'http_request_failed', 'offline' ) : $pre;
		};
		add_filter( 'pre_http_request', $fail, 10, 3 );
		$this->assertFalse( apply_filters( 'update_plugins_github.com', false, array(), Updater::basename(), array() ) );
		remove_filter( 'pre_http_request', $fail, 10 );
	}

	public function test_view_details_shows_release_notes_escaped() {
		$info = apply_filters( 'plugins_api', false, 'plugin_information', (object) array( 'slug' => 'advercio-seo' ) );
		$this->assertIsObject( $info );
		$this->assertSame( '9.9.9', $info->version );
		$this->assertStringContainsString( '&lt;b&gt;here', $info->sections['changelog'] );
		$this->assertFalse( apply_filters( 'plugins_api', false, 'plugin_information', (object) array( 'slug' => 'akismet' ) ) );
	}
}
