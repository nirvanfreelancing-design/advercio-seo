<?php
namespace Advercio\SEO\Tests\Unit;

use Advercio\SEO\Frontend\Template;
use PHPUnit\Framework\TestCase;

class TemplateTest extends TestCase {

	public function test_renders_variables() {
		$this->assertSame( 'Hello – Site', Template::render( '%title% %sep% %sitename%', array( 'title' => 'Hello', 'sep' => '–', 'sitename' => 'Site' ) ) );
	}

	public function test_strips_dangling_separator_when_variable_empty() {
		$this->assertSame( 'Site', Template::render( '%title% %sep% %sitename%', array( 'title' => '', 'sep' => '–', 'sitename' => 'Site' ) ) );
		$this->assertSame( 'Hello', Template::render( '%title% %sep% %sitename%', array( 'title' => 'Hello', 'sep' => '–', 'sitename' => '' ) ) );
	}

	public function test_unknown_variables_removed() {
		$this->assertSame( 'A', Template::render( 'A %nope%', array() ) );
	}

	public function test_hindi_excerpt_cuts_on_word_boundary() {
		$text = str_repeat( 'भारत में आज मौसम साफ रहेगा। ', 20 );
		$out  = Template::excerpt( '<p>' . $text . '</p>', 60 );
		$this->assertLessThanOrEqual( 61, mb_strlen( $out ) );
		$this->assertStringEndsWith( '…', $out );
		$this->assertStringNotContainsString( '<p>', $out );
	}

	public function test_excerpt_keeps_space_between_blocks() {
		$this->assertSame( 'पहला। Second heading Third', Template::excerpt( '<p>पहला।</p><h2>Second heading</h2><p>Third</p>' ) );
	}

	public function test_excerpt_strips_shortcodes() {
		$this->assertSame( 'Text here', Template::excerpt( '[gallery ids="1"] Text here' ) );
	}
}
