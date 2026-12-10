<?php
namespace Advercio\SEO\Tests\Integration;

use Advercio\SEO\Admin\GoogleScreens;
use Advercio\SEO\Admin\SearchPanel;
use Advercio\SEO\SiteKit\SiteKit;
use Advercio\SEO\SiteKit\Status;

/**
 * Site Kit bridge against a fake Site Kit: real WordPress REST routes registered under
 * google-site-kit/v1 with the request/response shapes of Site Kit 1.194.0, called through
 * rest_do_request() exactly as with the real plugin. No Google request is ever made.
 */
class SiteKitTest extends IntegrationTestCase {

	/** @var array<string, mixed> Fake Site Kit state. */
	private $sk = array();

	/** @var array<int, array{string, array}> Calls to fake data routes. */
	private $calls = array();

	/** @var int */
	private $admin;

	protected function setUp(): void {
		parent::setUp();
		$this->calls = array();
		$this->sk    = array(
			'installed'     => true,
			'active'        => true,
			'routes'        => true,
			'setup'         => true,
			'gsc'           => array( 'active' => true, 'connected' => true ),
			'ga4'           => array( 'active' => true, 'connected' => true ),
			'cap'           => 'manage_options', // Who may read Site Kit data.
			'data_error'    => null,
			'gsc_rows'      => null,
			'reject_key_events' => false,
		);
		add_filter( 'advercio_seo_sitekit_environment', array( $this, 'env' ) );
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		$this->reset_rest();
		$this->admin = $this->user( 'administrator' );
		wp_set_current_user( $this->admin );
		SiteKit::flush();
	}

	protected function tearDown(): void {
		remove_filter( 'advercio_seo_sitekit_environment', array( $this, 'env' ) );
		remove_action( 'rest_api_init', array( $this, 'routes' ) );
		SiteKit::clear_cache();
		$this->reset_rest();
		wp_delete_user( $this->admin );
		parent::tearDown();
	}

	private function reset_rest() {
		$GLOBALS['wp_rest_server'] = null;
		rest_get_server();
	}

	public function env( $env ) {
		return array( 'installed' => $this->sk['installed'], 'active' => $this->sk['active'], 'version' => '1.194.0' );
	}

	public function routes() {
		if ( ! $this->sk['routes'] ) {
			return;
		}
		$ns    = 'google-site-kit/v1';
		$self  = $this;
		$can   = static function () use ( $self ) {
			return current_user_can( $self->sk['cap'] );
		};
		$admin = static function () {
			return current_user_can( 'manage_options' );
		};
		register_rest_route( $ns, '/core/site/data/connection', array( 'methods' => 'GET', 'permission_callback' => $admin, 'callback' => static function () use ( $self ) {
			return array( 'connected' => $self->sk['setup'], 'setupCompleted' => $self->sk['setup'], 'resettable' => true );
		} ) );
		register_rest_route( $ns, '/core/user/data/authentication', array( 'methods' => 'GET', 'permission_callback' => $can, 'callback' => static function () {
			return array( 'authenticated' => current_user_can( 'manage_options' ), 'needsReauthentication' => false );
		} ) );
		register_rest_route( $ns, '/core/modules/data/list', array( 'methods' => 'GET', 'permission_callback' => $can, 'callback' => static function () use ( $self ) {
			return array(
				array( 'slug' => 'search-console', 'active' => $self->sk['gsc']['active'], 'connected' => $self->sk['gsc']['connected'], 'shareable' => true ),
				array( 'slug' => 'analytics-4', 'active' => $self->sk['ga4']['active'], 'connected' => $self->sk['ga4']['connected'], 'shareable' => true ),
			);
		} ) );
		register_rest_route( $ns, '/modules/(?P<slug>[a-z0-9\-]+)/data/settings', array( 'methods' => 'GET', 'permission_callback' => $can, 'callback' => static function ( $r ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				return array(); // View-only keys exclude the property.
			}
			return 'search-console' === $r['slug'] ? array( 'propertyID' => 'sc-domain:example.org' ) : array( 'propertyID' => '123456', 'measurementID' => 'G-TEST' );
		} ) );
		register_rest_route( $ns, '/modules/search-console/data/searchanalytics', array( 'methods' => 'GET', 'permission_callback' => $can, 'callback' => static function ( $r ) use ( $self ) {
			$self->calls[] = array( 'searchanalytics', $r->get_query_params() );
			if ( $self->sk['data_error'] ) {
				return $self->sk['data_error'];
			}
			if ( null !== $self->sk['gsc_rows'] ) {
				return $self->sk['gsc_rows'];
			}
			$dims = (string) $r['dimensions'];
			if ( 'query' === $dims ) {
				return array(
					array( 'keys' => array( 'election result' ), 'clicks' => 30, 'impressions' => 300, 'ctr' => 0.1, 'position' => 2.5 ),
					array( 'keys' => array( 'चुनाव परिणाम' ), 'clicks' => 70, 'impressions' => 700, 'ctr' => 0.1, 'position' => 1.5 ),
				);
			}
			$scale = '' !== (string) $r['url'] ? 1 : 10;
			return array( array( 'keys' => array(), 'clicks' => 100 * $scale, 'impressions' => 1000 * $scale, 'ctr' => 0.1, 'position' => 4.2 ) );
		} ) );
		register_rest_route( $ns, '/modules/analytics-4/data/report', array( 'methods' => 'GET', 'permission_callback' => $can, 'callback' => static function ( $r ) use ( $self ) {
			$self->calls[] = array( 'report', $r->get_query_params() );
			if ( $self->sk['data_error'] ) {
				return $self->sk['data_error'];
			}
			$metrics = explode( ',', (string) $r['metrics'] );
			if ( $self->sk['reject_key_events'] && in_array( 'keyEvents', $metrics, true ) ) {
				return new \WP_Error( 'invalid_analytics_4_report_metrics', 'Unsupported metric requested: keyEvents' );
			}
			$values = array( 'sessions' => '500', 'engagedSessions' => '300', 'engagementRate' => '0.6', 'keyEvents' => '25', 'averageSessionDuration' => '95.5' );
			$row    = array( 'dimensionValues' => array(), 'metricValues' => array() );
			if ( 'landingPage' === $r['dimensions'] ) {
				$row['dimensionValues'][] = array( 'value' => '/news/a/' );
			}
			foreach ( $metrics as $m ) {
				$row['metricValues'][] = array( 'value' => $values[ $m ] );
			}
			return array(
				'metricHeaders' => array_map( static function ( $m ) { return array( 'name' => $m ); }, $metrics ),
				'rows'          => array( $row ),
				'rowCount'      => 1,
			);
		} ) );
	}

	public function test_missing_plugin() {
		$this->sk['installed'] = false;
		$this->sk['active']    = false;
		foreach ( array( 'gsc', 'ga4' ) as $service ) {
			$s = SiteKit::status( $service );
			$this->assertSame( Status::MISSING, $s['state'] );
			$this->assertFalse( SiteKit::ready( $service ) );
		}
		$this->assertInstanceOf( \WP_Error::class, SiteKit::gsc_totals( '2026-11-01', '2026-11-28' ) );
		$this->assertSame( array(), $this->calls, 'Nothing is requested when Site Kit is missing.' );
		ob_start();
		GoogleScreens::service_card( 'gsc' );
		$html = ob_get_clean();
		$this->assertStringContainsString( 'Install and activate', $html );
		$this->assertStringContainsString( 'plugin-install.php', $html );
	}

	public function test_installed_but_inactive() {
		$this->sk['active'] = false;
		$this->assertSame( Status::INACTIVE, SiteKit::status( 'gsc' )['state'] );
		ob_start();
		GoogleScreens::service_card( 'ga4' );
		$this->assertStringContainsString( 'action=activate', ob_get_clean() );
	}

	public function test_connected_reads_live_data_through_site_kit() {
		$gsc = SiteKit::status( 'gsc' );
		$this->assertSame( Status::CONNECTED, $gsc['state'] );
		$this->assertSame( 'sc-domain:example.org', $gsc['property'] );
		$this->assertSame( '123456', SiteKit::status( 'ga4' )['property'] );

		$t = SiteKit::gsc_totals( '2026-11-01', '2026-11-28' );
		$this->assertSame( 1000, $t['clicks'] );
		$this->assertSame( 10000, $t['impressions'] );
		$this->assertEqualsWithDelta( 0.1, $t['ctr'], 1e-9 );
		$this->assertEqualsWithDelta( 4.2, $t['position'], 1e-9 );
		$this->assertSame( array( 'startDate' => '2026-11-01', 'endDate' => '2026-11-28', 'limit' => '1' ), array_map( 'strval', $this->calls[0][1] ) );

		$q = SiteKit::gsc_rows( 'query', '2026-11-01', '2026-11-28', 10 );
		$this->assertSame( 'चुनाव परिणाम', $q[0]['keys'][0], 'Sorted by clicks.' );

		$g = SiteKit::ga4_totals( '2026-11-01', '2026-11-28' );
		$this->assertSame( 500, $g['sessions'] );
		$this->assertSame( 300, $g['engaged_sessions'] );
		$this->assertSame( 25.0, $g['key_events'] );
		$report = end( $this->calls );
		$this->assertSame( 'Organic Search', $report[1]['dimensionFilters']['sessionDefaultChannelGroup'] );

		// Cached per user: a repeat does not call Site Kit again; refresh does.
		$n = count( $this->calls );
		SiteKit::gsc_totals( '2026-11-01', '2026-11-28' );
		$this->assertCount( $n, $this->calls );
		SiteKit::clear_cache();
		SiteKit::gsc_totals( '2026-11-01', '2026-11-28' );
		$this->assertCount( $n + 1, $this->calls );

		ob_start();
		GoogleScreens::service_card( 'gsc' );
		GoogleScreens::service_card( 'ga4' );
		$html = ob_get_clean();
		$this->assertStringContainsString( 'Live · via Site Kit', $html );
		$this->assertStringContainsString( 'sc-domain:example.org', $html );
		$this->assertStringContainsString( 'Organic Search sessions', $html );
	}

	public function test_disconnected_services_are_reported_separately() {
		$this->sk['gsc'] = array( 'active' => true, 'connected' => false );
		$this->sk['ga4'] = array( 'active' => false, 'connected' => false );
		$this->assertSame( Status::NOT_CONNECTED, SiteKit::status( 'gsc' )['state'] );
		$this->assertSame( Status::MODULE_INACTIVE, SiteKit::status( 'ga4' )['state'] );
		$this->assertFalse( SiteKit::ready( 'gsc' ) );
		ob_start();
		GoogleScreens::live_performance( 28 );
		$html = ob_get_clean();
		$this->assertStringContainsString( 'no property is connected', $html );
		$this->assertStringContainsString( 'Not connected in Site Kit', $html );
		$this->assertSame( array(), $this->calls, 'No data is requested for disconnected services.' );

		$this->sk['setup'] = false;
		SiteKit::flush();
		$this->assertSame( Status::SETUP_INCOMPLETE, SiteKit::status( 'gsc' )['state'] );
	}

	public function test_permissions_are_enforced_by_site_kit_per_user() {
		SiteKit::gsc_totals( '2026-11-01', '2026-11-28' ); // Admin fills their cache.
		$editor = $this->user( 'editor' );
		wp_set_current_user( $editor );
		SiteKit::flush();
		$this->assertSame( Status::NO_ACCESS, SiteKit::status( 'gsc' )['state'] );
		$err = SiteKit::gsc_totals( '2026-11-01', '2026-11-28' );
		$this->assertInstanceOf( \WP_Error::class, $err, "The admin's cached data is not served to another user." );
		$this->assertSame( 'forbidden', SiteKit::kind( $err ) );

		// Shared with editors: data is available, property stays hidden.
		$this->sk['cap'] = 'edit_others_posts';
		SiteKit::flush();
		$s = SiteKit::status( 'gsc' );
		$this->assertSame( Status::CONNECTED, $s['state'] );
		$this->assertSame( '', $s['property'] );
		$this->assertFalse( $s['authenticated'] );
		$this->assertSame( 1000, SiteKit::gsc_totals( '2026-11-01', '2026-11-28' )['clicks'] );
		wp_delete_user( $editor );
	}

	public function test_unavailable_data_and_errors() {
		$this->sk['gsc_rows'] = array();
		$t                    = SiteKit::gsc_totals( '2026-11-01', '2026-11-28' );
		$this->assertSame( 0, $t['impressions'], 'No rows = zero, not invented values.' );

		$this->sk['data_error'] = new \WP_Error( 'missing_required_setting', 'No connected Google Analytics property ID.', array( 'status' => 500 ) );
		$err                    = SiteKit::ga4_totals( '2026-10-01', '2026-10-28' );
		$this->assertInstanceOf( \WP_Error::class, $err );
		$this->assertSame( 'not_connected', SiteKit::kind( $err ) );
		$this->assertStringContainsString( 'no property connected', GoogleScreens::error_text( $err ) );
		$n = count( $this->calls );
		SiteKit::ga4_totals( '2026-10-01', '2026-10-28' );
		$this->assertCount( $n + 1, $this->calls, 'Errors are not cached.' );

		$this->sk['data_error']        = null;
		$this->sk['reject_key_events'] = true;
		$g                             = SiteKit::ga4_totals( '2026-09-01', '2026-09-28' );
		$this->assertSame( 500, $g['sessions'] );
		$this->assertNull( $g['key_events'], 'Key events unavailable rather than zero.' );
	}

	public function test_site_kit_without_expected_routes() {
		$this->sk['routes'] = false;
		$this->reset_rest();
		SiteKit::flush();
		$this->assertSame( Status::UNSUPPORTED, SiteKit::status( 'gsc' )['state'] );
		$err = SiteKit::gsc_totals( '2026-11-01', '2026-11-28' );
		$this->assertSame( 'no_route', SiteKit::kind( $err ) );
	}

	public function test_search_panel_rest_route() {
		$post = $this->post( array( 'post_name' => 'site-kit-post' ) );
		$this->assertTrue( SearchPanel::available() );
		$req = new \WP_REST_Request( 'GET', '/advercio-seo/v1/search-panel/' . $post );
		$res = rest_do_request( $req );
		$this->assertSame( 200, $res->get_status() );
		$html = $res->get_data()['html'];
		$this->assertStringContainsString( 'via Site Kit', $html );
		$this->assertStringContainsString( 'चुनाव परिणाम', $html );
		$url_calls = array_filter( $this->calls, static function ( $c ) { return isset( $c[1]['url'] ) || isset( $c[1]['dimensionFilters']['landingPage'] ); } );
		$this->assertCount( 3, $url_calls, 'Per-URL totals, queries and GA4 landing page.' );

		wp_set_current_user( 0 );
		$this->assertSame( 401, rest_do_request( $req )->get_status() );
	}

	public function test_integrations_screen_has_no_oauth_credential_fields() {
		$pages = new \Advercio\SEO\Admin\Pages( \Advercio\SEO\Plugin::instance()->settings() );
		ob_start();
		$pages->integrations();
		$html = ob_get_clean();
		$this->assertStringNotContainsStringIgnoringCase( 'client secret', $html );
		$this->assertStringNotContainsStringIgnoringCase( 'client id', $html );
		$this->assertStringNotContainsString( 'Google Cloud Console', $html );
		$this->assertStringContainsString( 'Alternative data import', $html );
		$this->assertStringContainsString( 'Direct Google connection', $html );
	}
}
