<?php
namespace Advercio\SEO\Tests\Unit;

use Advercio\SEO\Links\Extractor;
use Advercio\SEO\Migration\Transform;
use PHPUnit\Framework\TestCase;

class MigrationAndLinksTest extends TestCase {

	public function test_yoast_template_variables_are_converted() {
		$t = Transform::template( '%%title%% %%page%% %%sep%% %%sitename%%', 'yoast' );
		$this->assertSame( '%title% %page% %sep% %sitename%', $t['value'] );
		$this->assertSame( array(), $t['dropped'] );
	}

	public function test_unknown_variables_are_dropped_and_reported() {
		$t = Transform::template( '%%title%% %%cf_price%% %%sep%% %%sitename%%', 'yoast' );
		$this->assertSame( '%title% %sep% %sitename%', $t['value'] );
		$this->assertSame( array( 'cf_price' ), $t['dropped'] );
	}

	public function test_rank_math_template_and_hindi_text() {
		$t = Transform::template( 'ताज़ा ख़बर: %title% %sep% %sitename% %customfield(price)%', 'rankmath' );
		$this->assertSame( 'ताज़ा ख़बर: %title% %sep% %sitename%', $t['value'] );
		$this->assertSame( array( 'customfield' ), $t['dropped'] );
	}

	public function test_plain_text_with_percent_is_untouched() {
		$t = Transform::template( 'Save 50% today', 'yoast' );
		$this->assertSame( 'Save 50% today', $t['value'] );
	}

	public function test_keywords_split() {
		$this->assertSame( array( 'focus' => 'चुनाव', 'related' => 'election, vote' ), Transform::keywords( 'चुनाव, election ,vote,' ) );
		$this->assertSame( array( 'focus' => '', 'related' => '' ), Transform::keywords( '' ) );
	}

	public function test_robots_flags() {
		$this->assertSame( array( 'robots_index' => 'noindex', 'robots_follow' => 'nofollow' ), Transform::robots_list( array( 'noindex', 'nofollow' ) ) );
		$this->assertSame( array( 'robots_index' => 'index', 'robots_follow' => '' ), Transform::robots_list( array( 'index' ) ) );
		$this->assertSame( 'noindex', Transform::yoast_noindex( '1' ) );
		$this->assertSame( 'index', Transform::yoast_noindex( '2' ) );
		$this->assertSame( '', Transform::yoast_noindex( '0' ) );
		$this->assertSame( '', Transform::yoast_term_noindex( 'default' ) );
	}

	public function test_schema_type_map() {
		$this->assertSame( 'NewsArticle', Transform::schema_type( 'NewsArticle' ) );
		$this->assertSame( 'none', Transform::schema_type( 'None' ) );
		$this->assertSame( '', Transform::schema_type( 'Recipe' ) );
	}

	public function test_rank_math_redirect_sources() {
		$this->assertSame( array( 'source' => '/old', 'match_type' => 'exact' ), Transform::rank_math_source( 'old', 'exact' ) );
		$this->assertSame( array( 'source' => '/blog', 'match_type' => 'prefix' ), Transform::rank_math_source( '/blog', 'start' ) );
		$this->assertSame( 'a\.html$', Transform::rank_math_source( 'a.html', 'end' )['source'] );
		$this->assertNull( Transform::rank_math_source( '', 'exact' ) );
		$this->assertNull( Transform::rank_math_source( 'x', 'unknown' ) );
	}

	public function test_link_extraction() {
		$html  = '<p><a href="https://a.example/x#frag">A</a> <a href=\'/local/page\'>L</a> <a href="mailto:x@y.z">M</a>'
			. '<a href="//cdn.example/f.js">C</a><a href="javascript:void(0)">J</a><a href="relative.html">R</a>'
			. '<a class="x" href="https://a.example/x">dup</a><a href="https://b.example/?q=1&amp;r=2">Q</a></p>';
		$links = Extractor::links( $html, 'https://site.example/' );
		$this->assertSame(
			array( 'https://a.example/x', 'https://site.example/local/page', 'https://cdn.example/f.js', 'https://b.example/?q=1&r=2' ),
			$links
		);
		$this->assertSame( 'site.example', Extractor::host( 'https://Site.Example/a' ) );
		$this->assertTrue( Extractor::is_broken( 404 ) );
		$this->assertTrue( Extractor::is_broken( 0 ) );
		$this->assertFalse( Extractor::is_broken( 301 ) );
	}
}
