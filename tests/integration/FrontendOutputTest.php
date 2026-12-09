<?php
namespace Advercio\SEO\Tests\Integration;

use Advercio\SEO\Schema\Validator;

class FrontendOutputTest extends IntegrationTestCase {

	public function test_singular_head_output() {
		$id = $this->post(
			array( 'post_title' => 'दिल्ली में बारिश', 'post_content' => '<p>दिल्ली में आज तेज़ बारिश हुई। मौसम विभाग ने चेतावनी जारी की।</p>' ),
			array( 'description' => 'Custom "desc" <b>here</b>' )
		);
		$this->go_to( get_permalink( $id ) );
		$this->assertTrue( is_singular() );

		$this->assertSame( 'दिल्ली में बारिश – Advercio Test', wp_get_document_title() );
		$head = $this->head();
		$this->assertStringContainsString( '<meta name="description" content="Custom &quot;desc&quot; here" />', $head );
		$this->assertSame( 1, substr_count( $head, 'rel="canonical"' ), 'Exactly one canonical.' );
		$this->assertStringContainsString( '<link rel="canonical" href="' . get_permalink( $id ) . '" />', $head );
		$this->assertStringContainsString( 'property="og:type" content="article"', $head );
		$this->assertStringContainsString( 'max-image-preview:large', $head );
		$this->assertStringNotContainsString( 'noindex', $head );
	}

	public function test_manual_values_win_and_noindex_drops_canonical() {
		$id = $this->post( array( 'post_title' => 'Original' ), array( 'title' => 'Manual %sep% Title', 'robots_index' => 'noindex', 'robots_follow' => 'nofollow' ) );
		$this->go_to( get_permalink( $id ) );
		$this->assertSame( 'Manual – Title', wp_get_document_title() );
		$head = $this->head();
		$this->assertMatchesRegularExpression( "/<meta name='robots' content='[^']*noindex, nofollow/", $head );
		$this->assertStringNotContainsString( 'rel="canonical"', $head );
	}

	public function test_custom_canonical() {
		$id = $this->post( array(), array( 'canonical' => 'https://example.org/original-source/' ) );
		$this->go_to( get_permalink( $id ) );
		$this->assertStringContainsString( '<link rel="canonical" href="https://example.org/original-source/" />', $this->head() );
	}

	public function test_article_schema_graph_is_valid_and_connected() {
		$id    = $this->post( array( 'post_title' => 'Schema headline', 'post_content' => str_repeat( '<p>Words in the article body. </p>', 20 ) ) );
		$this->go_to( get_permalink( $id ) );
		$graph = $this->graph( $this->head() );
		$types = array_map(
			function ( $p ) {
				return is_array( $p['@type'] ) ? $p['@type'][0] : $p['@type'];
			},
			$graph
		);
		$this->assertContains( 'Organization', $types );
		$this->assertContains( 'WebSite', $types );
		$this->assertContains( 'WebPage', $types );
		$this->assertContains( 'BreadcrumbList', $types );
		$this->assertContains( 'Article', $types );
		$errors = array_filter(
			Validator::validate( $graph ),
			function ( $i ) {
				return 'error' === $i['severity'];
			}
		);
		$this->assertSame( array(), array_values( $errors ) );
	}

	public function test_news_article_when_newsroom_enabled() {
		$this->settings( array( 'news_enabled' => true ) );
		$id = $this->post( array( 'post_title' => 'Breaking news' ) );
		$this->go_to( get_permalink( $id ) );
		$types = array_column( $this->graph( $this->head() ), '@type' );
		$this->assertContains( 'NewsArticle', $types );
		$this->assertNotContains( 'Article', $types );
	}

	public function test_per_post_schema_override_none() {
		$id = $this->post( array(), array( 'schema_type' => 'none' ) );
		$this->go_to( get_permalink( $id ) );
		$this->assertNotContains( 'Article', array_column( $this->graph( $this->head() ), '@type' ) );
	}

	public function test_search_is_noindex_and_has_no_canonical() {
		$this->go_to( home_url( '/?s=test' ) );
		$this->assertTrue( is_search() );
		$head = $this->head();
		$this->assertStringContainsString( 'noindex', $head );
		$this->assertStringNotContainsString( 'rel="canonical"', $head );
	}

	public function test_conflicting_plugin_pauses_output() {
		$filter = function () {
			return array( 'Other SEO' );
		};
		add_filter( 'advercio_seo_conflicting_plugins', $filter );
		$this->assertFalse( \Advercio\SEO\Core\Conflicts::should_output( advercio_seo()->settings() ) );
		$this->settings( array( 'force_output' => true ) );
		$this->assertTrue( \Advercio\SEO\Core\Conflicts::should_output( advercio_seo()->settings() ) );
		remove_filter( 'advercio_seo_conflicting_plugins', $filter );
	}

	public function test_breadcrumbs_render_escaped() {
		$cat = wp_insert_term( 'Desh "Videsh"', 'category' );
		$id  = $this->post( array( 'post_title' => 'Story', 'post_category' => array( $cat['term_id'] ) ) );
		$this->go_to( get_permalink( $id ) );
		$html = advercio_seo_breadcrumbs( false );
		$this->assertStringContainsString( 'aria-label="Breadcrumb"', $html );
		$this->assertStringContainsString( 'Desh &quot;Videsh&quot;', $html );
		$this->assertStringContainsString( 'aria-current="page">Story', $html );
		wp_delete_term( $cat['term_id'], 'category' );
	}

	public function test_robots_txt_includes_sitemap_and_clean_custom_rules() {
		$this->settings( array( 'robots_txt_custom' => "Disallow: /tmp/\n<script>x</script>", 'news_enabled' => true ) );
		$out = apply_filters( 'robots_txt', "User-agent: *\nDisallow: /wp-admin/\n", true );
		$this->assertStringContainsString( 'Sitemap: http://example.org/sitemap_index.xml', $out );
		$this->assertStringContainsString( 'Sitemap: http://example.org/news-sitemap.xml', $out );
		$this->assertStringContainsString( 'Disallow: /tmp/', $out );
		$this->assertStringNotContainsString( '<script>', $out );
		$this->assertSame( "private\n", apply_filters( 'robots_txt', "private\n", false ), 'Private sites untouched.' );
	}
}
