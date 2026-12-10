<?php
/**
 * Find and link a phrase in post HTML. Pure (no WordPress dependency).
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Links;

/**
 * Locates the first plain-text occurrence of a phrase that is safe to turn into a link:
 * outside tags, HTML comments (block delimiters), shortcodes, existing links, headings,
 * code, buttons, captions and form fields. Matching is case-insensitive and respects word
 * boundaries in any script (including Devanagari combining marks).
 */
class Linker {

	/**
	 * Elements whose text is never linked.
	 *
	 * @var string[]
	 */
	private static $skip = array( 'a', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'script', 'style', 'code', 'pre', 'kbd', 'button', 'textarea', 'select', 'option', 'label', 'figcaption', 'iframe', 'svg', 'math', 'title' );

	/**
	 * Find the phrase.
	 *
	 * @param string $html   HTML.
	 * @param string $phrase Phrase (plain text).
	 * @return array{offset:int, length:int, text:string, context:string}|null Byte offset/length in $html.
	 */
	public static function find( $html, $phrase ) {
		$html   = (string) $html;
		$phrase = trim( preg_replace( '/\s+/u', ' ', (string) $phrase ) );
		if ( '' === $phrase || mb_strlen( $phrase, 'UTF-8' ) < 3 ) {
			return null;
		}
		$words   = array_map(
			static function ( $w ) {
				return preg_quote( htmlspecialchars( $w, ENT_NOQUOTES, 'UTF-8' ), '/' );
			},
			explode( ' ', $phrase )
		);
		$pattern = '/(?<![\p{L}\p{N}\p{M}_])' . implode( '(?:\s|&nbsp;)+', $words ) . '(?![\p{L}\p{N}\p{M}_])/iu';

		// Mask the content of media/caption/code shortcodes, keeping byte offsets intact.
		$scan = (string) preg_replace_callback(
			'#\[(caption|wp_caption|gallery|video|audio|embed|playlist|code|sourcecode)\b[^\]]*\].*?\[/\1\]#is',
			static function ( $m ) {
				return str_repeat( "\x01", strlen( $m[0] ) );
			},
			$html
		);
		$parts = preg_split( '/(<!--.*?-->|<[^>]*>)/s', $scan, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_OFFSET_CAPTURE );
		if ( false === $parts ) {
			return null;
		}
		$depth = 0;
		$open  = array();
		foreach ( $parts as $part ) {
			list( $chunk, $offset ) = $part;
			if ( '' === $chunk ) {
				continue;
			}
			if ( '<' === $chunk[0] ) {
				if ( 0 === strpos( $chunk, '<!--' ) ) {
					continue;
				}
				if ( preg_match( '#^<(/?)([a-z][a-z0-9]*)\b#i', $chunk, $tag ) ) {
					$name = strtolower( $tag[2] );
					if ( in_array( $name, self::$skip, true ) ) {
						if ( '/' === $tag[1] ) {
							if ( ! empty( $open[ $name ] ) ) {
								--$open[ $name ];
								--$depth;
							}
						} elseif ( '/' !== substr( rtrim( $chunk, '> ' ), -1 ) ) {
							$open[ $name ] = isset( $open[ $name ] ) ? $open[ $name ] + 1 : 1;
							++$depth;
						}
					}
				}
				continue;
			}
			if ( $depth > 0 ) {
				continue;
			}
			// Text node: skip shortcodes inside it.
			$pieces = preg_split( '/(\[[^\[\]]*\])/', $chunk, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_OFFSET_CAPTURE );
			foreach ( (array) $pieces as $piece ) {
				list( $text, $rel ) = $piece;
				if ( '' === $text || '[' === $text[0] ) {
					continue;
				}
				if ( preg_match( $pattern, $text, $m, PREG_OFFSET_CAPTURE ) ) {
					$start = $offset + $rel + $m[0][1];
					return array(
						'offset'  => $start,
						'length'  => strlen( $m[0][0] ),
						'text'    => $m[0][0],
						'context' => self::context( str_replace( "\x01", '', $text ), strlen( str_replace( "\x01", '', substr( $text, 0, $m[0][1] ) ) ), strlen( $m[0][0] ) ),
					);
				}
			}
		}
		return null;
	}

	/**
	 * Wrap the first safe occurrence of the phrase in a link.
	 *
	 * @param string $html   HTML.
	 * @param string $phrase Phrase.
	 * @param string $url    Link target (already validated by the caller).
	 * @return string|null New HTML, or null when no safe occurrence exists.
	 */
	public static function insert( $html, $phrase, $url ) {
		$hit = self::find( $html, $phrase );
		if ( null === $hit ) {
			return null;
		}
		$link = '<a href="' . htmlspecialchars( (string) $url, ENT_QUOTES, 'UTF-8' ) . '">' . $hit['text'] . '</a>';
		return substr_replace( (string) $html, $link, $hit['offset'], $hit['length'] );
	}

	/**
	 * Plain-text snippet around a match (about 60 characters each side).
	 *
	 * @param string $text   Text node.
	 * @param int    $start  Byte offset.
	 * @param int    $length Byte length.
	 * @return string
	 */
	private static function context( $text, $start, $length ) {
		$before = html_entity_decode( substr( $text, 0, $start ), ENT_QUOTES, 'UTF-8' );
		$match  = html_entity_decode( substr( $text, $start, $length ), ENT_QUOTES, 'UTF-8' );
		$after  = html_entity_decode( substr( $text, $start + $length ), ENT_QUOTES, 'UTF-8' );
		$before = mb_strlen( $before, 'UTF-8' ) > 60 ? '…' . mb_substr( $before, -60, null, 'UTF-8' ) : $before;
		$after  = mb_strlen( $after, 'UTF-8' ) > 60 ? mb_substr( $after, 0, 60, 'UTF-8' ) . '…' : $after;
		return trim( preg_replace( '/\s+/u', ' ', $before . '[[' . $match . ']]' . $after ) );
	}

	/**
	 * Relatedness score between two posts from shared terms and keyword tokens.
	 *
	 * @param array<int, int>    $terms_a  Term ids of A.
	 * @param array<int, int>    $terms_b  Term ids of B.
	 * @param array<int, string> $tokens_a Keyword/title tokens of A.
	 * @param array<int, string> $tokens_b Keyword/title tokens of B.
	 * @return float 0..1
	 */
	public static function relatedness( array $terms_a, array $terms_b, array $tokens_a, array $tokens_b ) {
		$jt = self::jaccard( $terms_a, $terms_b );
		$jk = self::jaccard( $tokens_a, $tokens_b );
		return round( 0.5 * $jt + 0.5 * $jk, 4 );
	}

	/**
	 * Jaccard similarity of two sets.
	 *
	 * @param array<int, int|string> $a Set A.
	 * @param array<int, int|string> $b Set B.
	 * @return float
	 */
	public static function jaccard( array $a, array $b ) {
		$a = array_unique( $a );
		$b = array_unique( $b );
		if ( ! $a || ! $b ) {
			return 0.0;
		}
		$inter = count( array_intersect( $a, $b ) );
		$union = count( array_unique( array_merge( $a, $b ) ) );
		return $union > 0 ? $inter / $union : 0.0;
	}
}
