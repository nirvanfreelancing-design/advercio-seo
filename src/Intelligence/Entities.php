<?php
/**
 * Rule-based entity and key phrase extraction. Pure (no WordPress dependency).
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Intelligence;

use Advercio\SEO\Analysis\Text;

/**
 * Finds likely named entities (capitalised multi-word names and acronyms in Latin script)
 * and repeated key phrases (any script, including Hindi, which has no capital letters).
 * These are candidates for an editor to check, not verified facts.
 */
class Entities {

	/**
	 * Words allowed inside a capitalised name ("Bank of India", "Statue of Unity").
	 *
	 * @var string[]
	 */
	private static $connectors = array( 'of', 'the', 'and', 'de', 'la', 'von', 'van', 'bin', 'al', 'for' );

	/**
	 * Capitalised words that start sentences or headlines without being names.
	 *
	 * @var string[]
	 */
	private static $common = array( 'The', 'A', 'An', 'This', 'That', 'These', 'Those', 'It', 'He', 'She', 'They', 'We', 'I', 'You', 'In', 'On', 'At', 'For', 'But', 'And', 'Or', 'If', 'When', 'While', 'After', 'Before', 'As', 'So', 'Also', 'However', 'Meanwhile', 'There', 'Here', 'What', 'How', 'Why', 'Who', 'Where', 'Which', 'According', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December', 'Mr', 'Mrs', 'Ms', 'Dr', 'Read', 'Also', 'Photo', 'Video', 'Image', 'Source' );

	/**
	 * Extract entities from plain text.
	 *
	 * @param string $text  Plain text.
	 * @param int    $limit Max entities.
	 * @return array<int, array{name:string, count:int, kind:string}> kind: name|acronym.
	 */
	public static function extract( $text, $limit = 15 ) {
		$text   = (string) $text;
		$counts = array();
		$kinds  = array();
		$names  = array();

		// Acronyms: 2–6 capitals (BJP, RBI, ISRO, IPL), optionally with digits (G20).
		if ( preg_match_all( '/(?<![\p{L}\p{N}])(\p{Lu}{2,6}\d{0,2})(?![\p{L}\p{N}])/u', $text, $m ) ) {
			foreach ( $m[1] as $acr ) {
				$key            = $acr;
				$counts[ $key ] = isset( $counts[ $key ] ) ? $counts[ $key ] + 1 : 1;
				$kinds[ $key ]  = 'acronym';
				$names[ $key ]  = $acr;
			}
		}

		// Capitalised sequences per sentence.
		foreach ( Text::sentences( $text ) as $sentence ) {
			$tokens = preg_split( '/\s+/u', trim( $sentence ) );
			$run    = array();
			$count  = count( $tokens );
			for ( $i = 0; $i <= $count; $i++ ) {
				$raw  = $i < $count ? (string) $tokens[ $i ] : '';
				$word = trim( $raw, "\"'“”‘’()[]{},.;:!?-–—" );
				$cap  = '' !== $word && preg_match( '/^\p{Lu}[\p{Ll}\p{M}\'’]+$|^\p{Lu}[\p{Ll}]*\p{Lu}[\p{Ll}]+$/u', $word ) && ! ( 0 === $i && in_array( $word, self::$common, true ) );
				$conn = $run && in_array( $word, self::$connectors, true );
				if ( $cap && ! in_array( $word, self::$common, true ) ) {
					$run[] = $word;
				} elseif ( $cap && $run ) {
					$run[] = $word;
				} elseif ( $conn ) {
					$run[] = $word;
				} else {
					self::flush_run( $run, $counts, $kinds, $names );
					$run = array();
				}
				// A name ends at punctuation after the word.
				if ( $run && '' !== $raw && preg_match( '/[,.;:!?)\]]$/u', $raw ) ) {
					self::flush_run( $run, $counts, $kinds, $names );
					$run = array();
				}
			}
		}

		$out = array();
		foreach ( $counts as $key => $n ) {
			$multi = false !== strpos( $names[ $key ], ' ' );
			if ( $n < 2 && ! $multi && 'acronym' !== $kinds[ $key ] ) {
				continue; // A single capitalised word seen once is too weak.
			}
			$out[] = array(
				'name'  => $names[ $key ],
				'count' => $n,
				'kind'  => $kinds[ $key ],
			);
		}
		usort(
			$out,
			static function ( $a, $b ) {
				$cmp = $b['count'] <=> $a['count'];
				return 0 !== $cmp ? $cmp : strcmp( $a['name'], $b['name'] );
			}
		);
		return array_slice( $out, 0, $limit );
	}

	/**
	 * Store a finished capitalised run.
	 *
	 * @param string[]              $run    Words.
	 * @param array<string, int>    $counts Counts (by reference).
	 * @param array<string, string> $kinds  Kinds (by reference).
	 * @param array<string, string> $names  Display names (by reference).
	 * @return void
	 */
	private static function flush_run( array $run, array &$counts, array &$kinds, array &$names ) {
		while ( $run && in_array( end( $run ), self::$connectors, true ) ) {
			array_pop( $run );
		}
		if ( ! $run ) {
			return;
		}
		$name = implode( ' ', $run );
		if ( preg_match( '/^\p{Lu}{2,6}\d{0,2}$/u', $name ) ) {
			return; // Already counted as an acronym.
		}
		$counts[ $name ] = isset( $counts[ $name ] ) ? $counts[ $name ] + 1 : 1;
		$kinds[ $name ]  = 'name';
		$names[ $name ]  = $name;
	}

	/**
	 * Repeated two- and three-word phrases without stopwords at either end (any script).
	 *
	 * @param string $text  Plain text.
	 * @param int    $limit Max phrases.
	 * @param int    $min   Minimum occurrences.
	 * @return array<int, array{phrase:string, count:int}>
	 */
	public static function key_phrases( $text, $limit = 10, $min = 2 ) {
		$stop   = Text::stopwords();
		$counts = array();
		foreach ( Text::sentences( (string) $text ) as $sentence ) {
			$words = Text::words( Text::normalize( $sentence ) );
			$n     = count( $words );
			for ( $size = 3; $size >= 2; $size-- ) {
				for ( $i = 0; $i + $size <= $n; $i++ ) {
					$gram = array_slice( $words, $i, $size );
					if ( isset( $stop[ $gram[0] ] ) || isset( $stop[ $gram[ $size - 1 ] ] ) ) {
						continue;
					}
					if ( ctype_digit( $gram[0] ) || ctype_digit( $gram[ $size - 1 ] ) ) {
						continue;
					}
					$phrase            = implode( ' ', $gram );
					$counts[ $phrase ] = isset( $counts[ $phrase ] ) ? $counts[ $phrase ] + 1 : 1;
				}
			}
		}
		// Drop two-word phrases that only occur inside a repeated three-word phrase.
		foreach ( $counts as $phrase => $n ) {
			if ( substr_count( $phrase, ' ' ) === 2 && $n >= $min ) {
				list( $a, $b, $c ) = explode( ' ', $phrase );
				foreach ( array( "$a $b", "$b $c" ) as $sub ) {
					if ( isset( $counts[ $sub ] ) && $counts[ $sub ] <= $n ) {
						unset( $counts[ $sub ] );
					}
				}
			}
		}
		$out = array();
		foreach ( $counts as $phrase => $n ) {
			if ( $n >= $min ) {
				$out[] = array(
					'phrase' => (string) $phrase,
					'count'  => $n,
				);
			}
		}
		usort(
			$out,
			static function ( $a, $b ) {
				$cmp = $b['count'] <=> $a['count'];
				return 0 !== $cmp ? $cmp : strcmp( $a['phrase'], $b['phrase'] );
			}
		);
		return array_slice( $out, 0, $limit );
	}
}
