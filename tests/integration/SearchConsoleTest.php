<?php
namespace Advercio\SEO\Tests\Integration;

use Advercio\SEO\Core\Installer;
use Advercio\SEO\Google\Client;
use Advercio\SEO\Gsc\Api;
use Advercio\SEO\Gsc\Connection;
use Advercio\SEO\Gsc\Reports;
use Advercio\SEO\Gsc\Sync;

/**
 * Full OAuth + sync flow against a fake Google (pre_http_request). No real Google
 * credentials are used or needed.
 */
class SearchConsoleTest extends IntegrationTestCase {

	/** @var array<int, array{string, string, array}> */
	private $calls = array();

	/** @var int Status forced for Search Analytics calls (0 = normal). */
	private $sa_status = 0;

	/** @var string */
	private $token_error = '';

	/** @var int */
	private $admin;

	protected function setUp(): void {
		parent::setUp();
		$this->calls       = array();
		$this->sa_status   = 0;
		$this->token_error = '';
		add_filter( 'pre_http_request', array( $this, 'google' ), 10, 3 );
		$this->admin = $this->user( 'administrator' );
		wp_set_current_user( $this->admin );
		$this->enable_direct_oauth();
	}

	protected function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'google' ), 10 );
		Sync::delete_data();
		delete_option( Connection::OPTION );
		delete_option( Client::OPTION );
		delete_transient( Connection::ACCESS_CACHE );
		delete_transient( Sync::BACKOFF );
		wp_delete_user( $this->admin );
		parent::tearDown();
	}

	private function json( $code, $data ) {
		return array( 'headers' => array(), 'body' => wp_json_encode( $data ), 'response' => array( 'code' => $code, 'message' => '' ), 'cookies' => array() );
	}

	public function google( $pre, $args, $url ) {
		$body = isset( $args['body'] ) ? $args['body'] : array();
		$this->calls[] = array( $args['method'], $url, is_string( $body ) ? (array) json_decode( $body, true ) : (array) $body, isset( $args['headers']['Authorization'] ) ? $args['headers']['Authorization'] : '' );
		if ( 'https://oauth2.googleapis.com/token' === $url ) {
			if ( '' !== $this->token_error ) {
				return $this->json( 400, array( 'error' => $this->token_error ) );
			}
			if ( 'authorization_code' === $body['grant_type'] ) {
				if ( 'good-code' !== $body['code'] || empty( $body['code_verifier'] ) ) {
					return $this->json( 400, array( 'error' => 'invalid_grant' ) );
				}
				return $this->json( 200, array( 'access_token' => 'AT-1', 'expires_in' => 3599, 'refresh_token' => 'RT-SECRET', 'scope' => 'https://www.googleapis.com/auth/webmasters.readonly', 'token_type' => 'Bearer' ) );
			}
			return $this->json( 200, array( 'access_token' => 'AT-2', 'expires_in' => 3599, 'token_type' => 'Bearer' ) );
		}
		if ( 'https://oauth2.googleapis.com/revoke' === $url ) {
			return $this->json( 200, array() );
		}
		if ( 'https://www.googleapis.com/webmasters/v3/sites' === $url ) {
			return $this->json( 200, array( 'siteEntry' => array(
				array( 'siteUrl' => 'sc-domain:example.org', 'permissionLevel' => 'siteOwner' ),
				array( 'siteUrl' => 'https://unverified.example/', 'permissionLevel' => 'siteUnverifiedUser' ),
			) ) );
		}
		if ( false !== strpos( $url, '/searchAnalytics/query' ) ) {
			if ( $this->sa_status ) {
				return $this->json( $this->sa_status, array( 'error' => array( 'message' => 'Quota exceeded' ) ) );
			}
			$q    = json_decode( $body, true );
			$day  = $q['startDate'];
			$n    = (int) substr( $day, -2 );
			$dims = $q['dimensions'];
			if ( array( 'date' ) === $dims ) {
				return $this->json( 200, array( 'rows' => array( array( 'keys' => array( $day ), 'clicks' => 100 + $n, 'impressions' => 2000, 'ctr' => 0.05, 'position' => 7.5 ) ) ) );
			}
			if ( array( 'page' ) === $dims ) {
				return $this->json( 200, array( 'rows' => array(
					array( 'keys' => array( 'https://example.org/a/' ), 'clicks' => 60, 'impressions' => 800, 'position' => 3.0 ),
					array( 'keys' => array( 'https://example.org/b/' ), 'clicks' => 2, 'impressions' => 900, 'position' => 6.0 ),
				) ) );
			}
			return $this->json( 200, array( 'rows' => array(
				array( 'keys' => array( 'https://example.org/a/', 'चुनाव परिणाम' ), 'clicks' => 40, 'impressions' => 500, 'position' => 2.5 ),
				array( 'keys' => array( 'https://example.org/a/', 'election result' ), 'clicks' => 15, 'impressions' => 250, 'position' => 3.5 ),
			) ) );
		}
		return $this->json( 404, array() );
	}

	private function connect() {
		$url = Connection::begin();
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $q );
		$this->assertTrue( Connection::complete( $q['state'], 'good-code' ) );
		return $q;
	}

	public function test_direct_oauth_is_disabled_by_default() {
		remove_all_filters( 'advercio_seo_direct_oauth_enabled' );
		$this->assertTrue( Client::is_configured(), 'A client alone does not switch the direct connection on.' );
		$this->assertFalse( Client::is_enabled() );
		$this->assertInstanceOf( \WP_Error::class, Connection::begin() );
		$this->assertSame( 0, Sync::run( 7, 28 )['days'] );
		$this->assertCount( 0, $this->calls, 'No request reaches Google while switched off.' );
		remove_all_filters( 'advercio_seo_direct_oauth_client' );
		add_filter( 'advercio_seo_direct_oauth_enabled', '__return_true' );
		$this->assertFalse( Client::is_enabled(), 'Enabled without a client stays off.' );
	}

	public function test_tokens_encrypted_and_secret_never_stored() {
		$this->connect();
		$raw = serialize( get_option( Connection::OPTION ) ) . serialize( get_option( Client::OPTION ) ) . serialize( get_transient( Connection::ACCESS_CACHE ) );
		$this->assertStringNotContainsString( 'client-secret-value', $raw, 'Client secret is never stored.' );
		$this->assertFalse( get_option( Client::OPTION, false ), 'No client option is written.' );
		$this->assertStringNotContainsString( 'RT-SECRET', $raw, 'Refresh token encrypted.' );
		$this->assertStringNotContainsString( 'AT-1', $raw, 'Access token encrypted.' );
		$this->assertTrue( Connection::is_connected() );
	}

	public function test_authorization_request_and_state_rules() {
		$url = Connection::begin();
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $q );
		$this->assertSame( Client::redirect_uri(), $q['redirect_uri'] );
		$this->assertStringContainsString( 'admin-post.php?action=advercio_seo_google_callback', $q['redirect_uri'] );

		// State bound to the user who started it.
		$other = $this->user( 'administrator' );
		wp_set_current_user( $other );
		$this->assertInstanceOf( \WP_Error::class, Connection::complete( $q['state'], 'good-code' ) );
		wp_set_current_user( $this->admin );
		$this->assertInstanceOf( \WP_Error::class, Connection::complete( $q['state'], 'good-code' ), 'State is single-use.' );
		wp_delete_user( $other );

		// Code exchange sends the PKCE verifier matching the challenge.
		$url = Connection::begin();
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $q );
		$this->assertTrue( Connection::complete( $q['state'], 'good-code' ) );
		$token_call = end( $this->calls );
		$this->assertSame( \Advercio\SEO\Google\OAuth::challenge( $token_call[2]['code_verifier'] ), $q['code_challenge'] );
		$this->assertSame( 'client-secret-value', $token_call[2]['client_secret'] );
	}

	public function test_property_sync_reports_and_idempotency() {
		$this->connect();
		$sites = Api::sites();
		$this->assertSame( array( 'sc-domain:example.org' ), wp_list_pluck( $sites, 'site_url' ), 'Unverified properties hidden.' );
		Connection::set_property( 'sc-domain:example.org' );

		$now    = strtotime( '2026-12-10 08:00:00 UTC' );
		$result = Sync::run( 7, 28, $now );
		$this->assertSame( '', $result['error'] );
		$this->assertSame( 7, $result['days'] );
		$auth = array_filter( array_column( $this->calls, 3 ) );
		$this->assertContains( 'Bearer AT-1', $auth );

		$cov = Reports::coverage();
		$this->assertSame( '2026-12-09', $cov['latest'] );
		$this->assertSame( 7, $cov['days'] );

		$t = Reports::totals( '2026-12-09', '2026-12-09' );
		$this->assertSame( 109, $t['clicks'] );
		$this->assertSame( 2000, $t['impressions'] );

		$pages = Reports::grouped( 'page', '2026-12-03', '2026-12-09' );
		$this->assertSame( 'https://example.org/a/', $pages[0]['label'] );
		$this->assertSame( 7 * 60, $pages[0]['clicks'] );
		$queries = Reports::grouped( 'query', '2026-12-03', '2026-12-09' );
		$this->assertSame( 'चुनाव परिणाम', $queries[0]['label'] );
		$this->assertEqualsWithDelta( 2.5, $queries[0]['position'], 1e-6 );

		$for = Reports::for_url( 'https://example.org/a', '2026-12-03', '2026-12-09' );
		$this->assertSame( 'https://example.org/a/', $for['url'], 'Trailing-slash variant matched.' );
		$this->assertCount( 2, $for['queries'] );

		// Re-sync the same days: rows are replaced, not duplicated.
		update_option( Sync::STATE, array_merge( Sync::state(), array( 'recent_at' => 0 ) ) );
		Sync::run( 4, 28, $now );
		$this->assertSame( 109, Reports::totals( '2026-12-09', '2026-12-09' )['clicks'] );
		$this->assertSame( 60, Reports::grouped( 'page', '2026-12-09', '2026-12-09' )[0]['clicks'] );

		// Backfill continues until the 28-day history is complete.
		for ( $i = 0; $i < 10 && ! Sync::state()['complete']; $i++ ) {
			Sync::run( 7, 28, $now );
		}
		$this->assertTrue( Sync::state()['complete'] );
		$this->assertSame( 28, Reports::coverage()['days'] );
		$this->assertSame( '2026-11-12', Reports::coverage()['first'] );
	}

	public function test_refresh_reauth_backoff_and_disconnect() {
		$this->connect();
		Connection::set_property( 'sc-domain:example.org' );

		// Expired access token -> refresh grant.
		delete_transient( Connection::ACCESS_CACHE );
		$this->assertSame( 'AT-2', Connection::access_token() );
		$refresh = array_values( array_filter( $this->calls, static function ( $c ) { return isset( $c[2]['grant_type'] ) && 'refresh_token' === $c[2]['grant_type']; } ) );
		$this->assertSame( 'RT-SECRET', $refresh[0][2]['refresh_token'] );

		// Rate limit -> backoff, nothing stored, error recorded.
		$this->sa_status = 429;
		$r = Sync::run( 7, 28, strtotime( '2026-12-10 08:00:00 UTC' ) );
		$this->assertSame( 0, $r['days'] );
		$this->assertStringContainsString( '429', $r['error'] );
		$this->assertNotFalse( get_transient( Sync::BACKOFF ) );
		$this->assertSame( 0, Reports::coverage()['days'] );
		$calls = count( $this->calls );
		Sync::run( 7, 28 );
		$this->assertCount( $calls, $this->calls, 'No requests while backing off.' );

		// Revoked authorization -> needs reauth.
		delete_transient( Connection::ACCESS_CACHE );
		$this->token_error = 'invalid_grant';
		$this->assertInstanceOf( \WP_Error::class, Connection::access_token() );
		$this->assertTrue( Connection::needs_reauth() );
		$this->assertFalse( Connection::is_connected() );

		// Disconnect revokes at Google and clears tokens.
		$this->token_error = '';
		Connection::disconnect();
		$revoke = end( $this->calls );
		$this->assertSame( 'https://oauth2.googleapis.com/revoke', $revoke[1] );
		$this->assertSame( 'RT-SECRET', $revoke[2]['token'] );
		$data = Connection::data();
		$this->assertArrayNotHasKey( 'refresh_token', $data );
		$this->assertTrue( Client::is_configured(), 'Client kept unless removed.' );
	}

	public function test_tables_exist_for_db_v3() {
		global $wpdb;
		foreach ( array( 'gsc_totals', 'gsc_pages', 'gsc_queries', 'gsc_dims' ) as $t ) {
			$this->assertSame( Installer::table( $t ), $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', Installer::table( $t ) ) ) );
		}
		$this->assertSame( ADVERCIO_SEO_DB_VERSION, get_option( Installer::DB_OPTION ) );
	}
}
