<?php
namespace Advercio\SEO\Tests\Integration;

use Advercio\SEO\Core\Installer;
use Advercio\SEO\Links\LinkMonitor;

class LinksTest extends IntegrationTestCase {

	/** @var array<int, mixed> */
	private $responses = array();

	protected function setUp(): void {
		parent::setUp();
		$this->responses = array();
		add_filter( 'pre_http_request', array( $this, 'fake_http' ), 10, 3 );
	}

	protected function tearDown(): void {
		global $wpdb;
		remove_filter( 'pre_http_request', array( $this, 'fake_http' ), 10 );
		$wpdb->query( 'DELETE FROM ' . Installer::table( 'links' ) );
		delete_option( LinkMonitor::STATE );
		parent::tearDown();
	}

	public function fake_http( $pre, $args, $url ) {
		$this->responses[] = array( $args['method'], $url );
		if ( false !== strpos( $url, 'dead.example' ) ) {
			return array( 'headers' => array(), 'body' => '', 'response' => array( 'code' => 404, 'message' => 'Not Found' ), 'cookies' => array() );
		}
		if ( false !== strpos( $url, 'nohead.example' ) && 'HEAD' === $args['method'] ) {
			return array( 'headers' => array(), 'body' => '', 'response' => array( 'code' => 405, 'message' => 'Method Not Allowed' ), 'cookies' => array() );
		}
		return array( 'headers' => array(), 'body' => '', 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array() );
	}

	public function test_index_on_save_check_and_cleanup() {
		$id = $this->post(
			array(
				'post_content' => '<p><a href="https://dead.example/page">dead</a> <a href="https://ok.example/">ok</a> <a href="https://nohead.example/x">nh</a> <a href="/internal">int</a></p>',
			)
		);
		$counts = LinkMonitor::counts();
		$this->assertSame( 4, $counts['links'], 'Links indexed on save.' );
		$this->assertSame( 0, $counts['checked'] );

		$checked = LinkMonitor::check_batch( 25, 3 );
		$this->assertSame( 4, $checked );
		$broken = LinkMonitor::broken();
		$this->assertSame( 1, $broken['total'] );
		$this->assertSame( 'https://dead.example/page', $broken['items'][0]['url'] );
		$this->assertSame( array( $id ), $broken['items'][0]['posts'] );
		$this->assertContains( array( 'GET', 'https://nohead.example/x' ), $this->responses, 'GET fallback when HEAD is not allowed.' );

		// Nothing due: no new requests.
		$this->responses = array();
		$this->assertSame( 0, LinkMonitor::check_batch() );
		$this->assertSame( array(), $this->responses );

		// Removing the link from content removes it from the index.
		wp_update_post( array( 'ID' => $id, 'post_content' => '<a href="https://ok.example/">ok</a>' ) );
		$this->assertSame( 1, LinkMonitor::counts()['links'] );
		$this->assertSame( 0, LinkMonitor::broken()['total'] );

		// Unpublishing removes all links.
		wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
		$this->assertSame( 0, LinkMonitor::counts()['links'] );
	}

	public function test_per_host_limit_and_full_index_batches() {
		$html = '';
		for ( $i = 0; $i < 5; $i++ ) {
			$html .= '<a href="https://same.example/p' . $i . '">x</a>';
		}
		$id = $this->post( array( 'post_content' => $html ) );
		$this->assertSame( 2, LinkMonitor::check_batch( 25, 2 ), 'Per-host limit respected.' );

		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Installer::table( 'links' ) );
		LinkMonitor::reset_index();
		do {
			LinkMonitor::index_batch( 1 );
		} while ( ! LinkMonitor::state()['complete'] );
		$this->assertSame( '5', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Installer::table( 'links' ) . ' WHERE post_id = %d', $id ) ) );
	}

	public function test_scanner_never_modifies_content() {
		$content = '<a href="https://dead.example/x">x</a>';
		$id      = $this->post( array( 'post_content' => $content ) );
		LinkMonitor::check_batch();
		$this->assertSame( $content, get_post( $id )->post_content );
	}
}
