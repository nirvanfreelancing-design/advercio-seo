<?php
namespace Advercio\SEO\Tests\Integration;

use Advercio\SEO\Core\Installer;
use Advercio\SEO\Meta\Meta;
use Advercio\SEO\Migration\Migrator;
use Advercio\SEO\Redirects\Repository;

class MigrationTest extends IntegrationTestCase {

	/** @var int[] */
	private $terms = array();

	protected function tearDown(): void {
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Installer::table( 'migration' ) );
		$wpdb->query( 'DELETE FROM ' . Installer::table( 'redirects' ) );
		Repository::flush();
		delete_option( Migrator::RUNS_OPTION );
		delete_option( 'wpseo_taxonomy_meta' );
		delete_option( 'wpseo-premium-redirects-base' );
		foreach ( $this->terms as $id ) {
			wp_delete_term( $id, 'category' );
		}
		parent::tearDown();
	}

	private function yoast_post( array $meta, array $advercio = array() ) {
		$id = $this->post( array( 'post_title' => 'Yoast post' ), $advercio );
		foreach ( $meta as $k => $v ) {
			update_post_meta( $id, '_yoast_wpseo_' . $k, $v );
		}
		return $id;
	}

	public function test_yoast_preview_writes_nothing() {
		$before = Migrator::preview( Migrator::source( 'yoast' ) );
		$id     = $this->yoast_post( array( 'title' => '%%title%% %%sep%% %%sitename%%', 'metadesc' => 'Yoast description' ) );
		$p      = Migrator::preview( Migrator::source( 'yoast' ) );
		$this->assertSame( $before['posts'] + 1, $p['posts'] );
		$this->assertSame( '', Meta::post( $id, 'description' ), 'Dry run must not write.' );
	}

	public function test_yoast_migration_verify_and_rollback() {
		$a = $this->yoast_post(
			array(
				'title'                    => '%%title%% %%sep%% %%sitename%%',
				'metadesc'                 => 'हिंदी विवरण',
				'focuskw'                  => 'चुनाव',
				'meta-robots-noindex'      => '1',
				'meta-robots-nofollow'     => '1',
				'canonical'                => 'https://example.org/canonical/',
				'schema_article_type'      => 'NewsArticle',
			)
		);
		// Existing Advercio value must be kept (no overwrite).
		$b = $this->yoast_post( array( 'metadesc' => 'From Yoast' ), array( 'description' => 'Already set' ) );

		$term = wp_insert_term( 'Politics ' . wp_generate_password( 4, false ), 'category' );
		$this->terms[] = $term['term_id'];
		update_option( 'wpseo_taxonomy_meta', array( 'category' => array( $term['term_id'] => array( 'wpseo_desc' => 'Category desc', 'wpseo_noindex' => 'noindex' ) ) ) );
		update_option(
			'wpseo-premium-redirects-base',
			array(
				array( 'origin' => 'old-yoast', 'url' => '/new-yoast', 'type' => 301, 'format' => 'plain' ),
				array( 'origin' => '', 'url' => '/bad', 'type' => 301, 'format' => 'plain' ),
			)
		);

		$run   = Migrator::start( 'yoast' );
		$this->assertIsString( $run );
		$state = Migrator::run_all( $run, 1 );
		$this->assertSame( 'completed', $state['status'] );

		$this->assertSame( '%title% %sep% %sitename%', Meta::post( $a, 'title' ) );
		$this->assertSame( 'हिंदी विवरण', Meta::post( $a, 'description' ) );
		$this->assertSame( 'चुनाव', Meta::post( $a, 'focus_keyword' ) );
		$this->assertSame( 'noindex', Meta::post( $a, 'robots_index' ) );
		$this->assertSame( 'nofollow', Meta::post( $a, 'robots_follow' ) );
		$this->assertSame( 'NewsArticle', Meta::post( $a, 'schema_type' ) );
		$this->assertSame( 'Already set', Meta::post( $b, 'description' ) );
		$this->assertSame( 1, $state['counts']['skipped_existing'] );
		$this->assertSame( 'Category desc', Meta::term( $term['term_id'], 'description' ) );
		$this->assertSame( 'noindex', Meta::term( $term['term_id'], 'robots_index' ) );
		$this->assertSame( 1, $state['counts']['redirects'] );
		$this->assertSame( '%%title%% %%sep%% %%sitename%%', get_post_meta( $a, '_yoast_wpseo_title', true ), 'Source data untouched.' );

		$verify = Migrator::verify( $run );
		$this->assertSame( $verify['total'], $verify['intact'] );
		$this->assertGreaterThan( 8, $verify['total'] );

		// Edit after migration: rollback must keep it.
		update_post_meta( $a, Meta::PREFIX . 'focus_keyword', 'edited later' );
		$res = Migrator::rollback( $run );
		$this->assertSame( 1, $res['skipped'] );
		$this->assertSame( 'edited later', Meta::post( $a, 'focus_keyword' ) );
		$this->assertSame( '', Meta::post( $a, 'description' ) );
		$this->assertFalse( metadata_exists( 'post', $a, Meta::PREFIX . 'title' ) );
		$this->assertSame( 'Already set', Meta::post( $b, 'description' ) );
		$this->assertSame( '', Meta::term( $term['term_id'], 'description' ) );
		$this->assertSame( 0, Repository::query( array( 'per_page' => 1 ) )['total'] );
		$this->assertInstanceOf( \WP_Error::class, Migrator::rollback( $run ), 'Second rollback refused.' );
	}

	public function test_overwrite_option_and_journal_restores_old_value() {
		$id  = $this->yoast_post( array( 'metadesc' => 'New from Yoast' ), array( 'description' => 'Old Advercio' ) );
		$run = Migrator::start( 'yoast', array( 'overwrite' => true, 'terms' => false, 'redirects' => false ) );
		Migrator::run_all( $run );
		$this->assertSame( 'New from Yoast', Meta::post( $id, 'description' ) );
		Migrator::rollback( $run );
		$this->assertSame( 'Old Advercio', Meta::post( $id, 'description' ) );
	}

	public function test_rank_math_migration() {
		$id = $this->post( array( 'post_title' => 'RM post' ) );
		update_post_meta( $id, 'rank_math_title', '%title% %sep% %sitename%' );
		update_post_meta( $id, 'rank_math_description', 'RM description' );
		update_post_meta( $id, 'rank_math_focus_keyword', 'main kw,second,third' );
		update_post_meta( $id, 'rank_math_robots', array( 'noindex', 'nofollow' ) );
		update_post_meta( $id, 'rank_math_rich_snippet', 'article' );
		update_post_meta( $id, 'rank_math_snippet_article_type', 'BlogPosting' );
		update_post_meta( $id, 'rank_math_facebook_image', 'https://example.org/img.jpg' );

		$run = Migrator::start( 'rankmath', array( 'redirects' => false ) );
		$this->assertInstanceOf( \WP_Error::class, Migrator::start( 'yoast' ), 'Only one running migration.' );
		$state = Migrator::run_all( $run );
		$this->assertSame( 'completed', $state['status'] );
		$this->assertSame( 'main kw', Meta::post( $id, 'focus_keyword' ) );
		$this->assertSame( 'second, third', Meta::post( $id, 'related_keywords' ) );
		$this->assertSame( 'noindex', Meta::post( $id, 'robots_index' ) );
		$this->assertSame( 'BlogPosting', Meta::post( $id, 'schema_type' ) );
		$this->assertSame( 'https://example.org/img.jpg', Meta::post( $id, 'og_image' ) );

		// The imported title template renders on the frontend.
		$this->go_to( get_permalink( $id ) );
		$head = $this->head();
		$this->assertStringStartsWith( 'RM post', wp_get_document_title() );
		$this->assertStringContainsString( 'noindex', $head );
	}

	public function test_backup_contains_advercio_meta() {
		$id     = $this->post( array(), array( 'description' => 'Backed up' ) );
		$backup = Migrator::backup();
		$this->assertSame( 'advercio-seo', $backup['plugin'] );
		$found = array_filter(
			$backup['post_meta'],
			static function ( $row ) use ( $id ) {
				return (int) $row['post_id'] === $id && '_advercio_seo_description' === $row['meta_key'];
			}
		);
		$this->assertCount( 1, $found );
	}
}
