<?php
namespace Advercio\SEO\Tests\Compat;

use Advercio\SEO\Core\Conflicts;
use Advercio\SEO\Core\Installer;
use Advercio\SEO\Meta\Meta;
use Advercio\SEO\Migration\Migrator;
use Advercio\SEO\Redirects\Repository;
use Advercio\SEO\Tests\Integration\IntegrationTestCase;

/**
 * Runs against real Yoast SEO and/or Rank Math installed by bin/install-compat-plugins.sh.
 * Each test skips itself when its plugin is not active.
 */
class RealPluginsTest extends IntegrationTestCase {

	protected function tearDown(): void {
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Installer::table( 'migration' ) );
		$wpdb->query( 'DELETE FROM ' . Installer::table( 'redirects' ) );
		Repository::flush();
		delete_option( Migrator::RUNS_OPTION );
		parent::tearDown();
	}

	private function need_yoast() {
		if ( ! defined( 'WPSEO_VERSION' ) || ! class_exists( 'WPSEO_Meta' ) ) {
			$this->markTestSkipped( 'Yoast SEO is not active.' );
		}
	}

	private function need_rank_math() {
		if ( ! class_exists( 'RankMath', false ) ) {
			$this->markTestSkipped( 'Rank Math is not active.' );
		}
	}

	private function finish( $source ) {
		$run = Migrator::start( $source );
		$this->assertIsString( $run, is_wp_error( $run ) ? $run->get_error_message() : '' );
		$state = Migrator::run_all( $run, 50 );
		$this->assertSame( 'completed', $state['status'] );
		return array( $run, $state );
	}

	public function test_yoast_is_detected_and_advercio_output_pauses() {
		$this->need_yoast();
		$this->assertContains( 'Yoast SEO', Conflicts::active() );
		$this->assertFalse( Conflicts::should_output( advercio_seo()->settings() ) );
		$id = $this->post( array( 'post_title' => 'Coexistence' ) );
		$this->go_to( get_permalink( $id ) );
		$head = $this->head();
		$this->assertStringNotContainsString( '<!-- Advercio SEO', $head );
		$this->assertLessThanOrEqual( 1, substr_count( $head, 'rel="canonical"' ), 'No duplicate canonical tags.' );
		$this->assertLessThanOrEqual( 1, substr_count( $head, 'application/ld+json' ), 'No duplicate schema blocks from Advercio.' );
	}

	public function test_migration_from_real_yoast_data() {
		$this->need_yoast();
		$id = $this->post( array( 'post_title' => 'चुनाव परिणाम' ) );
		\WPSEO_Meta::set_value( 'title', '%%title%% %%sep%% %%sitename%%', $id );
		\WPSEO_Meta::set_value( 'metadesc', 'Yoast में लिखा विवरण', $id );
		\WPSEO_Meta::set_value( 'focuskw', 'चुनाव परिणाम', $id );
		\WPSEO_Meta::set_value( 'meta-robots-noindex', '1', $id );
		\WPSEO_Meta::set_value( 'canonical', 'https://example.org/original/', $id );

		$term = wp_insert_term( 'Elections ' . wp_generate_password( 4, false ), 'category' );
		\WPSEO_Taxonomy_Meta::set_value( $term['term_id'], 'category', 'wpseo_desc', 'Election coverage' );

		$preview = Migrator::preview( Migrator::source( 'yoast' ) );
		$this->assertGreaterThanOrEqual( 1, $preview['posts'] );
		$this->assertSame( '', Meta::post( $id, 'description' ), 'Preview writes nothing.' );

		list( $run ) = $this->finish( 'yoast' );
		$this->assertSame( '%title% %sep% %sitename%', Meta::post( $id, 'title' ) );
		$this->assertSame( 'Yoast में लिखा विवरण', Meta::post( $id, 'description' ) );
		$this->assertSame( 'चुनाव परिणाम', Meta::post( $id, 'focus_keyword' ) );
		$this->assertSame( 'noindex', Meta::post( $id, 'robots_index' ) );
		$this->assertSame( 'https://example.org/original/', Meta::post( $id, 'canonical' ) );
		$this->assertSame( 'Election coverage', Meta::term( $term['term_id'], 'description' ) );
		$this->assertSame( 'Yoast में लिखा विवरण', \WPSEO_Meta::get_value( 'metadesc', $id ), 'Yoast data untouched.' );

		$verify = Migrator::verify( $run );
		$this->assertSame( $verify['total'], $verify['intact'] );
		Migrator::rollback( $run );
		$this->assertSame( '', Meta::post( $id, 'description' ) );
		wp_delete_term( $term['term_id'], 'category' );
	}

	public function test_rank_math_is_detected_and_advercio_output_pauses() {
		$this->need_rank_math();
		$this->assertContains( 'Rank Math', Conflicts::active() );
		$id = $this->post( array( 'post_title' => 'Coexistence RM' ) );
		$this->go_to( get_permalink( $id ) );
		$head = $this->head();
		$this->assertStringNotContainsString( '<!-- Advercio SEO', $head );
		$this->assertLessThanOrEqual( 1, substr_count( $head, 'rel="canonical"' ) );
	}

	public function test_migration_from_real_rank_math_install() {
		global $wpdb;
		$this->need_rank_math();
		$id = $this->post( array( 'post_title' => 'RM real' ) );
		update_post_meta( $id, 'rank_math_title', '%title% %sep% %sitename%' );
		update_post_meta( $id, 'rank_math_description', 'Rank Math description' );
		update_post_meta( $id, 'rank_math_focus_keyword', 'budget 2026,tax slabs' );
		update_post_meta( $id, 'rank_math_robots', array( 'noindex' ) );

		$table = $wpdb->prefix . 'rank_math_redirections';
		$has   = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table;
		if ( $has ) {
			$now = current_time( 'mysql' );
			$wpdb->insert(
				$table,
				array(
					'sources'     => serialize( array( array( 'pattern' => 'old-rank-math', 'comparison' => 'exact' ) ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Rank Math's own storage format.
					'url_to'      => home_url( '/new-rank-math/' ),
					'header_code' => 301,
					'hits'        => 0,
					'status'      => 'active',
					'created'     => $now,
					'updated'     => $now,
				)
			);
			$this->assertSame( '', $wpdb->last_error, 'Row matches the real Rank Math table schema.' );
		}

		list( , $state ) = $this->finish( 'rankmath' );
		$this->assertSame( 'Rank Math description', Meta::post( $id, 'description' ) );
		$this->assertSame( 'budget 2026', Meta::post( $id, 'focus_keyword' ) );
		$this->assertSame( 'tax slabs', Meta::post( $id, 'related_keywords' ) );
		$this->assertSame( 'noindex', Meta::post( $id, 'robots_index' ) );
		if ( $has ) {
			$this->assertSame( 1, $state['counts']['redirects'] );
			$wpdb->query( "DELETE FROM {$table} WHERE url_to LIKE '%new-rank-math%'" );
		} else {
			$this->addWarning( 'Rank Math did not create its redirections table on activation; redirect import not exercised.' );
		}
	}
}
