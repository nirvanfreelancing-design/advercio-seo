<?php
namespace Advercio\SEO\Tests\Unit;

use Advercio\SEO\Gsc\Metrics;
use Advercio\SEO\Google\OAuth;
use Advercio\SEO\Security\Crypto;
use PHPUnit\Framework\TestCase;

class GscTest extends TestCase {

	public function test_pkce_matches_rfc7636_vector() {
		$this->assertSame( 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM', OAuth::challenge( 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk' ) );
		$p = OAuth::pkce();
		$this->assertMatchesRegularExpression( '/^[A-Za-z0-9_-]{43,128}$/', $p['verifier'] );
		$this->assertSame( OAuth::challenge( $p['verifier'] ), $p['challenge'] );
		$this->assertNotSame( OAuth::state(), OAuth::state() );
	}

	public function test_auth_url_requests_readonly_offline_access_with_pkce() {
		$url = OAuth::auth_url( 'id.apps.googleusercontent.com', 'https://site.example/wp-admin/admin-post.php?action=x', 'st', 'ch' );
		$this->assertStringStartsWith( OAuth::AUTH_URL . '?', $url );
		parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $q );
		$this->assertSame( 'https://www.googleapis.com/auth/webmasters.readonly', $q['scope'] );
		$this->assertSame( 'offline', $q['access_type'] );
		$this->assertSame( 'S256', $q['code_challenge_method'] );
		$this->assertSame( 'ch', $q['code_challenge'] );
		$this->assertSame( 'st', $q['state'] );
		$this->assertSame( 'code', $q['response_type'] );
		$this->assertSame( 'https://site.example/wp-admin/admin-post.php?action=x', $q['redirect_uri'] );
	}

	public function test_parse_token() {
		$ok = OAuth::parse_token( array( 'access_token' => 'a', 'expires_in' => 3599, 'refresh_token' => 'r', 'scope' => OAuth::SCOPE ), true );
		$this->assertSame( 'r', $ok['refresh_token'] );
		$this->assertSame( 3599, $ok['expires_in'] );
		$this->assertSame( 'invalid_grant', OAuth::parse_token( array( 'error' => 'invalid_grant' ), false ) );
		$this->assertSame( 'missing_refresh_token', OAuth::parse_token( array( 'access_token' => 'a', 'scope' => OAuth::SCOPE ), true ) );
		$this->assertSame( 'scope_not_granted', OAuth::parse_token( array( 'access_token' => 'a', 'scope' => 'openid email' ), false ) );
		$this->assertSame( 'invalid_response', OAuth::parse_token( null, false ) );
		$this->assertIsArray( OAuth::parse_token( array( 'access_token' => 'a' ), false ), 'Refresh responses may omit scope.' );
	}

	public function test_property_matching() {
		$props = array( 'https://other.example/', 'sc-domain:site.example', 'http://www.site.example/' );
		$this->assertSame( 'sc-domain:site.example', OAuth::match_property( $props, 'https://site.example' ) );
		$this->assertSame( 'https://site.example/', OAuth::match_property( array_merge( $props, array( 'https://site.example/' ) ), 'https://site.example/' ) );
		$this->assertSame( 'http://www.site.example/', OAuth::match_property( array( 'http://www.site.example/' ), 'https://site.example/' ) );
		$this->assertSame( '', OAuth::match_property( array( 'https://other.example/' ), 'https://site.example/' ) );
	}

	public function test_crypto_round_trip_and_tamper_detection() {
		$c = Crypto::encrypt( 'refresh-token-value', 'key-a' );
		$this->assertStringStartsWith( Crypto::PREFIX, $c );
		$this->assertStringNotContainsString( 'refresh-token-value', $c );
		$this->assertSame( 'refresh-token-value', Crypto::decrypt( $c, 'key-a' ) );
		$this->assertNotSame( $c, Crypto::encrypt( 'refresh-token-value', 'key-a' ), 'Random nonce per encryption.' );
		$this->assertNull( Crypto::decrypt( $c, 'key-b' ), 'Wrong key.' );
		$tampered = substr( $c, 0, -3 ) . ( 'A' === substr( $c, -3, 1 ) ? 'B' : 'A' ) . substr( $c, -2 );
		$this->assertNull( Crypto::decrypt( $tampered, 'key-a' ) );
		$this->assertNull( Crypto::decrypt( 'plain', 'key-a' ) );
	}

	public function test_totals_use_impression_weighted_position() {
		$t = Metrics::totals(
			array(
				array( 'clicks' => 10, 'impressions' => 100, 'position' => 2.0 ),
				array( 'clicks' => 0, 'impressions' => 300, 'position' => 10.0 ),
			)
		);
		$this->assertSame( 10, $t['clicks'] );
		$this->assertSame( 400, $t['impressions'] );
		$this->assertEqualsWithDelta( 0.025, $t['ctr'], 1e-9 );
		$this->assertEqualsWithDelta( 8.0, $t['position'], 1e-9 );
		$this->assertSame( array( 'clicks' => 0, 'impressions' => 0, 'ctr' => 0.0, 'position' => 0.0 ), Metrics::totals( array() ) );
	}

	public function test_change_and_ranges() {
		$this->assertEqualsWithDelta( 0.5, Metrics::change( 150, 100 ), 1e-9 );
		$this->assertNull( Metrics::change( 10, 0 ), 'No baseline, no invented percentage.' );
		$this->assertSame(
			array( 'start' => '2026-11-11', 'end' => '2026-12-08', 'prev_start' => '2026-10-14', 'prev_end' => '2026-11-10' ),
			Metrics::ranges( '2026-12-08', 28 )
		);
	}

	public function test_opportunities_use_site_baseline() {
		$rows = array(
			array( 'key' => 'a', 'clicks' => 100, 'impressions' => 1000, 'position' => 5.0 ), // 10 %.
			array( 'key' => 'b', 'clicks' => 10, 'impressions' => 1000, 'position' => 6.0 ),  // 1 % -> flagged.
			array( 'key' => 'c', 'clicks' => 0, 'impressions' => 50, 'position' => 5.0 ),     // too few impressions.
			array( 'key' => 'd', 'clicks' => 0, 'impressions' => 5000, 'position' => 40.0 ),  // beyond page 2.
		);
		$base = Metrics::baselines( $rows );
		$this->assertEqualsWithDelta( 110 / 2050, $base['4-10'], 1e-9 );
		$opps = Metrics::opportunities( $rows, $base );
		$this->assertSame( array( 'b' ), array_column( $opps, 'key' ) );
		$this->assertSame( '4-10', $opps[0]['bucket'] );
	}

	public function test_declines() {
		$d = Metrics::declines( array( 'a' => 10, 'b' => 95 ), array( 'a' => 40, 'b' => 100, 'c' => 25, 'tiny' => 5 ) );
		$this->assertSame( array( 'a', 'c' ), array_column( $d, 'key' ) );
		$this->assertEqualsWithDelta( -0.75, $d[0]['change'], 1e-9 );
		$this->assertSame( 0, $d[1]['current'] );
	}
}
