<?php
namespace Advercio\SEO\Tests\Integration;

use Advercio\SEO\Sitemaps\Sitemaps;

class SitemapTest extends IntegrationTestCase {

	private function sitemaps() {
		return new Sitemaps( advercio_seo()->settings() );
	}

	public function test_index_and_post_sitemap_exclude_noindex() {
		$keep = $this->post( array( 'post_title' => 'Indexed' ) );
		$drop = $this->post( array( 'post_title' => 'Hidden' ), array( 'robots_index' => 'noindex' ) );
		$elsewhere = $this->post( array( 'post_title' => 'Canonicalised' ), array( 'canonical' => 'https://other.example/x' ) );

		$index = simplexml_load_string( $this->sitemaps()->build( 'index' ) );
		$this->assertNotFalse( $index );
		$this->assertStringContainsString( 'sitemap-pt-post-1.xml', (string) $index->asXML() );

		$xml = $this->sitemaps()->build( 'pt:post:1' );
		$this->assertNotFalse( simplexml_load_string( $xml ) );
		$this->assertStringContainsString( get_permalink( $keep ), $xml );
		$this->assertStringNotContainsString( get_permalink( $drop ), $xml );
		$this->assertStringNotContainsString( get_permalink( $elsewhere ), $xml );
	}

	public function test_unknown_or_disabled_sitemaps_return_null() {
		$this->assertNull( $this->sitemaps()->build( 'pt:nope:1' ) );
		$this->assertNull( $this->sitemaps()->build( 'garbage' ) );
		$this->assertNull( $this->sitemaps()->build( 'news' ), 'News sitemap off by default.' );
	}

	public function test_news_sitemap_contains_only_recent_articles() {
		$this->settings( array( 'news_enabled' => true, 'news_publication_name' => 'Advercio Samachar', 'news_language' => 'hi' ) );
		$recent   = $this->post( array( 'post_title' => 'ताज़ा खबर' ) );
		$old      = $this->post( array( 'post_title' => 'Old story', 'post_date' => gmdate( 'Y-m-d H:i:s', time() - 5 * DAY_IN_SECONDS ) ) );
		$excluded = $this->post( array( 'post_title' => 'Excluded' ), array( 'news_exclude' => true ) );
		$xml      = $this->sitemaps()->build( 'news' );
		$this->assertNotFalse( simplexml_load_string( $xml ) );
		$this->assertStringContainsString( get_permalink( $recent ), $xml );
		$this->assertStringContainsString( '<news:name>Advercio Samachar</news:name>', $xml );
		$this->assertStringContainsString( '<news:language>hi</news:language>', $xml );
		$this->assertStringNotContainsString( get_permalink( $old ), $xml );
		$this->assertStringNotContainsString( get_permalink( $excluded ), $xml );
	}

	public function test_core_sitemaps_disabled_and_rewrite_registered() {
		$this->assertFalse( wp_sitemaps_get_server()->sitemaps_enabled() );
		global $wp_rewrite;
		$rules = $wp_rewrite->wp_rewrite_rules();
		$this->assertArrayHasKey( '^sitemap_index\.xml$', $rules );
		$this->assertArrayHasKey( '^news-sitemap\.xml$', $rules );
	}

	public function test_cache_invalidated_on_save() {
		$s = $this->sitemaps();
		$first = $s->render( 'pt:post:1' );
		$id = $this->post( array( 'post_title' => 'Brand new after cache' ) );
		$this->assertStringContainsString( get_permalink( $id ), $s->render( 'pt:post:1' ) );
		$this->assertIsString( $first );
	}

	public function test_video_sitemap_and_schema() {
		$this->assertNull( $this->sitemaps()->build( 'video' ), 'Video SEO is off by default.' );
		$this->settings( array( 'video_seo' => true ) );
		$yt     = $this->post( array( 'post_title' => 'Budget explained', 'post_content' => '<p>Watch the budget speech.</p>' . "\n\nhttps://www.youtube.com/watch?v=abcDEF12345\n" ) );
		$vimeo  = $this->post( array( 'post_title' => 'No thumbnail', 'post_content' => '<p>Vimeo clip.</p>' . "\n\nhttps://vimeo.com/123456789\n" ) );
		$hidden = $this->post( array( 'post_title' => 'Hidden video', 'post_content' => '<p>x</p>https://youtu.be/ZZZZZZZZZZZ' ), array( 'robots_index' => 'noindex' ) );
		$plain  = $this->post( array( 'post_title' => 'Mentions youtube only' ) );

		$this->assertStringContainsString( 'video-sitemap.xml', $this->sitemaps()->build( 'index' ) );
		$xml = $this->sitemaps()->build( 'video' );
		$this->assertNotFalse( simplexml_load_string( $xml ) );
		$this->assertStringContainsString( '<loc>' . get_permalink( $yt ) . '</loc>', $xml );
		$this->assertStringContainsString( '<video:description>Watch the budget speech.</video:description>', $xml );
		$this->assertStringNotContainsString( get_permalink( $vimeo ), $xml, 'Vimeo without a featured image has no thumbnail.' );
		$this->assertStringNotContainsString( get_permalink( $hidden ), $xml );
		$this->assertStringNotContainsString( get_permalink( $plain ), $xml );

		$this->go_to( get_permalink( $yt ) );
		ob_start();
		do_action( 'wp_head' );
		$head = (string) ob_get_clean();
		preg_match( '#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', $head, $m );
		$graph  = json_decode( $m[1], true )['@graph'];
		$videos = array_values( array_filter( $graph, function ( $p ) { return 'VideoObject' === $p['@type']; } ) );
		$this->assertCount( 1, $videos );
		$this->assertSame( 'Budget explained', $videos[0]['name'] );
		$this->assertSame( 'https://www.youtube.com/embed/abcDEF12345', $videos[0]['embedUrl'] );
		$this->assertSame( array(), array_values( array_filter( \Advercio\SEO\Schema\Validator::validate( $graph ), function ( $i ) { return 'error' === $i['severity'] || 'VideoObject' === $i['type']; } ) ) );
	}
}
