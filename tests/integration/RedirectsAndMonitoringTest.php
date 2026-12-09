<?php
namespace Advercio\SEO\Tests\Integration;

use Advercio\SEO\Core\Installer;
use Advercio\SEO\Monitor\Auditor;
use Advercio\SEO\Monitor\Issues;
use Advercio\SEO\Monitor\NotFoundMonitor;
use Advercio\SEO\Redirects\Matcher;
use Advercio\SEO\Redirects\Repository;

class RedirectsAndMonitoringTest extends IntegrationTestCase {

	protected function tearDown(): void {
		global $wpdb;
		foreach ( array( 'redirects', 'not_found', 'issues' ) as $t ) {
			$wpdb->query( 'DELETE FROM ' . Installer::table( $t ) );
		}
		Repository::flush();
		parent::tearDown();
	}

	public function test_tables_exist() {
		global $wpdb;
		foreach ( Installer::tables() as $table ) {
			$this->assertSame( $table, $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) );
		}
		$this->assertSame( ADVERCIO_SEO_DB_VERSION, get_option( Installer::DB_OPTION ) );
	}

	public function test_save_match_and_hit() {
		$id = Repository::save( array( 'source' => 'http://example.org/old-page/', 'target' => '/new-page', 'status_code' => 301 ) );
		$this->assertIsInt( $id );
		$rule = Repository::get( $id );
		$this->assertSame( '/old-page/', $rule['source'], 'Absolute same-host source stored as path.' );

		$prefix = Repository::save( array( 'source' => '/category/old', 'target' => '/topics', 'match_type' => 'prefix', 'status_code' => 308 ) );
		$this->assertIsInt( $prefix );

		$m = Matcher::match( Repository::candidates( '/old-page' ), '/old-page' );
		$this->assertSame( '/new-page', $m['target'] );
		$m = Matcher::match( Repository::candidates( '/category/old/sub' ), '/category/old/sub' );
		$this->assertSame( 308, $m['status'] );

		Repository::hit( $id );
		$this->assertSame( '1', (string) Repository::get( $id )['hits'] );
	}

	public function test_invalid_and_duplicate_rules_rejected() {
		$this->assertInstanceOf( \WP_Error::class, Repository::save( array( 'source' => '/a', 'target' => 'javascript:alert(1)' ) ) );
		$this->assertInstanceOf( \WP_Error::class, Repository::save( array( 'source' => '/a', 'target' => '/a' ) ) );
		$this->assertIsInt( Repository::save( array( 'source' => '/dup', 'target' => '/x' ) ) );
		$this->assertInstanceOf( \WP_Error::class, Repository::save( array( 'source' => '/dup', 'target' => '/y' ) ) );
	}

	public function test_csv_roundtrip_neutralises_formulas() {
		Repository::save( array( 'source' => '/csv-a', 'target' => '/csv-b', 'note' => '=HYPERLINK("x")' ) );
		$csv = Repository::export_csv();
		$this->assertStringContainsString( "'=HYPERLINK", $csv );
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Installer::table( 'redirects' ) );
		$result = Repository::import_csv( $csv . "/bad,javascript:x,301,exact,ignore,1,\n" );
		$this->assertSame( 1, $result['imported'] );
		$this->assertSame( 1, $result['skipped'] );
		$rows = Repository::all();
		$this->assertSame( '=HYPERLINK("x")', $rows[0]['note'] );
	}

	public function test_404_upsert_counts_hits() {
		NotFoundMonitor::record( '/missing-page', 'https://ref.example/', 'UA' );
		NotFoundMonitor::record( '/missing-page', '', 'UA2' );
		$r = NotFoundMonitor::query();
		$this->assertSame( 1, $r['total'] );
		$this->assertSame( '2', (string) $r['items'][0]['hits'] );
		$this->assertSame( 'https://ref.example/', $r['items'][0]['referrer'], 'Empty referrer does not overwrite.' );
	}

	public function test_audit_reports_and_resolves_issues() {
		$id = $this->post( array( 'post_title' => 'Thin', 'post_content' => '<p>Too short.</p><img src="x.jpg">' ) );
		$result = ( new Auditor( advercio_seo()->settings() ) )->run();
		$this->assertGreaterThan( 0, $result['issues'] );
		$types = array_column( Issues::query( array( 'per_page' => 500 ) )['items'], 'issue_type' );
		$this->assertContains( 'thin_content', $types );
		$this->assertContains( 'missing_alt', $types );
		$this->assertContains( 'https', $types, 'Test site runs on http.' );

		wp_update_post( array( 'ID' => $id, 'post_content' => str_repeat( '<p>Plenty of meaningful words in this paragraph. </p>', 30 ) . '<img src="x.jpg" alt="A chart">' ) );
		sleep( 1 ); // last_checked has second precision.
		$second = ( new Auditor( advercio_seo()->settings() ) )->run();
		$this->assertGreaterThan( 0, $second['resolved'] );
		$open = Issues::query( array( 'per_page' => 500 ) )['items'];
		$open_for_post = array_filter(
			$open,
			function ( $i ) use ( $id ) {
				return (int) $i['object_id'] === $id && in_array( $i['issue_type'], array( 'thin_content', 'missing_alt' ), true );
			}
		);
		$this->assertSame( array(), array_values( $open_for_post ) );
	}
}
