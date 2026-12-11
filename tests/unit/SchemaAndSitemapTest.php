<?php
namespace Advercio\SEO\Tests\Unit;

use Advercio\SEO\Admin\Inspector;
use Advercio\SEO\Frontend\RobotsTxt;
use Advercio\SEO\Newsroom\EditorialChecklist;
use Advercio\SEO\Schema\Validator;
use Advercio\SEO\Sitemaps\Xml;
use PHPUnit\Framework\TestCase;

class SchemaAndSitemapTest extends TestCase {

	public function test_validator_flags_missing_and_duplicate() {
		$graph = array(
			array( '@type' => 'NewsArticle', '@id' => 'x#a', 'headline' => '' , 'publisher' => array( '@id' => 'x#missing' ) ),
			array( '@type' => 'NewsArticle', '@id' => 'x#a', 'headline' => 'Ok' ),
		);
		$issues   = Validator::validate( $graph );
		$messages = implode( "\n", array_column( $issues, 'message' ) );
		$this->assertStringContainsString( 'Missing required property "headline"', $messages );
		$this->assertStringContainsString( 'Duplicate @id', $messages );
		$this->assertStringContainsString( 'Multiple NewsArticle', $messages );
		$this->assertStringContainsString( 'undefined @id x#missing', $messages );
	}

	public function test_validator_accepts_connected_graph() {
		$graph = array(
			array( '@type' => 'Organization', '@id' => 's#publisher', 'name' => 'Pub', 'url' => 'https://s', 'logo' => array( '@type' => 'ImageObject', 'url' => 'https://s/l.png' ) ),
			array( '@type' => 'Article', '@id' => 's#article', 'headline' => 'H', 'image' => 'i', 'datePublished' => 'd', 'dateModified' => 'd', 'author' => array( 'name' => 'A' ), 'publisher' => array( '@id' => 's#publisher' ) ),
		);
		$this->assertSame( array(), Validator::validate( $graph ) );
	}

	public function test_xml_urlset_is_well_formed_and_escaped() {
		$xml = Xml::urlset(
			array(
				array( 'loc' => 'https://ex.com/a?b=1&c=2', 'lastmod' => '2026-01-01T00:00:00+00:00', 'images' => array( array( 'loc' => 'https://ex.com/i.jpg' ) ) ),
				array( 'loc' => 'https://ex.com/' . rawurlencode( 'समाचार' ) ),
			),
			'https://ex.com/s.xsl'
		);
		$doc = simplexml_load_string( $xml );
		$this->assertNotFalse( $doc );
		$this->assertStringContainsString( '&amp;c=2', $xml );
		$this->assertStringContainsString( 'xmlns:image', $xml );
		$this->assertCount( 2, $doc->url );
	}

	public function test_news_sitemap() {
		$xml = Xml::news( array( array( 'loc' => 'https://ex.com/a', 'title' => 'बड़ी खबर & अपडेट', 'date' => '2026-01-01T10:00:00+00:00' ) ), 'Ex News', 'hi' );
		$doc = simplexml_load_string( $xml );
		$this->assertNotFalse( $doc );
		$news = $doc->url[0]->children( 'http://www.google.com/schemas/sitemap-news/0.9' )->news;
		$this->assertSame( 'hi', (string) $news->publication->language );
		$this->assertSame( 'बड़ी खबर & अपडेट', (string) $news->title );
	}

	public function test_index() {
		$this->assertNotFalse( simplexml_load_string( Xml::index( array( array( 'loc' => 'https://ex.com/s-1.xml', 'lastmod' => '2026-01-01' ) ) ) ) );
	}

	public function test_images_from_html_filters_host_and_data_uris() {
		$html = '<img src="https://ex.com/a.jpg"><img src="https://cdn.other.com/b.jpg"><img src="data:image/png;base64,xx"><img alt="x" src=\'https://ex.com/a.jpg\'>';
		$this->assertSame( array( 'https://ex.com/a.jpg' ), Xml::images_from_html( $html, 'ex.com' ) );
		$this->assertCount( 2, Xml::images_from_html( $html ) );
		$this->assertSame( array(), Xml::images_from_html( '<img src="/rel.jpg"><img src="rel2.jpg">' ), 'Relative URLs dropped without base.' );
		$this->assertSame( array( 'https://ex.com/rel.jpg' ), Xml::images_from_html( '<img src="/rel.jpg"><img src="rel2.jpg">', '', 10, 'https://ex.com/' ) );
	}

	public function test_robots_rules_are_cleaned() {
		$out = RobotsTxt::clean_rules( "User-agent: *\nDisallow: /private\n<script>bad</script>\nNoindex: /x\n# comment" );
		$this->assertSame( "User-agent: *\nDisallow: /private\n# comment", $out );
	}

	public function test_inspector_parses_head() {
		$html = '<html><head><title>T</title><meta name="description" content="D"><link rel="canonical" href="https://ex.com/a"><meta name="robots" content="index, follow"><meta property="og:title" content="OG"><script type="application/ld+json">{"@context":"https://schema.org","@graph":[{"@type":"WebSite","@id":"x#w","name":"W","url":"https://ex.com"}]}</script></head><body><h1>H</h1></body></html>';
		$r = Inspector::parse( $html );
		$this->assertSame( 'T', $r['title'] );
		$this->assertSame( array( 'https://ex.com/a' ), $r['canonical'] );
		$this->assertSame( array( 'WebSite' ), $r['schema'] );
		$this->assertSame( 1, $r['h1'] );
		$this->assertSame( array(), $r['schema_issues'] );
	}

	public function test_inspector_counts_duplicate_head_tags_but_not_svg_titles() {
		$html = '<html><head><title>Ours</title><title>Theme</title><meta name="description" content="A"><meta name="description" content="B"><link rel="canonical" href="https://ex.com/a"><meta property="og:title" content="1"><meta property="og:title" content="2"><!-- Advercio SEO 0.5.0 --></head><body><svg><title>Icon</title></svg></body></html>';
		$r    = Inspector::parse( $html );
		$this->assertSame( 'Ours', $r['title'] );
		$this->assertSame( 2, $r['title_count'] );
		$this->assertSame( '1', $r['og']['og:title'], 'First og:title is kept.' );
		$this->assertTrue( $r['advercio'] );
		$this->assertSame(
			array(
				'<title>'          => 2,
				'meta description' => 2,
				'og:title'         => 2,
			),
			Inspector::duplicates( $r )
		);

		$clean = Inspector::parse( '<html><head><title>One</title></head><body><svg><title>Icon</title></svg></body></html>' );
		$this->assertSame( 1, $clean['title_count'] );
		$this->assertFalse( $clean['advercio'] );
		$this->assertSame( array(), Inspector::duplicates( $clean ) );
	}

	public function test_editorial_checklist_marks_basis() {
		$items = EditorialChecklist::evaluate(
			array(
				'headline'      => 'BREAKING!!! YOU WONT BELIEVE THIS NEWS TODAY',
				'author_name'   => 'Reporter',
				'has_publisher' => true,
				'has_image'     => true,
				'image_width'   => 800,
				'content'       => 'short',
			)
		);
		$by = array();
		foreach ( $items as $i ) {
			$by[ $i['id'] ] = $i;
		}
		$this->assertSame( 'warn', $by['headline_style']['status'] );
		$this->assertSame( 'google-doc', $by['headline_style']['basis'] );
		$this->assertSame( 'warn', $by['image_size']['status'] );
		$this->assertSame( 'pass', $by['author']['status'] );
		$this->assertSame( 'best-practice', $by['body']['basis'] );
	}

	public function test_headline_fingerprint() {
		$this->assertSame( EditorialChecklist::fingerprint( 'दिल्ली में बारिश!' ), EditorialChecklist::fingerprint( 'दिल्ली  में बारिश' ) );
	}
}
