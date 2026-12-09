<?php
/**
 * Unicode-aware text utilities (Hindi/Devanagari, English, mixed). Pure PHP.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Analysis;

/**
 * Text helpers. All functions are UTF-8 safe.
 */
class Text {

	/**
	 * Strip HTML/shortcodes to plain text.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function plain( $html ) {
		$html = (string) preg_replace( '#<(script|style)\b[^>]*>.*?</\1>#is', ' ', (string) $html );
		$html = (string) preg_replace( '/<!--.*?-->/s', ' ', $html );
		$html = (string) preg_replace( '/\[[^\]]*\]/', ' ', $html );
		$html = (string) preg_replace( '#</(p|div|h[1-6]|li|br|blockquote|tr)>|<br\s*/?>#i', "$0\n", $html );
		$text = html_entity_decode( strip_tags( $html ), ENT_QUOTES, 'UTF-8' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- pure class, no WP dependency.
		return trim( (string) preg_replace( '/[ \t\x{00A0}]+/u', ' ', $text ) );
	}

	/**
	 * NFC normalise + lowercase.
	 *
	 * @param string $s String.
	 * @return string
	 */
	public static function normalize( $s ) {
		$s = (string) $s;
		if ( class_exists( '\Normalizer' ) ) {
			$n = \Normalizer::normalize( $s, \Normalizer::FORM_C );
			if ( is_string( $n ) ) {
				$s = $n;
			}
		}
		$s = mb_strtolower( $s, 'UTF-8' );
		// Remove zero-width joiners/non-joiners that vary between Hindi keyboards.
		$s = (string) preg_replace( '/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $s );
		return trim( (string) preg_replace( '/\s+/u', ' ', $s ) );
	}

	/**
	 * Visible character count (grapheme clusters, so "क्षि" counts as user-perceived characters).
	 *
	 * @param string $s String.
	 * @return int
	 */
	public static function length( $s ) {
		$s = (string) $s;
		if ( '' === $s ) {
			return 0;
		}
		$n = preg_match_all( '/\X/u', $s );
		return false === $n ? mb_strlen( $s, 'UTF-8' ) : (int) $n;
	}

	/**
	 * Words (letters + combining marks + digits).
	 *
	 * @param string $text Plain text.
	 * @return string[]
	 */
	public static function words( $text ) {
		preg_match_all( '/[\p{L}\p{M}\p{N}]+(?:[\'’\-][\p{L}\p{M}\p{N}]+)*/u', (string) $text, $m );
		return $m[0];
	}

	/**
	 * Word count.
	 *
	 * @param string $text Plain text.
	 * @return int
	 */
	public static function word_count( $text ) {
		return count( self::words( $text ) );
	}

	/**
	 * Sentences, splitting on . ! ? and the Devanagari danda (।, ॥).
	 *
	 * @param string $text Plain text.
	 * @return string[]
	 */
	public static function sentences( $text ) {
		$parts = preg_split( '/(?<=[.!?।॥])\s+|[\r\n]+|(?<=[।॥])/u', (string) $text );
		$out   = array();
		foreach ( (array) $parts as $p ) {
			$p = trim( (string) $p );
			if ( '' !== $p && self::word_count( $p ) > 0 ) {
				$out[] = $p;
			}
		}
		return $out;
	}

	/**
	 * Detect script mix: 'hi' (mostly Devanagari), 'en' (mostly Latin), 'mixed' or 'other'.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function script( $text ) {
		$deva  = (int) preg_match_all( '/\p{Devanagari}/u', (string) $text );
		$latin = (int) preg_match_all( '/\p{Latin}/u', (string) $text );
		$total = $deva + $latin;
		if ( 0 === $total ) {
			return 'other';
		}
		if ( $deva / $total >= 0.8 ) {
			return 'hi';
		}
		if ( $latin / $total >= 0.8 ) {
			return 'en';
		}
		return 'mixed';
	}

	/**
	 * Count occurrences of a phrase as whole words (Unicode-aware).
	 *
	 * @param string $haystack Text.
	 * @param string $phrase   Phrase.
	 * @return int
	 */
	public static function count_phrase( $haystack, $phrase ) {
		$phrase = self::normalize( $phrase );
		if ( '' === $phrase ) {
			return 0;
		}
		$pattern = '/(?<![\p{L}\p{M}\p{N}])' . preg_quote( $phrase, '/' ) . '(?![\p{L}\p{M}\p{N}])/u';
		return (int) preg_match_all( $pattern, self::normalize( $haystack ) );
	}

	/**
	 * Whether a phrase occurs.
	 *
	 * @param string $haystack Text.
	 * @param string $phrase   Phrase.
	 * @return bool
	 */
	public static function contains( $haystack, $phrase ) {
		return self::count_phrase( $haystack, $phrase ) > 0;
	}
}
