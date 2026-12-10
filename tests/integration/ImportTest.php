<?php
namespace Advercio\SEO\Tests\Integration;

use Advercio\SEO\Admin\GoogleScreens;
use Advercio\SEO\Admin\SearchPanel;
use Advercio\SEO\Core\Installer;
use Advercio\SEO\Import\Csv;
use Advercio\SEO\Import\Datasets;

/**
 * Manual CSV datasets: preview, duplicates, replace/remove, separation of GSC and GA4.
 */
class ImportTest extends IntegrationTestCase {

	/** @var int */
	private $admin;

	protected function setUp(): void {
		parent::setUp();
		$this->admin = $this->user( 'administrator' );
		wp_set_current_user( $this->admin );
		// Site Kit absent in these tests.
		add_filter( 'advercio_seo_sitekit_environment', array( $this, 'no_site_kit' ) );
		\Advercio\SEO\SiteKit\SiteKit::flush();
	}

	protected function tearDown(): void {
		remove_filter( 'advercio_seo_sitekit_environment', array( $this, 'no_site_kit' ) );
		Datasets::delete_all();
		wp_delete_user( $this->admin );
		parent::tearDown();
	}

	public function no_site_kit() {
		return array( 'installed' => false, 'active' => false, 'version' => '' );
	}

	private function gsc_pages_csv( $clicks = 40 ) {
		return "Top pages,Clicks,Impressions,CTR,Position\nhttps://example.org/news/a/,{$clicks},400,10%,2.5\nhttps://example.org/news/b/,10,600,1.67%,8\n";
	}

	private function stash( $csv, $type, array $opts = array() ) {
		$parsed = Csv::parse( $csv, $type, $opts );
		$token  = Datasets::stash( $parsed, 'Pages.csv', hash( 'sha256', $csv ) );
		return Datasets::preview( $token );
	}

	public function test_import_tables_exist() {
		global $wpdb;
		foreach ( array( 'import_sets', 'import_gsc', 'import_ga4' ) as $t ) {
			$this->assertSame( Installer::table( $t ), $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', Installer::table( $t ) ) ) );
		}
		$this->assertSame( (string) ADVERCIO_SEO_DB_VERSION, (string) get_option( Installer::DB_OPTION ) );
	}

	public function test_import_records_source_period_and_keeps_services_apart() {
		$id  = Datasets::import( $this->stash( $this->gsc_pages_csv(), 'gsc', array( 'start' => '2026-11-01', 'end' => '2026-11-28' ) ) );
		$this->assertIsInt( $id );
		$set = Datasets::get( $id );
		$this->assertSame( 'gsc', $set['source'] );
		$this->assertSame( 'page', $set['dimension'] );
		$this->assertSame( '2026-11-01', $set['period_start'] );
		$this->assertSame( '2026-11-28', $set['period_end'] );
		$this->assertSame( 'Pages.csv', $set['file_name'] );
		$this->assertSame( $this->admin, $set['imported_by'] );
		$t = Datasets::totals( $id );
		$this->assertSame( 50, $t['clicks'] );
		$this->assertSame( 1000, $t['impressions'] );
		$this->assertEqualsWithDelta( ( 2.5 * 400 + 8 * 600 ) / 1000, $t['position'], 1e-6 );

		$ga4 = Datasets::import( $this->stash( "# Start date: 20261101\n# End date: 20261128\nLanding page,Sessions\n/news/a/,90\n", 'ga4_landing' ) );
		$this->assertIsInt( $ga4 );
		$row = Datasets::rows( $ga4 )[0];
		$this->assertSame( 90, $row['sessions'] );
		$this->assertNull( $row['engaged_sessions'], 'Metric absent from the file stays NULL.' );
		$this->assertNull( Datasets::totals( $ga4 )['engagement_rate'] );

		global $wpdb;
		$this->assertSame( '2', $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Installer::table( 'import_gsc' ) ), 'GSC rows only in the GSC table.' );
		$this->assertSame( '1', $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Installer::table( 'import_ga4' ) ), 'GA4 rows only in the GA4 table.' );
		$this->assertArrayNotHasKey( 'clicks', $row );
		$this->assertArrayNotHasKey( 'sessions', Datasets::rows( $id )[0] );
	}

	public function test_duplicate_file_and_overlapping_period() {
		$preview = $this->stash( $this->gsc_pages_csv(), 'gsc', array( 'start' => '2026-11-01', 'end' => '2026-11-28' ) );
		$first   = Datasets::import( $preview );
		$again   = Datasets::import( $preview );
		$this->assertInstanceOf( \WP_Error::class, $again, 'The same file is refused.' );
		$this->assertSame( 'advercio_seo_import_duplicate', $again->get_error_code() );
		$this->assertCount( 1, Datasets::all() );

		// Replace the same file explicitly.
		$replaced = Datasets::import( $preview, array( $first ) );
		$this->assertIsInt( $replaced );
		$this->assertNull( Datasets::get( $first ) );
		$this->assertCount( 1, Datasets::all() );

		// Different file, overlapping period: detected; keep both or replace.
		$other     = $this->stash( $this->gsc_pages_csv( 45 ), 'gsc', array( 'start' => '2026-11-15', 'end' => '2026-12-05' ) );
		$conflicts = Datasets::conflicts( 'gsc', 'page', '2026-11-15', '2026-12-05', $other['hash'] );
		$this->assertSame( array( $replaced ), array_column( $conflicts['overlapping'], 'id' ) );
		$both = Datasets::import( $other );
		$this->assertCount( 2, Datasets::all(), 'Kept as separate datasets, never summed.' );
		$this->assertSame( 50, Datasets::totals( $replaced )['clicks'] );
		$this->assertSame( 55, Datasets::totals( $both )['clicks'] );

		// Remove.
		$this->assertTrue( Datasets::delete( $both ) );
		$this->assertCount( 1, Datasets::all() );
		$this->assertSame( array(), Datasets::rows( $both ) );
	}

	public function test_files_with_errors_cannot_be_imported() {
		$bad = $this->stash( "Top pages,Clicks,Impressions,CTR,Position\n/a,x,1,1%,1\n", 'gsc', array( 'start' => '2026-11-01', 'end' => '2026-11-28' ) );
		$this->assertInstanceOf( \WP_Error::class, Datasets::import( $bad ) );
		$this->assertSame( array(), Datasets::all() );
	}

	public function test_preview_belongs_to_the_uploader() {
		$parsed = Csv::parse( $this->gsc_pages_csv(), 'gsc', array( 'start' => '2026-11-01', 'end' => '2026-11-28' ) );
		$token  = Datasets::stash( $parsed, 'Pages.csv', 'h' );
		$this->assertNotNull( Datasets::preview( $token ) );
		$other = $this->user( 'administrator' );
		wp_set_current_user( $other );
		$this->assertNull( Datasets::preview( $token ) );
		wp_set_current_user( $this->admin );
		Datasets::discard( $token );
		$this->assertNull( Datasets::preview( $token ) );
		wp_delete_user( $other );
	}

	public function test_imported_data_is_labelled_and_used_per_url() {
		Datasets::import( $this->stash( $this->gsc_pages_csv(), 'gsc', array( 'start' => '2026-11-01', 'end' => '2026-11-28' ) ) );
		$hit = Datasets::for_url( 'gsc', 'https://example.org/news/a' );
		$this->assertSame( 40, $hit['row']['clicks'], 'Trailing-slash variant matched.' );
		$this->assertNull( Datasets::for_url( 'gsc', 'https://example.org/missing/' ) );

		ob_start();
		GoogleScreens::imported_performance();
		GoogleScreens::overview_card();
		$html = ob_get_clean();
		$this->assertStringContainsString( 'Manually imported', $html );
		$this->assertStringContainsString( 'Not live data', $html );
		$this->assertStringContainsString( '2026-11-01', $html );

		$this->assertTrue( SearchPanel::available() );
		$post = $this->post();
		$this->assertStringContainsString( 'No live connection', SearchPanel::render( get_post( $post ) ) );
	}
}
