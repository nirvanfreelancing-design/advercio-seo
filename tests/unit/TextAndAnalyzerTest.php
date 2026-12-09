<?php
namespace Advercio\SEO\Tests\Unit;

use Advercio\SEO\Analysis\ContentAnalyzer;
use Advercio\SEO\Analysis\Text;
use PHPUnit\Framework\TestCase;

class TextAndAnalyzerTest extends TestCase {

	public function test_hindi_word_count_keeps_matras() {
		$this->assertSame( 5, Text::word_count( 'भारत की राजधानी नई दिल्ली' ) );
	}

	public function test_grapheme_length_for_devanagari() {
		// "क्षत्रिय" has 8 code points but fewer user-perceived characters.
		$this->assertLessThan( mb_strlen( 'क्षत्रिय' ), Text::length( 'क्षत्रिय' ) );
		$this->assertSame( 5, Text::length( 'Hello' ) );
	}

	public function test_sentences_split_on_danda() {
		$s = Text::sentences( 'पहला वाक्य है। दूसरा वाक्य है। Third sentence here. Fourth?' );
		$this->assertCount( 4, $s );
	}

	public function test_script_detection() {
		$this->assertSame( 'hi', Text::script( 'यह हिंदी है' ) );
		$this->assertSame( 'en', Text::script( 'This is English' ) );
		$this->assertSame( 'mixed', Text::script( 'आज का Weather update दिल्ली में' ) );
	}

	public function test_phrase_matching_is_whole_word_and_unicode() {
		$this->assertSame( 2, Text::count_phrase( 'दिल्ली मौसम आज। दिल्ली मौसम कल।', 'दिल्ली मौसम' ) );
		$this->assertSame( 0, Text::count_phrase( 'categorical', 'cat' ) );
		$this->assertSame( 1, Text::count_phrase( 'The Cat sat', 'cat' ) );
	}

	public function test_analyzer_reports_rule_based_checks_without_score() {
		$content = '<p>' . str_repeat( 'दिल्ली मौसम आज साफ रहेगा और तापमान सामान्य रहेगा। ', 30 ) . '</p><h2>दिल्ली मौसम अपडेट</h2><p><a href="/related">और पढ़ें</a></p><img src="a.jpg">';
		$r = ContentAnalyzer::analyze(
			array(
				'title'       => 'दिल्ली मौसम: आज कैसा रहेगा मौसम, जानिए पूरा हाल',
				'description' => 'दिल्ली मौसम की ताज़ा जानकारी।',
				'content'     => $content,
				'keyword'     => 'दिल्ली मौसम',
				'slug'        => 'delhi-weather-today',
				'site_host'   => 'example.com',
			)
		);
		$this->assertArrayNotHasKey( 'score', $r );
		$ids = array_column( $r['checks'], 'status', 'id' );
		$this->assertSame( 'good', $ids['kw_title'] );
		$this->assertSame( 'good', $ids['kw_description'] );
		$this->assertSame( 'good', $ids['kw_subheading'] );
		$this->assertSame( 'problem', $ids['image_alt'] );
		$this->assertSame( 'good', $ids['internal_links'] );
		$this->assertSame( 'problem', $ids['kw_density'], 'Repeating the keyword 30 times in ~300 words is flagged.' );
		$this->assertSame( 'hi', $r['stats']['script'] );
		foreach ( $r['checks'] as $c ) {
			$this->assertSame( 'rule', $c['source'] );
		}
	}

	public function test_analyzer_handles_empty_input() {
		$r = ContentAnalyzer::analyze( array() );
		$ids = array_column( $r['checks'], 'status', 'id' );
		$this->assertSame( 'problem', $ids['title_length'] );
		$this->assertSame( 'problem', $ids['description_length'] );
		$this->assertSame( 'ok', $ids['kw_missing'] );
	}
}
