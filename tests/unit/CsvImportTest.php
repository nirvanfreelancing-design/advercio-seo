<?php
namespace Advercio\SEO\Tests\Unit;

use Advercio\SEO\Import\Csv;
use PHPUnit\Framework\TestCase;

/**
 * CSV validation for Search Console and GA4 exports (no WordPress).
 */
class CsvImportTest extends TestCase {

	private function period() {
		return array( 'start' => '2026-11-01', 'end' => '2026-11-28' );
	}

	public function test_search_console_queries_export() {
		$csv = "\xEF\xBB\xBFTop queries,Clicks,Impressions,CTR,Position\n"
			. "चुनाव परिणाम,1200,15000,8%,3.2\n"
			. "\"election, results\",\"1,050\",\"20,000\",5.25%,4.1\n";
		$r   = Csv::parse( $csv, 'gsc', $this->period() );
		$this->assertSame( array(), $r['errors'] );
		$this->assertSame( 'query', $r['dimension'] );
		$this->assertCount( 2, $r['rows'] );
		$this->assertSame( 'चुनाव परिणाम', $r['rows'][0]['key'] );
		$this->assertSame( 'election, results', $r['rows'][1]['key'] );
		$this->assertSame( 1050, $r['rows'][1]['clicks'] );
		$this->assertSame( 20000, $r['rows'][1]['impressions'] );
		$this->assertEqualsWithDelta( 0.0525, $r['rows'][1]['ctr'], 1e-9, 'CTR derived from clicks and impressions.' );
		$this->assertSame( $this->period(), $r['period'] );
	}

	public function test_search_console_needs_a_period() {
		$r = Csv::parse( "Top pages,Clicks,Impressions,CTR,Position\nhttps://example.org/,5,50,10%,2\n", 'gsc' );
		$this->assertNotEmpty( $r['errors'] );
		$this->assertStringContainsString( 'reporting period', $r['errors'][0] );
		$bad = Csv::parse( "Top pages,Clicks,Impressions,CTR,Position\nhttps://example.org/,5,50,10%,2\n", 'gsc', array( 'start' => '2026-11-28', 'end' => '2026-11-01' ) );
		$this->assertStringContainsString( 'after the end date', $bad['errors'][0] );
	}

	public function test_dates_export_derives_period_and_honours_range() {
		$csv = "Date,Clicks,Impressions,CTR,Position\n2026-11-03,3,30,10%,5\n2026-11-01,1,10,10%,5\n2026-11-02,2,20,10%,5\n";
		$r   = Csv::parse( $csv, 'gsc' );
		$this->assertSame( array(), $r['errors'] );
		$this->assertSame( array( 'start' => '2026-11-01', 'end' => '2026-11-03' ), $r['period'] );
		$r = Csv::parse( $csv, 'gsc', array( 'start' => '2026-11-02', 'end' => '2026-11-03' ) );
		$this->assertCount( 2, $r['rows'] );
		$this->assertSame( 1, $r['skipped'] );
		$this->assertSame( array( 'start' => '2026-11-02', 'end' => '2026-11-03' ), $r['period'] );
	}

	public function test_invalid_values_are_reported_per_row() {
		$csv = "Top pages,Clicks,Impressions,CTR,Position\nhttps://example.org/a/,abc,100,1%,2\nhttps://example.org/b/,50,10,500%,2\nhttps://example.org/c/,1,10,10%,-3\n";
		$r   = Csv::parse( $csv, 'gsc', $this->period() );
		$this->assertCount( 3, $r['errors'] );
		$this->assertStringContainsString( 'Row 2: invalid Clicks', $r['errors'][0] );
		$this->assertStringContainsString( 'Row 3', $r['errors'][1] );
		$this->assertStringContainsString( 'Position', $r['errors'][2] );
		$this->assertSame( array(), $r['rows'] );
	}

	public function test_header_validation() {
		$r = Csv::parse( "Top pages,Clicks,Impressions\nx,1,2\n", 'gsc', $this->period() );
		$this->assertContains( 'Missing required column "Position".', $r['errors'] );
		$r = Csv::parse( "Clicks,Impressions,CTR,Position\n1,2,50%,3\n", 'gsc', $this->period() );
		$this->assertStringContainsString( 'exactly one dimension', implode( ' ', $r['errors'] ) );
		$r = Csv::parse( "Landing page,Sessions,Engaged sessions\n/,10,5\n", 'gsc', $this->period() );
		$this->assertStringContainsString( 'looks like a GA4 export', implode( ' ', $r['errors'] ) );
		$r = Csv::parse( "Top queries,Clicks,Impressions,CTR,Position\nx,1,2,50%,3\n", 'ga4_landing' );
		$this->assertStringContainsString( 'looks like a Search Console export', implode( ' ', $r['errors'] ) );
		$this->assertSame( array( 'Unknown report type.' ), Csv::parse( 'x', 'nope' )['errors'] );
		$this->assertSame( array( 'The file is empty.' ), Csv::parse( "  \n", 'gsc' )['errors'] );
	}

	public function test_ga4_landing_page_export_with_stated_period() {
		$csv = "# ----------------------------------------\n# Landing page\n# Account: News Co\n# Property: Site GA4\n# ----------------------------------------\n#\n# Start date: 20261101\n# End date: 20261128\n"
			. "Landing page,Sessions,Active users,Engaged sessions,Engagement rate,Average engagement time per session,Key events\n"
			. "/,500,400,300,0.6,65.5,12\n"
			. "/news/a/,100,90,70,70%,1m 05s,3.5\n"
			. "\n"
			. "# A second table GA4 sometimes appends\nDate,Sessions\n20261101,1\n";
		$r   = Csv::parse( $csv, 'ga4_landing' );
		$this->assertSame( array(), $r['errors'] );
		$this->assertSame( 'landing_page', $r['dimension'] );
		$this->assertSame( array( 'start' => '2026-11-01', 'end' => '2026-11-28' ), $r['period'] );
		$this->assertSame( 'Site GA4', $r['meta']['property'] );
		$this->assertCount( 2, $r['rows'], 'Only the first table is read.' );
		$this->assertSame( 0.7, $r['rows'][1]['engagement_rate'] );
		$this->assertSame( 65.0, $r['rows'][1]['avg_engagement'] );
		$this->assertSame( 3.5, $r['rows'][1]['key_events'] );
		$this->assertSame( 400, $r['rows'][0]['active_users'] );

		$mismatch = Csv::parse( $csv, 'ga4_landing', array( 'start' => '2026-10-01', 'end' => '2026-10-31' ) );
		$this->assertStringContainsString( 'says it covers 2026-11-01 to 2026-11-28', implode( ' ', $mismatch['errors'] ) );
	}

	public function test_missing_ga4_metrics_stay_unavailable() {
		$r = Csv::parse( "Landing page,Sessions\n/,10\n", 'ga4_landing', $this->period() );
		$this->assertSame( array(), $r['errors'] );
		$this->assertNull( $r['rows'][0]['engaged_sessions'] );
		$this->assertNull( $r['rows'][0]['key_events'] );
		$this->assertNull( $r['rows'][0]['engagement_rate'] );
	}

	public function test_ga4_traffic_acquisition_keeps_only_organic_search() {
		$csv = "Session default channel group,Sessions,Engaged sessions,Engagement rate,Key events\nDirect,900,500,0.55,10\nOrganic Search,1200,800,0.666,20\nReferral,50,20,0.4,1\n";
		$r   = Csv::parse( $csv, 'ga4_organic', $this->period() );
		$this->assertSame( array(), $r['errors'] );
		$this->assertSame( 'channel', $r['dimension'] );
		$this->assertCount( 1, $r['rows'] );
		$this->assertSame( 1200, $r['rows'][0]['sessions'] );
		$this->assertSame( 2, $r['skipped'] );

		$none = Csv::parse( "Session default channel group,Sessions\nDirect,10\n", 'ga4_organic', $this->period() );
		$this->assertSame( array( 'The file has no "Organic Search" rows.' ), $none['errors'] );
	}

	public function test_ga4_organic_daily_with_channel_column() {
		$csv = "Date,Session default channel group,Sessions\n20261101,Organic Search,10\n20261101,Direct,5\n20261102,Organic Search,12\n";
		$r   = Csv::parse( $csv, 'ga4_organic' );
		$this->assertSame( array(), $r['errors'] );
		$this->assertSame( 'date', $r['dimension'] );
		$this->assertSame( array( '2026-11-01', '2026-11-02' ), array_column( $r['rows'], 'key' ) );
		$this->assertSame( array( 'start' => '2026-11-01', 'end' => '2026-11-02' ), $r['period'] );
	}

	public function test_ga4_organic_without_channel_requires_confirmation() {
		$csv = "Landing page,Sessions\n/,10\n";
		$r   = Csv::parse( $csv, 'ga4_organic', $this->period() );
		$this->assertStringContainsString( 'Session default channel group', $r['errors'][0] );
		$r = Csv::parse( $csv, 'ga4_organic', $this->period() + array( 'organic_confirmed' => true ) );
		$this->assertSame( array(), $r['errors'] );
		$this->assertSame( 'landing_page', $r['dimension'] );
	}

	public function test_duplicate_rows() {
		$same = Csv::parse( "Top pages,Clicks,Impressions,CTR,Position\n/a,1,10,10%,2\n/a,1,10,10%,2\n", 'gsc', $this->period() );
		$this->assertSame( array(), $same['errors'] );
		$this->assertSame( 1, $same['duplicates'] );
		$this->assertCount( 1, $same['rows'] );
		$this->assertNotEmpty( $same['warnings'] );
		$diff = Csv::parse( "Top pages,Clicks,Impressions,CTR,Position\n/a,1,10,10%,2\n/a,2,10,20%,2\n", 'gsc', $this->period() );
		$this->assertStringContainsString( 'more than once with different values', $diff['errors'][0] );
	}

	public function test_semicolon_files_with_decimal_comma() {
		$r = Csv::parse( "Top pages;Clicks;Impressions;CTR;Position\n/a;1234;20.000.000;6,17%;3,5\n/b;1.234,0;2000;1%;1\n", 'gsc', $this->period() );
		$this->assertSame( array(), $r['errors'] );
		$this->assertSame( 1234, $r['rows'][0]['clicks'] );
		$this->assertSame( 20000000, $r['rows'][0]['impressions'] );
		$this->assertSame( 1234, $r['rows'][1]['clicks'] );
		$this->assertSame( 1.234, Csv::number( '1.234' ), 'A lone dot group is a decimal, not thousands.' );
		$this->assertSame( 3.5, $r['rows'][0]['position'] );
	}

	public function test_value_helpers() {
		$this->assertSame( 1234.5, Csv::number( '1,234.5' ) );
		$this->assertNull( Csv::number( 'n/a' ) );
		$this->assertSame( 0.035, Csv::ratio( '3.5%' ) );
		$this->assertSame( 0.035, Csv::ratio( '0.035' ) );
		$this->assertSame( 65.0, Csv::duration( '00:01:05' ) );
		$this->assertSame( '2026-02-01', Csv::valid_date( '20260201' ) );
		$this->assertSame( '', Csv::valid_date( '2026-02-30' ) );
		$this->assertSame( "\t", Csv::delimiter( "a\tb\tc" ) );
	}
}
