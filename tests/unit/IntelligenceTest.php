<?php
namespace Advercio\SEO\Tests\Unit;

use Advercio\SEO\Analysis\Text;
use Advercio\SEO\Intelligence\Clusters;
use Advercio\SEO\Intelligence\Entities;
use Advercio\SEO\Intelligence\Intent;
use Advercio\SEO\Links\Linker;
use Advercio\SEO\Planner\Recommendations;
use PHPUnit\Framework\TestCase;

class IntelligenceTest extends TestCase {

	// Linker ------------------------------------------------------------

	public function test_linker_links_first_safe_occurrence_only() {
		$html = '<!-- wp:heading --><h2>Monsoon forecast</h2><!-- /wp:heading -->'
			. '<p>See <a href="/x">monsoon forecast</a> here.</p>'
			. '<p>[caption]Monsoon forecast[/caption] <code>monsoon forecast</code></p>'
			. '<p>The IMD issued its Monsoon  Forecast today. Another monsoon forecast later.</p>';
		$out  = Linker::insert( $html, 'monsoon forecast', 'https://example.com/monsoon/?a=1&b=2' );
		$this->assertNotNull( $out );
		$this->assertSame( 1, substr_count( $out, 'href="https://example.com/monsoon/?a=1&amp;b=2"' ) );
		$this->assertStringContainsString( 'its <a href="https://example.com/monsoon/?a=1&amp;b=2">Monsoon  Forecast</a> today', $out );
		$this->assertStringContainsString( '<h2>Monsoon forecast</h2>', $out );
		$this->assertStringContainsString( 'Another monsoon forecast later', $out );
	}

	public function test_linker_respects_word_boundaries_and_hindi_marks() {
		$this->assertNull( Linker::find( '<p>Forecasting is hard.</p>', 'forecast' ) );
		$this->assertNull( Linker::find( '<p>मौसमी बदलाव</p>', 'मौसम' ), 'A Devanagari vowel sign continues the word.' );
		$hit = Linker::find( '<p>दिल्ली में मौसम विभाग ने चेतावनी दी।</p>', 'मौसम विभाग' );
		$this->assertNotNull( $hit );
		$this->assertSame( 'मौसम विभाग', $hit['text'] );
		$this->assertStringContainsString( '[[मौसम विभाग]]', $hit['context'] );
		$this->assertNull( Linker::find( '<p>ab</p>', 'ab' ), 'Phrases shorter than three characters are ignored.' );
	}

	public function test_linker_skips_nested_and_self_closing_tags() {
		$html = '<p><a href="#"><strong>budget 2026</strong></a><br/> <img src="x.jpg" alt="budget 2026"/> budget 2026</p>';
		$out  = Linker::insert( $html, 'Budget 2026', 'https://e.com/b' );
		$this->assertStringEndsWith( ' <a href="https://e.com/b">budget 2026</a></p>', $out );
	}

	public function test_relatedness() {
		$this->assertSame( 0.0, Linker::relatedness( array(), array(), array(), array() ) );
		$this->assertSame( 1.0, Linker::relatedness( array( 1 ), array( 1 ), array( 'a' ), array( 'a' ) ) );
		$this->assertSame( round( 0.5 * ( 1 / 3 ), 4 ), Linker::relatedness( array( 1, 2 ), array( 2, 3 ), array(), array( 'x' ) ) );
	}

	// Text keywords ----------------------------------------------------------

	public function test_keywords_drop_stopwords_in_both_languages() {
		$this->assertSame( array( 'best', 'phones', 'india' ), Text::keywords( 'The best phones in India 2026' ) );
		$this->assertSame( array( 'दिल्ली', 'बारिश' ), Text::keywords( 'दिल्ली में बारिश का' ) );
	}

	// Intent --------------------------------------------------------------

	public function test_intent_classification() {
		$this->assertSame( 'transactional', Intent::classify( 'buy iPhone 16 price' )['intent'] );
		$this->assertSame( 'high', Intent::classify( 'buy iPhone 16 price' )['confidence'] );
		$this->assertSame( 'commercial', Intent::classify( 'best budget phones 2026' )['intent'] );
		$this->assertSame( 'commercial', Intent::classify( 'iphone vs pixel' )['intent'] );
		$this->assertSame( 'navigational', Intent::classify( 'sbi net banking login' )['intent'] );
		$this->assertSame( 'informational', Intent::classify( 'पीएम किसान योजना क्या है' )['intent'] );
		$this->assertSame( array( 'क्या' ), Intent::classify( 'पीएम किसान योजना क्या है' )['signals'] );
		$this->assertSame( 'informational', Intent::classify( 'aadhaar card kaise banaye' )['intent'] );
		$this->assertSame( 'transactional', Intent::classify( 'सस्ता मोबाइल खरीदें' )['intent'] );
		$this->assertSame( 'navigational', Intent::classify( 'advercio news', array( 'Advercio' ) )['intent'] );
		$none = Intent::classify( 'monsoon delhi' );
		$this->assertSame( array( 'informational', 'low', array() ), array( $none['intent'], $none['confidence'], $none['signals'] ) );
		$this->assertSame( '', Intent::classify( '  ' )['intent'] );
		$this->assertSame( 'informational', Intent::classify( 'bestseller list history' )['intent'], 'Cues match whole words only.' );
	}

	// Entities ------------------------------------------------------------

	public function test_entities_names_and_acronyms() {
		$text = 'The Reserve Bank of India kept rates unchanged on Friday. RBI Governor Sanjay Malhotra said inflation is easing. '
			. 'Analysts at State Bank of India expected the move. Sanjay Malhotra will speak again in June. RBI data follows.';
		$ents  = Entities::extract( $text );
		$names = array_column( $ents, 'name' );
		$this->assertContains( 'Reserve Bank of India', $names );
		$this->assertContains( 'State Bank of India', $names );
		$this->assertContains( 'Sanjay Malhotra', $names );
		$this->assertContains( 'RBI', $names );
		$this->assertNotContains( 'The Reserve Bank of India', $names );
		$this->assertNotContains( 'Friday', $names );
		$this->assertNotContains( 'June', $names );
		$this->assertNotContains( 'Analysts', $names, 'A single capitalised word seen once is not an entity.' );
		$this->assertSame( 'RBI', $ents[0]['name'] );
		$this->assertSame( 2, $ents[0]['count'] );
	}

	public function test_key_phrases_work_for_hindi() {
		$text    = 'मौसम विभाग ने दिल्ली में भारी बारिश की चेतावनी दी। मौसम विभाग के अनुसार भारी बारिश जारी रहेगी। लोग सावधान रहें।';
		$phrases = array_column( Entities::key_phrases( $text ), 'phrase' );
		$this->assertContains( 'मौसम विभाग', $phrases );
		$this->assertContains( 'भारी बारिश', $phrases );
		$this->assertNotContains( 'ने दिल्ली', $phrases );
	}

	// Clusters --------------------------------------------------------------

	public function test_clusters_group_overlapping_topics() {
		$items = array(
			1 => array( 'tokens' => array( 'budget', '2026', 'tax', 'tag:5' ), 'focus' => 'budget 2026' ),
			2 => array( 'tokens' => array( 'budget', 'tax', 'slabs', 'tag:5' ), 'focus' => '' ),
			3 => array( 'tokens' => array( 'income', 'tax', 'slabs', 'budget' ), 'focus' => '' ),
			4 => array( 'tokens' => array( 'cricket', 'world', 'cup' ), 'focus' => 'world cup' ),
			5 => array( 'tokens' => array( 'final', 'score' ), 'focus' => 'world cup' ),
			6 => array( 'tokens' => array( 'monsoon' ), 'focus' => '' ),
		);
		$clusters = Clusters::cluster( $items );
		$this->assertCount( 2, $clusters );
		$this->assertSame( array( 1, 2, 3 ), $clusters[0]['posts'] );
		$this->assertSame( 'budget, tax, slabs', $clusters[0]['label'] );
		$this->assertSame( array( 4, 5 ), $clusters[1]['posts'] );
		$this->assertSame( 'world cup', $clusters[1]['label'] );
	}

	// Recommendations ranking ---------------------------------------------------

	public function test_recommendations_rank_and_dedupe() {
		$ranked = Recommendations::rank(
			array(
				array( 'type' => 'refresh', 'post_id' => 1, 'reason' => 'a', 'priority' => 30 ),
				array( 'type' => 'consolidate', 'post_id' => 2, 'reason' => 'b', 'priority' => 80 ),
				array( 'type' => 'consolidate', 'post_id' => 2, 'reason' => 'dupe', 'priority' => 80 ),
				array( 'type' => 'links', 'post_id' => 1, 'reason' => 'c', 'priority' => 60 ),
			)
		);
		$this->assertSame( array( 'b', 'c', 'a' ), array_column( $ranked, 'reason' ) );
	}
}
