<?php
namespace Advercio\SEO\Tests\Integration;

use Advercio\SEO\Ga4\Api;
use Advercio\SEO\Ga4\Connection;
use Advercio\SEO\Ga4\Reports;
use Advercio\SEO\Ga4\Sync;
use Advercio\SEO\Google\Client;
use Advercio\SEO\Google\Grant;
use Advercio\SEO\Google\OAuth;
use Advercio\SEO\Gsc\Connection as GscConnection;

/**
 * GA4 connection and sync against a fake Google (pre_http_request).
 */
class Ga4Test extends IntegrationTestCase {

	/** @var array<int, array{string, string, array}> */
	private $calls = array();

	/** @var int */
	private $status = 0;

	/** @var int */
	private $admin;

	protected function setUp(): void {
		parent::setUp();
		$this->calls  = array();
		$this->status = 0;
		add_filter( 'pre_http_request', array( $this, 'google' ), 10, 3 );
		$this->admin = $this->user( 'administrator' );
		wp_set_current_user( $this->admin );
		$this->enable_direct_oauth();
	}

	protected function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'google' ), 10 );
		Sync::delete_data();
		foreach ( array( Connection::OPTION, GscConnection::OPTION, Client::OPTION ) as $o ) {
			delete_option( $o );
		}
		delete_transient( Connection::ACCESS_CACHE );
		delete_transient( GscConnection::ACCESS_CACHE );
		delete_transient( Sync::BACKOFF );
		wp_delete_user( $this->admin );
		parent::tearDown();
	}

	private function json( $code, $data ) {
		return array( 'headers' => array(), 'body' => wp_json_encode( $data ), 'response' => array( 'code' => $code, 'message' => '' ), 'cookies' => array() );
	}

	public function google( $pre, $args, $url ) {
		$body          = isset( $args['body'] ) ? $args['body'] : array();
		$this->calls[] = array( $args['method'], $url, is_string( $body ) ? (array) json_decode( $body, true ) : (array) $body );
		if ( 'https://oauth2.googleapis.com/token' === $url ) {
			if ( 'authorization_code' === $body['grant_type'] ) {
				$scope = 'ga4-code' === $body['code'] ? OAuth::GA4_SCOPE : OAuth::SCOPE;
				return $this->json( 200, array( 'access_token' => 'AT-' . $body['code'], 'expires_in' => 3599, 'refresh_token' => 'RT-' . $body['code'], 'scope' => $scope ) );
			}
			return $this->json( 200, array( 'access_token' => 'AT-refreshed', 'expires_in' => 3599 ) );
		}
		if ( 'https://oauth2.googleapis.com/revoke' === $url ) {
			return $this->json( 200, array() );
		}
		if ( 0 === strpos( $url, 'https://analyticsadmin.googleapis.com/v1beta/accountSummaries' ) ) {
			return $this->json( 200, array( 'accountSummaries' => array( array( 'displayName' => 'News Co', 'propertySummaries' => array( array( 'property' => 'properties/42', 'displayName' => 'Site GA4' ) ) ) ) ) );
		}
		if ( 'https://analyticsdata.googleapis.com/v1beta/properties/42:runReport' === $url ) {
			if ( $this->status ) {
				return $this->json( $this->status, array( 'error' => array( 'message' => 'Exhausted property tokens' ) ) );
			}
			$q   = json_decode( $body, true );
			$n   = (int) substr( $q['dateRanges'][0]['startDate'], -2 );
			$met = static function ( $s, $e, $sec, $k ) {
				return array( array( 'value' => (string) $s ), array( 'value' => (string) $e ), array( 'value' => (string) $sec ), array( 'value' => (string) $k ) );
			};
			if ( empty( $q['dimensions'] ) ) {
				return $this->json( 200, array( 'rows' => array( array( 'metricValues' => $met( 100 + $n, 60, 6000, 2 ) ) ) ) );
			}
			return $this->json( 200, array( 'rows' => array(
				array( 'dimensionValues' => array( array( 'value' => '/a/' ) ), 'metricValues' => $met( 70, 50, 4200, 2 ) ),
				array( 'dimensionValues' => array( array( 'value' => '/hindi/समाचार/' ) ), 'metricValues' => $met( 30, 10, 900, 0 ) ),
			) ) );
		}
		return $this->json( 404, array() );
	}

	private function auth( Grant $grant ) {
		parse_str( (string) wp_parse_url( $grant->begin(), PHP_URL_QUERY ), $q );
		return $q;
	}

	public function test_separate_grants_share_one_client_and_callback() {
		$gsc = $this->auth( GscConnection::grant() );
		$ga4 = $this->auth( Connection::grant() );
		$this->assertSame( OAuth::SCOPE, $gsc['scope'] );
		$this->assertSame( OAuth::GA4_SCOPE, $ga4['scope'] );
		$this->assertSame( $gsc['redirect_uri'], $ga4['redirect_uri'], 'One redirect URI for both services.' );

		// The callback finds the grant that started the request.
		$this->assertTrue( Connection::grant()->has_pending( $ga4['state'] ) );
		$this->assertFalse( GscConnection::grant()->has_pending( $ga4['state'] ) );

		// A GA4 consent that returns only the Search Console scope is refused.
		$this->assertInstanceOf( \WP_Error::class, Connection::grant()->complete( $ga4['state'], 'good-code' ) );
		$this->assertFalse( Connection::is_connected() );

		$ga4 = $this->auth( Connection::grant() );
		$this->assertTrue( Connection::grant()->complete( $ga4['state'], 'ga4-code' ) );
		$this->assertTrue( Connection::is_connected() );
		$this->assertFalse( GscConnection::is_connected(), 'Connecting GA4 does not connect Search Console.' );
		$this->assertStringNotContainsString( 'RT-ga4-code', serialize( get_option( Connection::OPTION ) ), 'Refresh token encrypted.' );

		// Removing the direct connection revokes and deletes every service's tokens.
		$this->assertTrue( GscConnection::grant()->complete( $gsc['state'], 'good-code' ) );
		update_option( Client::OPTION, array( 'client_id' => 'legacy.apps.googleusercontent.com' ), false );
		$this->assertTrue( Client::has_legacy() );
		Client::forget();
		$this->assertFalse( Connection::is_connected() );
		$this->assertFalse( GscConnection::is_connected() );
		$this->assertFalse( Client::has_legacy() );
		$revokes = array_filter( $this->calls, static function ( $c ) { return 'https://oauth2.googleapis.com/revoke' === $c[1]; } );
		$this->assertCount( 2, $revokes );
	}

	public function test_sync_reports_backoff_and_disconnect() {
		$q = $this->auth( Connection::grant() );
		Connection::grant()->complete( $q['state'], 'ga4-code' );
		$props = Api::properties();
		$this->assertSame( 'properties/42', $props[0]['id'] );
		Connection::set_property( $props[0]['id'], $props[0]['name'] );
		$this->assertSame( 'Site GA4', Connection::property_name() );

		$now = strtotime( '2026-12-10 08:00:00 UTC' );
		$res = Sync::run( 7, 28, $now );
		$this->assertSame( '', $res['error'] );
		$this->assertSame( 7, $res['days'] );
		$report = array_values( array_filter( $this->calls, static function ( $c ) { return false !== strpos( $c[1], ':runReport' ); } ) );
		$this->assertSame( 'Organic Search', $report[0][2]['dimensionFilter']['filter']['stringFilter']['value'] );

		$cov = Reports::coverage();
		$this->assertSame( '2026-12-09', $cov['latest'] );
		$t = Reports::totals( '2026-12-09', '2026-12-09' );
		$this->assertSame( 109, $t['sessions'] );
		$pages = Reports::pages( '2026-12-03', '2026-12-09' );
		$this->assertSame( '/a/', $pages[0]['label'] );
		$this->assertSame( 7 * 70, $pages[0]['sessions'] );
		$this->assertEqualsWithDelta( 50 / 70, $pages[0]['engagement_rate'], 1e-9 );
		$hindi = Reports::pages( '2026-12-03', '2026-12-09', 1, '/hindi/समाचार/' );
		$this->assertSame( 7 * 30, $hindi[0]['sessions'] );

		// Idempotent re-sync.
		update_option( Sync::STATE, array_merge( Sync::state(), array( 'recent_at' => 0 ) ) );
		Sync::run( 3, 28, $now );
		$this->assertSame( 109, Reports::totals( '2026-12-09', '2026-12-09' )['sessions'] );

		// Quota exhausted -> backoff.
		delete_option( Sync::STATE );
		$this->status = 429;
		$res          = Sync::run( 7, 28, $now );
		$this->assertStringContainsString( '429', $res['error'] );
		$this->assertNotFalse( get_transient( Sync::BACKOFF ) );
		$this->assertSame( $res['error'], Connection::grant()->last_error() );

		// Disconnect revokes the GA4 token only.
		Connection::grant()->disconnect();
		$last = end( $this->calls );
		$this->assertSame( 'https://oauth2.googleapis.com/revoke', $last[1] );
		$this->assertSame( 'RT-ga4-code', $last[2]['token'] );
		$this->assertFalse( Connection::is_connected() );
		$this->assertSame( 'properties/42', Connection::property(), 'Property kept for reconnecting.' );
		Sync::delete_data();
		$this->assertSame( 0, Reports::coverage()['days'] );
	}
}
