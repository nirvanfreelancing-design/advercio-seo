<?php
namespace Advercio\SEO\Tests\Integration;

use Advercio\SEO\Core\Installer;
use Advercio\SEO\Intelligence\Clusters;
use Advercio\SEO\Links\InternalLinks;
use Advercio\SEO\Links\LinkMonitor;
use Advercio\SEO\Planner\Recommendations;
use Advercio\SEO\Planner\Tasks;

class GrowthTest extends IntegrationTestCase {

	protected function tearDown(): void {
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Installer::table( 'links' ) );
		$wpdb->query( 'DELETE FROM ' . Installer::table( 'tasks' ) );
		delete_option( LinkMonitor::STATE );
		delete_transient( Clusters::CACHE );
		parent::tearDown();
	}

	public function test_db_v7_upgrade_added_target_column_and_tasks_table() {
		global $wpdb;
		$this->assertSame( '7', (string) get_option( Installer::DB_OPTION ) );
		$this->assertNotFalse( $wpdb->query( 'SELECT target_id FROM ' . Installer::table( 'links' ) . ' LIMIT 1' ) );
		$this->assertNotFalse( $wpdb->query( 'SELECT id, assignee, due_date FROM ' . Installer::table( 'tasks' ) . ' LIMIT 1' ) );
	}

	public function test_internal_link_graph_orphans_and_counts() {
		$hub    = $this->post( array( 'post_title' => 'Hub' ) );
		$a      = $this->post( array( 'post_title' => 'Article A', 'post_content' => '<p>Read <a href="' . get_permalink( $hub ) . '">the hub</a> and <a href="https://other.example/">elsewhere</a>.</p>' ) );
		$b      = $this->post( array( 'post_title' => 'Article B', 'post_content' => '<p><a href="' . get_permalink( $hub ) . '#top">hub</a>, <a href="/?p=' . $a . '">A by id</a>, <a href="' . home_url( '/no-such-page/' ) . '">missing</a></p>' ) );
		$orphan = $this->post( array( 'post_title' => 'Lonely' ) );

		$this->assertSame( array( 'incoming' => 2, 'outgoing' => 0 ), InternalLinks::counts( $hub ) );
		$this->assertSame( array( 'incoming' => 1, 'outgoing' => 1 ), InternalLinks::counts( $a ) );
		$this->assertSame( array( 'incoming' => 0, 'outgoing' => 2 ), InternalLinks::counts( $b ) );

		$orphans = array_map( 'intval', array_column( InternalLinks::orphans( 1, 100 )['items'], 'id' ) );
		$this->assertContains( $orphan, $orphans );
		$this->assertContains( $b, $orphans );
		$this->assertNotContains( $hub, $orphans );
		$this->assertNotContains( $a, $orphans );

		$top = InternalLinks::most_linked( 1, 10 )['items'];
		$this->assertSame( $hub, (int) $top[0]['id'] );
		$this->assertSame( 2, (int) $top[0]['incoming'] );

		// Unpublishing a linking post removes its links.
		wp_update_post( array( 'ID' => $b, 'post_status' => 'draft' ) );
		$this->assertSame( 1, InternalLinks::counts( $hub )['incoming'] );
	}

	public function test_opportunities_and_approved_insertion() {
		$editor = $this->user( 'editor' );
		$author = $this->user( 'author' );
		$target = $this->post( array( 'post_title' => 'Monsoon forecast 2026 explained in detail for readers' ), array( 'focus_keyword' => 'monsoon forecast' ) );
		$source = $this->post( array( 'post_title' => 'Delhi rain', 'post_author' => $editor, 'post_content' => '<!-- wp:heading --><h2>Monsoon forecast</h2><!-- /wp:heading --><!-- wp:paragraph --><p>The IMD revised its monsoon forecast on Monday.</p><!-- /wp:paragraph -->' ) );
		$linked = $this->post( array( 'post_title' => 'Already linked', 'post_content' => '<p>Our <a href="' . get_permalink( $target ) . '">monsoon forecast</a> is out. The monsoon forecast changed.</p>' ) );
		$none   = $this->post( array( 'post_title' => 'Heading only', 'post_content' => '<h3>Monsoon forecast</h3><p>Nothing else.</p>' ) );

		$this->assertSame( array( 'monsoon forecast' ), InternalLinks::phrases( get_post( $target ) ), 'Long titles are not used as anchors.' );
		$opps = InternalLinks::opportunities( $target );
		$this->assertSame( array( $source ), array_column( $opps, 'source' ) );
		$this->assertSame( 'The IMD revised its [[monsoon forecast]] on Monday.', $opps[0]['context'] );

		// An author cannot edit the editor's post.
		wp_set_current_user( $author );
		$this->assertSame( 'advercio_link_forbidden', InternalLinks::apply( $source, $target, 'monsoon forecast' )->get_error_code() );

		wp_set_current_user( $editor );
		$revisions_before = count( wp_get_post_revisions( $source ) );
		$this->assertTrue( InternalLinks::apply( $source, $target, 'monsoon forecast' ) );
		$content = get_post( $source )->post_content;
		$this->assertStringContainsString( 'its <a href="' . get_permalink( $target ) . '">monsoon forecast</a> on Monday', $content );
		$this->assertStringContainsString( '<h2>Monsoon forecast</h2>', $content );
		$this->assertGreaterThan( $revisions_before, count( wp_get_post_revisions( $source ) ), 'A revision is kept for undo.' );
		$this->assertSame( 2, InternalLinks::counts( $target )['incoming'] );
		$this->assertSame( 'advercio_link_exists', InternalLinks::apply( $source, $target, 'monsoon forecast' )->get_error_code() );
		$this->assertSame( 'advercio_link_gone', InternalLinks::apply( $none, $target, 'monsoon forecast' )->get_error_code() );
		$this->assertSame( array(), InternalLinks::opportunities( $target ) );
	}

	public function test_related_posts_share_terms_and_keywords() {
		$cat   = wp_insert_term( 'Weather ' . wp_generate_password( 4, false ), 'category' )['term_id'];
		$other = wp_insert_term( 'Sports ' . wp_generate_password( 4, false ), 'category' )['term_id'];
		$post  = $this->post( array( 'post_title' => 'Delhi monsoon rain update', 'post_category' => array( $cat ) ) );
		$close = $this->post( array( 'post_title' => 'Monsoon rain in Mumbai', 'post_category' => array( $cat ) ) );
		$far   = $this->post( array( 'post_title' => 'Cricket final', 'post_category' => array( $other ) ) );
		$kw    = $this->post( array( 'post_title' => 'Monsoon health tips', 'post_category' => array( $other ) ) );
		$ids   = array_column( InternalLinks::related( $post ), 'id' );
		$this->assertSame( $close, $ids[0] );
		$this->assertContains( $kw, $ids );
		$this->assertNotContains( $far, $ids );
		wp_delete_term( $cat, 'category' );
		wp_delete_term( $other, 'category' );
	}

	public function test_tasks_follow_permissions() {
		$editor = $this->user( 'editor' );
		$author = $this->user( 'author' );
		$sub    = $this->user( 'subscriber' );
		$post   = $this->post( array( 'post_author' => $editor, 'post_title' => 'Budget' ) );

		wp_set_current_user( $editor );
		$this->assertSame( 'advercio_task_assignee', Tasks::create( array( 'type' => 'refresh', 'post_id' => $post, 'assignee' => $author ) )->get_error_code(), 'An author cannot edit an editor\'s post.' );
		$this->assertSame( 'advercio_task_assignee', Tasks::create( array( 'title' => 'x', 'assignee' => $sub ) )->get_error_code() );
		$this->assertSame( 'advercio_task_due', Tasks::create( array( 'title' => 'x', 'due_date' => '2026-02-30' ) )->get_error_code() );
		$this->assertSame( 'advercio_task_title', Tasks::create( array( 'title' => '  ' ) )->get_error_code() );

		$id   = Tasks::create( array( 'type' => 'refresh', 'post_id' => $post, 'assignee' => $editor, 'due_date' => '2026-12-14', 'note' => '<b>Check</b> figures' ) );
		$task = Tasks::get( $id );
		$this->assertSame( 'Refresh content: Budget', $task['title'] );
		$this->assertSame( 'Check figures', $task['note'] );
		$this->assertSame( 'open', $task['status'] );
		$this->assertSame( array( 'refresh:' . $post => $id ), Tasks::planned_keys() );

		$mine = Tasks::create( array( 'title' => 'Write explainer', 'type' => 'new', 'assignee' => $author ) );
		wp_set_current_user( $author );
		$this->assertTrue( Tasks::set_status( $mine, 'in_progress' ), 'The assignee can update their task.' );
		$this->assertSame( 'advercio_task_forbidden', Tasks::set_status( $id, 'done' )->get_error_code() );
		$this->assertSame( 'advercio_task_forbidden', Tasks::delete( $mine )->get_error_code() );

		wp_set_current_user( $editor );
		$this->assertTrue( Tasks::set_status( $id, 'done' ) );
		$this->assertSame( array( $mine ), array_map( 'intval', array_column( Tasks::query(), 'id' ) ) );
		$this->assertSame( array( $id ), array_map( 'intval', array_column( Tasks::query( array( 'status' => 'done' ) ), 'id' ) ) );

		$weeks = Tasks::by_week(
			array(
				array( 'due_date' => '2026-12-01', 'status' => 'open' ),
				array( 'due_date' => '2026-12-17', 'status' => 'open' ),
				array( 'due_date' => null, 'status' => 'open' ),
			),
			'2026-12-10'
		);
		$this->assertSame( array( 'overdue', '2026-12-14', 'unscheduled' ), array_keys( $weeks ) );
	}

	public function test_recommendations_and_clusters() {
		$old  = $this->post( array( 'post_title' => 'Budget 2026 tax slabs', 'post_date' => '2024-01-10 10:00:00' ), array( 'focus_keyword' => 'budget 2026', 'description' => 'd' ) );
		$new  = $this->post( array( 'post_title' => 'Budget 2026 highlights' ), array( 'focus_keyword' => 'Budget 2026', 'description' => 'd' ) );
		$bare = $this->post( array( 'post_title' => 'No description here' ) );
		global $wpdb;
		$wpdb->update( $wpdb->posts, array( 'post_modified_gmt' => '2024-01-10 10:00:00', 'post_modified' => '2024-01-10 10:00:00' ), array( 'ID' => $old ) );
		clean_post_cache( $old );
		LinkMonitor::index_batch( 500 );

		$recs  = Recommendations::build( 50 );
		$found = array();
		foreach ( $recs as $r ) {
			$found[ $r['type'] . ':' . $r['post_id'] ] = $r['priority'];
		}
		$this->assertArrayHasKey( 'consolidate:' . $old, $found );
		$this->assertArrayNotHasKey( 'consolidate:' . $new, $found, 'The newest article is kept.' );
		$this->assertArrayHasKey( 'refresh:' . $old, $found );
		$this->assertArrayHasKey( 'metadata:' . $bare, $found );
		$this->assertArrayHasKey( 'links:' . $bare, $found, 'Orphans are recommended once the index is complete.' );
		$this->assertSame( 'consolidate', $recs[0]['type'] );

		$clusters = Clusters::for_site( true );
		$budget   = array_values( array_filter( $clusters, function ( $c ) use ( $old ) { return in_array( $old, $c['posts'], true ); } ) );
		$this->assertCount( 1, $budget );
		$this->assertContains( $new, $budget[0]['posts'] );
		$this->assertSame( 'budget 2026', $budget[0]['label'] );
		$this->assertSame( 0, $budget[0]['links'] );
	}

	public function test_screens_render_for_seo_manager() {
		$admin = $this->user( 'administrator' );
		wp_set_current_user( $admin );
		$target = $this->post( array( 'post_title' => 'Target' ), array( 'focus_keyword' => 'flood relief' ) );
		$this->post( array( 'post_title' => 'Source', 'post_content' => '<p>Flood relief reached the district.</p>' ) );
		$screens = new \Advercio\SEO\Admin\GrowthScreens( advercio_seo()->settings() );
		foreach ( array( array(), array( 'view' => 'linked' ), array( 'view' => 'suggest', 'post' => $target ) ) as $get ) {
			$_GET = $get;
			ob_start();
			$screens->links();
			$html = ob_get_clean();
			$this->assertStringContainsString( 'Internal Linking', $html );
		}
		$this->assertStringContainsString( '<mark>Flood relief</mark>', $html );
		$this->assertStringContainsString( 'name="action" value="advercio_seo_link_insert"', $html );
		foreach ( array( 'plan', 'recommend', 'clusters', 'done' ) as $view ) {
			$_GET = array( 'view' => $view );
			ob_start();
			$screens->planner();
			$this->assertStringContainsString( 'Content Growth Planner', ob_get_clean() );
		}
		$_GET = array();
	}
}
