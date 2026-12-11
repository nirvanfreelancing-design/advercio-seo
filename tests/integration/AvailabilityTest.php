<?php
namespace Advercio\SEO\Tests\Integration;

use Advercio\SEO\Core\Installer;
use Advercio\SEO\Monitor\Auditor;
use Advercio\SEO\Monitor\Availability;
use Advercio\SEO\Monitor\Issues;

/**
 * Availability monitor against a fake site (pre_http_request), issue history and the
 * Phase 7 audit checks.
 */
class AvailabilityTest extends IntegrationTestCase {

	/** @var array<string, array{0:int,1:string,2?:array<string,string>}|\WP_Error> */
	private $site = array();

	/** @var string[] */
	private $calls = array();

	/** @var string */
	private $permalinks = '';

	protected function setUp(): void {
		parent::setUp();
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Installer::table( 'issues' ) ); // phpcs:ignore
		$wpdb->query( 'DELETE FROM ' . Installer::table( 'issue_events' ) ); // phpcs:ignore
		delete_option( Availability::OPTION );
		$this->permalinks = (string) get_option( 'permalink_structure' );
		update_option( 'permalink_structure', '/%postname%/' );
		update_option( 'blog_public', '1' );
		$this->calls = array();
		$this->site  = array(
			home_url( '/robots.txt' )        => array( 200, "User-agent: *\nDisallow: /wp-admin/\n\nSitemap: " . home_url( '/sitemap_index.xml' ) . "\n" ),
			home_url( '/sitemap_index.xml' ) => array( 200, $this->index( array( home_url( '/sitemap-pt-post-1.xml' ), home_url( '/sitemap-pt-page-1.xml' ) ) ) ),
			home_url( '/sitemap-pt-post-1.xml' ) => array( 200, $this->urlset( 3 ) ),
			home_url( '/sitemap-pt-page-1.xml' ) => array( 200, $this->urlset( 1 ) ),
			home_url( '/' )                  => array( 200, $this->page( home_url( '/' ) ) ),
		);
		add_filter( 'pre_http_request', array( $this, 'fake' ), 10, 3 );
	}

	protected function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'fake' ), 10 );
		remove_all_filters( 'advercio_seo_availability_max_requests' );
		update_option( 'permalink_structure', $this->permalinks );
		delete_option( Availability::OPTION );
		parent::tearDown();
	}

	public function fake( $pre, $args, $url ) {
		$this->calls[] = $url;
		if ( ! isset( $this->site[ $url ] ) ) {
			return array( 'headers' => array(), 'body' => 'Not found', 'response' => array( 'code' => 404, 'message' => '' ), 'cookies' => array() );
		}
		$r = $this->site[ $url ];
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		return array( 'headers' => isset( $r[2] ) ? $r[2] : array(), 'body' => $r[1], 'response' => array( 'code' => $r[0], 'message' => '' ), 'cookies' => array() );
	}

	private function index( array $locs ) {
		$out = '<?xml version="1.0" encoding="UTF-8"?><sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
		foreach ( $locs as $l ) {
			$out .= '<sitemap><loc>' . esc_url( $l ) . '</loc></sitemap>';
		}
		return $out . '</sitemapindex>';
	}

	private function urlset( $n ) {
		$out = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
		for ( $i = 0; $i < $n; $i++ ) {
			$out .= '<url><loc>' . esc_url( home_url( '/p' . $i . '/' ) ) . '</loc></url>';
		}
		return $out . '</urlset>';
	}

	private function page( $canonical, $robots = 'index, follow' ) {
		return '<!doctype html><html><head><title>T</title><meta name="robots" content="' . $robots . '"><link rel="canonical" href="' . $canonical . '"></head><body><h1>T</h1></body></html>';
	}

	private function monitor() {
		return new Availability( advercio_seo()->settings() );
	}

	private function open_types( $url = null ) {
		$out = array();
		foreach ( Issues::query( array( 'per_page' => 500 ) )['items'] as $i ) {
			if ( null === $url || $i['url'] === $url ) {
				$out[] = $i['issue_type'];
			}
		}
		sort( $out );
		return $out;
	}

	public function test_healthy_site_has_no_findings_and_results_are_cached() {
		$r = $this->monitor()->run();
		$this->assertSame( 0, $r['issues'] );
		$this->assertSame( 5, $r['checked'] );
		$this->assertSame( array(), $this->open_types() );
		$state = Availability::state();
		$this->assertTrue( $state['results'][ home_url( '/' ) ]['ok'] );
		$this->assertSame( 3, $state['results'][ home_url( '/sitemap-pt-post-1.xml' ) ]['entries'] );
		$this->assertSame( 200, $state['results'][ home_url( '/robots.txt' ) ]['status'] );
		foreach ( $this->calls as $url ) {
			$this->assertStringStartsWith( home_url(), $url, 'Only own-site URLs are requested.' );
		}
	}

	public function test_outage_is_retried_reported_after_two_runs_and_resolved_with_history() {
		$home               = home_url( '/' );
		$this->site[ $home ] = array( 503, 'Down' );

		$this->monitor()->run();
		$this->assertSame( 2, count( array_keys( $this->calls, $home, true ) ), '5xx is retried once.' );
		$this->assertNotContains( 'page_unavailable', $this->open_types(), 'One failed run is not reported.' );
		$this->assertTrue( Availability::state()['results'][ $home ]['ok'] === false );

		$this->monitor()->run();
		$items = Issues::query( array( 'per_page' => 500 ) )['items'];
		$issue = array_values( wp_list_filter( $items, array( 'issue_type' => 'page_unavailable' ) ) );
		$this->assertCount( 1, $issue );
		$this->assertSame( 'critical', $issue[0]['severity'], 'Homepage down is critical.' );
		$this->assertSame( 'url', $issue[0]['object_type'] );
		$this->assertSame( $home, $issue[0]['url'] );
		$this->assertSame( 'measured', $issue[0]['source'] );

		$this->site[ $home ] = array( 200, $this->page( $home ) );
		$r                   = $this->monitor()->run();
		$this->assertSame( 1, $r['resolved'] );
		$this->assertNotContains( 'page_unavailable', $this->open_types() );
		$history = Issues::history( array( (int) $issue[0]['id'] ) );
		$this->assertSame( array( 'opened', 'resolved' ), wp_list_pluck( $history[ (int) $issue[0]['id'] ], 'event' ) );

		// Down again for two runs: the same issue re-opens.
		$this->site[ $home ] = new \WP_Error( 'http_request_failed', 'cURL error 28: timed out' );
		$this->site[ home_url( '/robots.txt' ) ][0] = 200; // Others still answer, so this is not a loopback failure.
		$this->monitor()->run();
		$this->monitor()->run();
		$history = Issues::history( array( (int) $issue[0]['id'] ) );
		$this->assertSame( array( 'opened', 'resolved', 'reopened' ), wp_list_pluck( $history[ (int) $issue[0]['id'] ], 'event' ) );
	}

	public function test_robots_blocking_everything_and_missing_sitemap_line() {
		$this->site[ home_url( '/robots.txt' ) ] = array( 200, "User-agent: *\nDisallow: /\n" );
		$this->monitor()->run();
		$this->assertSame( array( 'robots_blocks_all', 'robots_no_sitemap' ), $this->open_types( home_url( '/robots.txt' ) ) );

		update_option( 'blog_public', '0' );
		$this->monitor()->run();
		$this->assertSame( array( 'robots_no_sitemap' ), $this->open_types( home_url( '/robots.txt' ) ), 'A deliberately hidden site is not flagged (site_noindex covers it).' );
		update_option( 'blog_public', '1' );
	}

	public function test_invalid_sitemap_and_removed_child_are_resolved() {
		$bad                    = home_url( '/sitemap-pt-page-1.xml' );
		$this->site[ $bad ]     = array( 200, '<br /><b>Warning</b>: something<?xml version="1.0"?>' );
		$this->monitor()->run();
		$this->assertSame( array( 'sitemap_invalid' ), $this->open_types( $bad ) );

		// The child disappears from the index: its issue is resolved and its result forgotten.
		$this->site[ home_url( '/sitemap_index.xml' ) ] = array( 200, $this->index( array( home_url( '/sitemap-pt-post-1.xml' ) ) ) );
		$this->monitor()->run();
		$this->assertSame( array(), $this->open_types( $bad ) );
		$this->assertArrayNotHasKey( $bad, Availability::state()['results'] );
	}

	public function test_important_urls_rotation_cap_and_checks() {
		$a = home_url( '/about/' );
		$b = home_url( '/contact/' );
		$c = home_url( '/pricing/' );
		$this->site[ $a ] = array( 200, $this->page( $a, 'noindex, follow' ) );
		$this->site[ $b ] = array( 200, $this->page( home_url( '/other/' ) ) );
		$this->site[ $c ] = array( 301, '', array( 'location' => home_url( '/plans/' ) ) );
		$this->settings( array( 'monitor_urls' => "$a\nhttps://evil.example/x\n$b\n$a\n$c" ) );
		$this->assertSame( array( $a, $b, $c ), Availability::important_urls( advercio_seo()->settings()->get( 'monitor_urls' ) ) );

		add_filter(
			'advercio_seo_availability_max_requests',
			function () {
				return 7; // robots, index, home, 2 children, then 2 important URLs.
			}
		);
		$r = $this->monitor()->run();
		$this->assertSame( 7, $r['requests'] );
		$this->assertNotContains( 'https://evil.example/x', $this->calls );
		$this->assertSame( array( 'page_noindex' ), $this->open_types( $a ) );
		$this->assertSame( array( 'page_canonical_elsewhere' ), $this->open_types( $b ) );
		$this->assertArrayNotHasKey( $c, Availability::state()['results'] );

		$this->calls = array();
		$this->monitor()->run();
		$this->assertContains( $c, $this->calls, 'Rotation continues with the next important URL.' );
		$this->assertSame( array( 'page_redirects' ), $this->open_types( $c ) );

		// Removing a URL from the list resolves its issues.
		$this->settings( array( 'monitor_urls' => $b ) );
		$this->monitor()->run();
		$this->assertSame( array(), $this->open_types( $a ) );
		$this->assertSame( array(), $this->open_types( $c ) );
		$this->assertSame( array( 'page_canonical_elsewhere' ), $this->open_types( $b ) );
	}

	public function test_duplicate_head_tags_from_the_theme_are_reported_and_resolved() {
		$home = home_url( '/' );
		$this->site[ $home ] = array( 200, '<!doctype html><html><head><title>Ours</title><title>Theme</title><meta name="description" content="A"><meta name="description" content="B"><link rel="canonical" href="' . $home . '"></head><body><svg><title>icon</title></svg></body></html>' );
		$this->monitor()->run();
		$this->assertSame( array( 'page_duplicate_tags' ), $this->open_types( $home ) );
		$issue = Issues::query( array( 'per_page' => 50 ) )['items'][0];
		$this->assertStringContainsString( '<title> × 2', $issue['message'] );
		$this->assertStringContainsString( 'meta description × 2', $issue['message'] );

		$this->site[ $home ] = array( 200, $this->page( $home ) );
		$this->monitor()->run();
		$this->assertSame( array(), $this->open_types( $home ), 'Fixed theme output resolves the issue.' );
	}

	public function test_loopback_failure_reports_one_warning_and_keeps_url_issues() {
		foreach ( array_keys( $this->site ) as $url ) {
			$this->site[ $url ] = new \WP_Error( 'http_request_failed', 'cURL error 7: connection refused' );
		}
		$this->monitor()->run();
		$this->monitor()->run();
		$this->assertSame( array( 'monitor_loopback' ), $this->open_types() );
		$this->assertTrue( Availability::state()['loopback_failed'] );
	}

	public function test_scheduled_run_respects_setting() {
		$this->settings( array( 'availability_enabled' => false ) );
		$this->monitor()->run_scheduled();
		$this->assertSame( array(), $this->calls );
	}

	public function test_manual_status_changes_are_recorded_with_user() {
		$admin = $this->user( 'administrator' );
		wp_set_current_user( $admin );
		Issues::report( array( 'type' => 'tagline', 'severity' => 'notice', 'message' => 'm' ) );
		$id = (int) Issues::query()['items'][0]['id'];
		Issues::set_status( $id, 'ignored' );
		Issues::set_status( $id, 'ignored' ); // No duplicate event.
		Issues::set_status( $id, 'open' );
		$events = Issues::history( array( $id ) )[ $id ];
		$this->assertSame( array( 'opened', 'ignored', 'reopened' ), wp_list_pluck( $events, 'event' ) );
		$this->assertSame( 0, $events[0]['user_id'] );
		$this->assertSame( $admin, $events[1]['user_id'] );
		wp_delete_user( $admin );
	}

	public function test_audit_reports_duplicate_descriptions_and_canonical_problems() {
		$one   = $this->post( array( 'post_title' => 'Dup A' ), array( 'description' => 'The same summary.' ) );
		$two   = $this->post( array( 'post_title' => 'Dup B' ), array( 'description' => 'The same summary.' ) );
		$draft = $this->post( array( 'post_title' => 'Draft target', 'post_status' => 'draft', 'post_name' => 'draft-target' ) );
		$bad   = $this->post( array( 'post_title' => 'Canon bad' ), array( 'canonical' => home_url( '/?p=' . $draft ) ) );
		$cross = $this->post( array( 'post_title' => 'Canon cross' ), array( 'canonical' => 'https://syndication.example/story' ) );
		$inval = $this->post( array( 'post_title' => 'Canon invalid' ), array( 'canonical' => '/relative/path' ) );
		$self  = $this->post( array( 'post_title' => 'Canon self' ) );
		update_post_meta( $self, '_advercio_seo_canonical', get_permalink( $self ) );

		( new Auditor( advercio_seo()->settings() ) )->run();
		$by = array();
		foreach ( Issues::query( array( 'per_page' => 500 ) )['items'] as $i ) {
			$by[ (int) $i['object_id'] ][] = $i['issue_type'];
		}
		$this->assertContains( 'duplicate_description', $by[ $one ] );
		$this->assertContains( 'duplicate_description', $by[ $two ] );
		$this->assertContains( 'canonical_bad_target', $by[ $bad ] );
		$this->assertContains( 'canonical_cross_domain', $by[ $cross ] );
		$this->assertContains( 'canonical_invalid', $by[ $inval ] );
		$this->assertEmpty( array_intersect( array( 'canonical_bad_target', 'canonical_cross_domain', 'canonical_invalid' ), isset( $by[ $self ] ) ? $by[ $self ] : array() ) );
	}
}
