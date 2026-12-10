<?php
namespace Advercio\SEO\Tests\Unit;

use Advercio\SEO\SiteKit\Parse;
use Advercio\SEO\SiteKit\Status;
use PHPUnit\Framework\TestCase;

/**
 * Site Kit state evaluation and response parsing (no WordPress).
 */
class SiteKitTest extends TestCase {

	private function modules( $gsc_connected = true, $ga4_active = true, $ga4_connected = true ) {
		return array(
			array( 'slug' => 'site-verification', 'active' => true, 'connected' => true ),
			array( 'slug' => 'search-console', 'active' => true, 'connected' => $gsc_connected, 'shareable' => true ),
			array( 'slug' => 'analytics-4', 'active' => $ga4_active, 'connected' => $ga4_connected, 'shareable' => true ),
		);
	}

	private function facts( array $over = array() ) {
		return array_merge(
			array(
				'installed'  => true,
				'active'     => true,
				'version'    => '1.194.0',
				'modules'    => $this->modules(),
				'connection' => array( 'connected' => true, 'setupCompleted' => true ),
				'auth'       => array( 'authenticated' => true, 'needsReauthentication' => false ),
				'settings'   => array( 'propertyID' => 'sc-domain:example.org' ),
			),
			$over
		);
	}

	public function test_missing_plugin() {
		$s = Status::evaluate( 'gsc', array( 'installed' => false, 'active' => false ) );
		$this->assertSame( Status::MISSING, $s['state'] );
		$this->assertFalse( $s['can_fetch'] );
	}

	public function test_installed_but_inactive() {
		$s = Status::evaluate( 'ga4', array( 'installed' => true, 'active' => false ) );
		$this->assertSame( Status::INACTIVE, $s['state'] );
		$this->assertFalse( $s['can_fetch'] );
	}

	public function test_installed_and_active_is_never_assumed_connected() {
		// Active plugin, but Site Kit reports the module without a connected property.
		$s = Status::evaluate( 'gsc', $this->facts( array( 'modules' => $this->modules( false ) ) ) );
		$this->assertSame( Status::NOT_CONNECTED, $s['state'] );
		$this->assertFalse( $s['can_fetch'] );
		// Active plugin but no module information at all.
		$s = Status::evaluate( 'gsc', array( 'installed' => true, 'active' => true ) );
		$this->assertNotSame( Status::CONNECTED, $s['state'] );
		$this->assertFalse( $s['can_fetch'] );
	}

	public function test_setup_incomplete() {
		$s = Status::evaluate( 'gsc', $this->facts( array( 'connection' => array( 'connected' => true, 'setupCompleted' => false ) ) ) );
		$this->assertSame( Status::SETUP_INCOMPLETE, $s['state'] );
		$s = Status::evaluate( 'gsc', $this->facts( array( 'connection' => array( 'connected' => false, 'setupCompleted' => false ) ) ) );
		$this->assertSame( Status::SETUP_INCOMPLETE, $s['state'] );
	}

	public function test_no_access_and_unsupported_versions() {
		$this->assertSame( Status::NO_ACCESS, Status::evaluate( 'gsc', $this->facts( array( 'modules' => 'forbidden', 'connection' => null ) ) )['state'] );
		$this->assertSame( Status::UNSUPPORTED, Status::evaluate( 'gsc', $this->facts( array( 'modules' => 'no_route' ) ) )['state'] );
		$this->assertSame( Status::ERROR, Status::evaluate( 'gsc', $this->facts( array( 'modules' => 'error' ) ) )['state'] );
		$this->assertSame( Status::UNSUPPORTED, Status::evaluate( 'ga4', $this->facts( array( 'modules' => array( array( 'slug' => 'search-console', 'active' => true, 'connected' => true ) ) ) ) )['state'] );
	}

	public function test_separate_states_per_service() {
		$facts = $this->facts( array( 'modules' => $this->modules( true, false, false ) ) );
		$this->assertSame( Status::CONNECTED, Status::evaluate( 'gsc', $facts )['state'] );
		$this->assertSame( Status::MODULE_INACTIVE, Status::evaluate( 'ga4', $facts )['state'] );
		$facts = $this->facts( array( 'modules' => $this->modules( false, true, true ) ) );
		$this->assertSame( Status::NOT_CONNECTED, Status::evaluate( 'gsc', $facts )['state'] );
		$this->assertSame( Status::CONNECTED, Status::evaluate( 'ga4', $facts )['state'] );
	}

	public function test_connected_with_property_and_reauth() {
		$s = Status::evaluate( 'gsc', $this->facts() );
		$this->assertSame( Status::CONNECTED, $s['state'] );
		$this->assertTrue( $s['can_fetch'] );
		$this->assertSame( 'sc-domain:example.org', $s['property'] );
		$this->assertTrue( $s['authenticated'] );

		$s = Status::evaluate( 'gsc', $this->facts( array( 'auth' => array( 'authenticated' => true, 'needsReauthentication' => true ) ) ) );
		$this->assertSame( Status::NEEDS_REAUTH, $s['state'] );
		$this->assertFalse( $s['can_fetch'] );
	}

	public function test_shared_viewer_without_own_google_sign_in() {
		// View-only users: no connection route, not authenticated, no property in settings.
		$s = Status::evaluate( 'ga4', $this->facts( array( 'connection' => null, 'auth' => array( 'authenticated' => false, 'needsReauthentication' => true ), 'settings' => null ) ) );
		$this->assertSame( Status::CONNECTED, $s['state'], 'Site Kit decides per request whether shared data is allowed.' );
		$this->assertFalse( $s['authenticated'] );
		$this->assertTrue( $s['shareable'] );
		$this->assertSame( '', $s['property'] );
	}

	public function test_error_kinds() {
		$this->assertSame( 'no_route', Status::error_kind( 'rest_no_route', 404 ) );
		$this->assertSame( 'forbidden', Status::error_kind( 'rest_forbidden', 403 ) );
		$this->assertSame( 'forbidden', Status::error_kind( 'something', 401 ) );
		$this->assertSame( 'not_connected', Status::error_kind( 'missing_required_setting', 500 ) );
		$this->assertSame( 'not_connected', Status::error_kind( 'module_not_active', 403 ) );
		$this->assertSame( 'error', Status::error_kind( 'internal_server_error', 500 ) );
	}

	public function test_gsc_rows_and_weighted_totals() {
		$rows = Parse::gsc_rows(
			array(
				array( 'keys' => array( 'https://example.org/a/' ), 'clicks' => 10, 'impressions' => 100, 'ctr' => 0.1, 'position' => 2.0 ),
				array( 'keys' => array( 'https://example.org/b/' ), 'clicks' => 0, 'impressions' => 300, 'ctr' => 0, 'position' => 10.0 ),
				'junk',
			)
		);
		$this->assertCount( 2, $rows );
		$this->assertSame( 'https://example.org/a/', $rows[0]['keys'][0] );
		$t = Parse::gsc_totals( $rows );
		$this->assertSame( 10, $t['clicks'] );
		$this->assertSame( 400, $t['impressions'] );
		$this->assertEqualsWithDelta( 0.025, $t['ctr'], 1e-9 );
		$this->assertEqualsWithDelta( 8.0, $t['position'], 1e-9, 'Position weighted by impressions.' );
		$this->assertSame( array( 'clicks' => 0, 'impressions' => 0, 'ctr' => 0.0, 'position' => 0.0 ), Parse::gsc_totals( Parse::gsc_rows( array() ) ) );
	}

	public function test_ga4_rows_read_metrics_by_header_name() {
		$data = array(
			'metricHeaders' => array( array( 'name' => 'engagementRate' ), array( 'name' => 'sessions' ) ),
			'rows'          => array(
				array(
					'dimensionValues' => array( array( 'value' => '/a/' ) ),
					'metricValues'    => array( array( 'value' => '0.5' ), array( 'value' => '40' ) ),
				),
			),
		);
		$rows = Parse::ga4_rows( $data );
		$this->assertSame( '/a/', $rows[0]['keys'][0] );
		$m = Parse::ga4_metrics( $rows[0] );
		$this->assertSame( 40, $m['sessions'] );
		$this->assertSame( 0.5, $m['engagement_rate'] );
		$this->assertNull( $m['key_events'], 'A metric Site Kit did not return is unavailable, not zero.' );
		$this->assertNull( $m['engaged_sessions'] );

		$none = Parse::ga4_metrics( null );
		$this->assertSame( 0, $none['sessions'], 'No rows = zero measured sessions.' );
		$this->assertNull( $none['engagement_rate'], 'A rate over zero sessions is undefined.' );
		$this->assertSame( array(), Parse::ga4_rows( array( 'rowCount' => 0 ) ) );
	}

	public function test_request_parameters() {
		$p = Parse::ga4_params( '2026-11-01', '2026-11-28', Parse::GA4_METRICS, array( 'landingPage' ), 25 );
		$this->assertSame( 'Organic Search', $p['dimensionFilters']['sessionDefaultChannelGroup'] );
		$this->assertSame( 'landingPage', $p['dimensions'] );
		$this->assertSame( 'sessions', $p['orderby'][0]['metric']['metricName'] );
		$this->assertSame( 25, $p['limit'] );
		$this->assertStringNotContainsString( 'userEngagementDuration', $p['metrics'], 'Only metrics Site Kit allows for shared requests.' );
		$p = Parse::ga4_params( '2026-11-01', '2026-11-28', array( 'sessions' ), array(), 0, '/a/' );
		$this->assertSame( '/a/', $p['dimensionFilters']['landingPage'] );
		$this->assertArrayNotHasKey( 'dimensions', $p );

		$g = Parse::gsc_params( '2026-11-01', '2026-11-28', array( 'query' ), 10, 'https://example.org/a/' );
		$this->assertSame( array( 'startDate' => '2026-11-01', 'endDate' => '2026-11-28', 'dimensions' => 'query', 'limit' => 10, 'url' => 'https://example.org/a/' ), $g );
	}
}
