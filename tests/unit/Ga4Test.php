<?php
namespace Advercio\SEO\Tests\Unit;

use Advercio\SEO\Ga4\Report;
use Advercio\SEO\Google\OAuth;
use PHPUnit\Framework\TestCase;

class Ga4Test extends TestCase {

	public function test_report_body_limits_to_organic_search() {
		$b = Report::body( '2026-12-01', array( 'landingPage' ), 500 );
		$this->assertSame( array( array( 'startDate' => '2026-12-01', 'endDate' => '2026-12-01' ) ), $b['dateRanges'] );
		$this->assertSame( 'sessionDefaultChannelGroup', $b['dimensionFilter']['filter']['fieldName'] );
		$this->assertSame( 'Organic Search', $b['dimensionFilter']['filter']['stringFilter']['value'] );
		$this->assertSame( array( array( 'name' => 'landingPage' ) ), $b['dimensions'] );
		$this->assertSame( array( 'sessions', 'engagedSessions', 'userEngagementDuration', 'keyEvents' ), array_column( $b['metrics'], 'name' ) );
		$this->assertSame( 500, $b['limit'] );
		$this->assertArrayNotHasKey( 'dimensions', Report::body( '2026-12-01' ), 'Totals request has no dimensions.' );
	}

	public function test_rows_parse_and_round() {
		$rows = Report::rows(
			array(
				'rows' => array(
					array(
						'dimensionValues' => array( array( 'value' => '/hindi/समाचार/' ) ),
						'metricValues'    => array( array( 'value' => '120' ), array( 'value' => '80' ), array( 'value' => '9600.4' ), array( 'value' => '3.0' ) ),
					),
				),
			)
		);
		$this->assertSame( array( '/hindi/समाचार/' ), $rows[0]['keys'] );
		$this->assertSame( 120, $rows[0]['sessions'] );
		$this->assertSame( 9600, $rows[0]['engagement_seconds'] );
		$this->assertSame( 3, $rows[0]['key_events'] );
		$this->assertSame( array(), Report::rows( array( 'rowCount' => 0 ) ), 'A day without organic sessions has no rows.' );
		$this->assertSame( array(), Report::rows( null ) );
	}

	public function test_totals_rates() {
		$t = Report::totals(
			array(
				array( 'sessions' => 100, 'engaged_sessions' => 60, 'engagement_seconds' => 6000, 'key_events' => 4 ),
				array( 'sessions' => 50, 'engaged_sessions' => 30, 'engagement_seconds' => 1500, 'key_events' => 1 ),
			)
		);
		$this->assertSame( 150, $t['sessions'] );
		$this->assertEqualsWithDelta( 0.6, $t['engagement_rate'], 1e-9 );
		$this->assertEqualsWithDelta( 50.0, $t['avg_engagement'], 1e-9 );
		$this->assertSame( 5, $t['key_events'] );
		$zero = Report::totals( array() );
		$this->assertSame( 0.0, $zero['engagement_rate'], 'No division by zero.' );
		$this->assertSame( '1:05', Report::duration( 65.4 ) );
		$this->assertSame( '0:00', Report::duration( 0 ) );
	}

	public function test_properties_and_scope() {
		$props = Report::properties(
			array(
				'accountSummaries' => array(
					array(
						'displayName'       => 'News Co',
						'propertySummaries' => array(
							array( 'property' => 'properties/123', 'displayName' => 'Site GA4' ),
							array( 'property' => 'bogus', 'displayName' => 'Bad' ),
						),
					),
				),
			)
		);
		$this->assertSame( array( array( 'id' => 'properties/123', 'name' => 'Site GA4', 'account' => 'News Co' ) ), $props );
		$url = OAuth::auth_url( 'id.apps.googleusercontent.com', 'https://s.example/cb', 'st', 'ch', OAuth::GA4_SCOPE );
		parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $q );
		$this->assertSame( OAuth::GA4_SCOPE, $q['scope'] );
		$this->assertSame( 'scope_not_granted', OAuth::parse_token( array( 'access_token' => 'a', 'scope' => OAuth::SCOPE ), false, OAuth::GA4_SCOPE ), 'A Search Console token is not a GA4 token.' );
	}
}
