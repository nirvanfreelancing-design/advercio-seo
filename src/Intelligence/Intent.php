<?php
/**
 * Rule-based search intent classification. Pure (no WordPress dependency).
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Intelligence;

use Advercio\SEO\Analysis\Text;

/**
 * Classifies a keyword as informational, commercial, transactional or navigational from
 * English, Hindi and romanised Hindi (Hinglish) cue words. The result is a hint with the
 * cues that triggered it, never a measurement.
 */
class Intent {

	const INFORMATIONAL = 'informational';
	const COMMERCIAL    = 'commercial';
	const TRANSACTIONAL = 'transactional';
	const NAVIGATIONAL  = 'navigational';

	/**
	 * Translated labels.
	 *
	 * @return array<string, string>
	 */
	public static function labels() {
		return array(
			self::INFORMATIONAL => __( 'Informational', 'advercio-seo' ),
			self::COMMERCIAL    => __( 'Commercial', 'advercio-seo' ),
			self::TRANSACTIONAL => __( 'Transactional', 'advercio-seo' ),
			self::NAVIGATIONAL  => __( 'Navigational', 'advercio-seo' ),
		);
	}

	/**
	 * Cue words and phrases per intent.
	 *
	 * @return array<string, string[]>
	 */
	public static function cues() {
		return array(
			self::TRANSACTIONAL => array( 'buy', 'price', 'prices', 'cost', 'cheap', 'cheapest', 'discount', 'deal', 'deals', 'coupon', 'offer', 'offers', 'order', 'download', 'subscribe', 'booking', 'book', 'hire', 'for sale', 'near me', 'apply online', 'register', 'खरीदें', 'खरीद', 'कीमत', 'दाम', 'सस्ता', 'सस्ते', 'ऑफर', 'डाउनलोड', 'बुकिंग', 'आवेदन', 'रजिस्ट्रेशन', 'kharide', 'kharidein', 'kimat', 'keemat', 'daam', 'sasta' ),
			self::COMMERCIAL    => array( 'best', 'top', 'review', 'reviews', 'vs', 'versus', 'compare', 'comparison', 'alternative', 'alternatives', 'pros and cons', 'worth it', 'ranking', 'rated', 'बेस्ट', 'सबसे अच्छा', 'सबसे अच्छे', 'रिव्यू', 'समीक्षा', 'तुलना', 'टॉप', 'sabse accha', 'sabse achha' ),
			self::NAVIGATIONAL  => array( 'login', 'log in', 'sign in', 'signin', 'website', 'official', 'official site', 'homepage', 'contact', 'customer care', 'helpline', 'app', 'portal', 'लॉगिन', 'वेबसाइट', 'आधिकारिक', 'पोर्टल', 'हेल्पलाइन' ),
			self::INFORMATIONAL => array( 'what', 'how', 'why', 'when', 'who', 'where', 'which', 'guide', 'tutorial', 'meaning', 'definition', 'explained', 'tips', 'ideas', 'history', 'news', 'latest', 'live', 'update', 'updates', 'result', 'results', 'क्या', 'कैसे', 'क्यों', 'कब', 'कौन', 'कहां', 'कहाँ', 'मतलब', 'अर्थ', 'खबर', 'समाचार', 'ताज़ा', 'ताजा', 'लाइव', 'अपडेट', 'रिजल्ट', 'परिणाम', 'kya', 'kaise', 'kyon', 'kyu', 'kab', 'kaun', 'matlab', 'khabar' ),
		);
	}

	/**
	 * Classify a keyword.
	 *
	 * @param string   $keyword Keyword.
	 * @param string[] $brands  Brand/site names that make a query navigational.
	 * @return array{intent:string, confidence:string, signals:string[]}
	 */
	public static function classify( $keyword, array $brands = array() ) {
		$kw = Text::normalize( $keyword );
		if ( '' === $kw ) {
			return array(
				'intent'     => '',
				'confidence' => 'none',
				'signals'    => array(),
			);
		}
		$scores  = array_fill_keys( array( self::TRANSACTIONAL, self::COMMERCIAL, self::NAVIGATIONAL, self::INFORMATIONAL ), 0 );
		$signals = array();
		foreach ( self::cues() as $intent => $words ) {
			foreach ( $words as $cue ) {
				if ( Text::contains( $kw, $cue ) ) {
					++$scores[ $intent ];
					$signals[ $intent ][] = $cue;
				}
			}
		}
		if ( preg_match( '/\?\s*$/u', $kw ) ) {
			++$scores[ self::INFORMATIONAL ];
			$signals[ self::INFORMATIONAL ][] = '?';
		}
		foreach ( $brands as $brand ) {
			$brand = Text::normalize( $brand );
			if ( '' !== $brand && Text::contains( $kw, $brand ) ) {
				$scores[ self::NAVIGATIONAL ] += 2;
				$signals[ self::NAVIGATIONAL ][] = $brand;
			}
		}
		arsort( $scores ); // Ties keep the declared order: transactional, commercial, navigational, informational.
		$top  = (string) key( $scores );
		$best = (int) current( $scores );
		if ( 0 === $best ) {
			return array(
				'intent'     => self::INFORMATIONAL,
				'confidence' => 'low',
				'signals'    => array(),
			);
		}
		$second = (int) array_values( $scores )[1];
		return array(
			'intent'     => $top,
			'confidence' => $best - $second >= 1 ? ( $best >= 2 ? 'high' : 'medium' ) : 'low',
			'signals'    => array_values( array_unique( $signals[ $top ] ) ),
		);
	}
}
