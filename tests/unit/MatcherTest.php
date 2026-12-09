<?php
namespace Advercio\SEO\Tests\Unit;

use Advercio\SEO\Redirects\Matcher;
use PHPUnit\Framework\TestCase;

class MatcherTest extends TestCase {

	private function rule( $id, $source, $target, $type = 'exact', $code = 301, $query = 'ignore', $enabled = 1 ) {
		return array( 'id' => $id, 'source' => $source, 'target' => $target, 'match_type' => $type, 'status_code' => $code, 'query_mode' => $query, 'enabled' => $enabled );
	}

	public function test_exact_match_ignores_trailing_slash_and_case() {
		$m = Matcher::match( array( $this->rule( 1, '/Old-Page/', '/new' ) ), '/old-page' );
		$this->assertNotNull( $m );
		$this->assertSame( '/new', $m['target'] );
		$this->assertSame( 301, $m['status'] );
	}

	public function test_disabled_rule_skipped() {
		$this->assertNull( Matcher::match( array( $this->rule( 1, '/a', '/b', 'exact', 301, 'ignore', 0 ) ), '/a' ) );
	}

	public function test_query_modes() {
		$this->assertSame( '/b', Matcher::match( array( $this->rule( 1, '/a', '/b' ) ), '/a?x=1' )['target'] );
		$this->assertSame( '/b?x=1', Matcher::match( array( $this->rule( 1, '/a', '/b', 'exact', 301, 'pass' ) ), '/a?x=1' )['target'] );
		$this->assertNull( Matcher::match( array( $this->rule( 1, '/a?x=2', '/b', 'exact', 301, 'exact' ) ), '/a?x=1' ) );
		$this->assertNotNull( Matcher::match( array( $this->rule( 1, '/a?y=2&x=1', '/b', 'exact', 301, 'exact' ) ), '/a?x=1&y=2' ) );
	}

	public function test_prefix_longest_wins_and_respects_segments() {
		$rules = array( $this->rule( 1, '/news', '/a', 'prefix' ), $this->rule( 2, '/news/india', '/b', 'prefix' ) );
		$this->assertSame( '/b', Matcher::match( $rules, '/news/india/delhi' )['target'] );
		$this->assertSame( '/a', Matcher::match( $rules, '/news/world' )['target'] );
		$this->assertNull( Matcher::match( $rules, '/newsletter' ) );
	}

	public function test_root_prefix_refused() {
		$this->assertNull( Matcher::match( array( $this->rule( 1, '/', '/x', 'prefix' ) ), '/anything' ) );
	}

	public function test_regex_backreferences() {
		$m = Matcher::match( array( $this->rule( 1, '^/story/(\d+)/(.*)$', '/news/$2', 'regex' ) ), '/story/42/hello-world' );
		$this->assertSame( '/news/hello-world', $m['target'] );
	}

	public function test_regex_cannot_create_open_redirect() {
		$rules = array( $this->rule( 1, '^/go/(.*)$', '/$1', 'regex' ) );
		$this->assertNull( Matcher::match( $rules, '/go//evil.example' ) );
		$abs = array( $this->rule( 2, '^/out/(.*)$', 'https://partner.example/$1', 'regex' ) );
		$this->assertSame( 'https://partner.example/page', Matcher::match( $abs, '/out/page' )['target'] );
		$host = array( $this->rule( 3, '^/h/(.*)$', 'https://$1', 'regex' ) );
		$this->assertNull( Matcher::match( $host, '/h/evil.example' ) );
	}

	public function test_invalid_regex_never_matches() {
		$this->assertNull( Matcher::match( array( $this->rule( 1, '(unclosed', '/x', 'regex' ) ), '/(unclosed' ) );
	}

	public function test_unicode_paths() {
		$m = Matcher::match( array( $this->rule( 1, '/समाचार', '/news' ) ), '/' . rawurlencode( 'समाचार' ) );
		$this->assertSame( '/news', $m['target'] );
	}

	public function test_exact_beats_prefix() {
		$rules = array( $this->rule( 1, '/a', '/prefix', 'prefix' ), $this->rule( 2, '/a/b', '/exact' ) );
		$this->assertSame( '/exact', Matcher::match( $rules, '/a/b' )['target'] );
	}

	public function test_validate() {
		$this->assertSame( array(), Matcher::validate( $this->rule( 0, '/a', '/b' ) ) );
		$this->assertNotEmpty( Matcher::validate( $this->rule( 0, '/a', '/a' ) ) );
		$this->assertNotEmpty( Matcher::validate( $this->rule( 0, '/a', 'javascript:alert(1)' ) ) );
		$this->assertNotEmpty( Matcher::validate( $this->rule( 0, '/a', '//evil.example' ) ) );
		$this->assertNotEmpty( Matcher::validate( $this->rule( 0, '/a', '/b', 'exact', 418 ) ) );
		$this->assertNotEmpty( Matcher::validate( $this->rule( 0, '(bad', '/b', 'regex' ) ) );
		$this->assertSame( array(), Matcher::validate( $this->rule( 0, '/gone', '', 'exact', 410 ) ) );
	}

	public function test_analyze_detects_chain_and_loop() {
		$rules = array(
			$this->rule( 1, '/a', '/b' ),
			$this->rule( 2, '/b', '/c' ),
			$this->rule( 3, '/x', 'https://example.com/y' ),
			$this->rule( 4, '/y', '/x' ),
		);
		$result = Matcher::analyze( $rules, 'example.com' );
		$this->assertContains( array( 1, 2 ), $result['chains'] );
		$this->assertNotEmpty( $result['loops'] );
	}
}
