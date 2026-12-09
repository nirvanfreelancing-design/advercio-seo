<?php
/**
 * Pure value transformations used by migration sources (no WordPress dependency).
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Migration;

/**
 * Converts other plugins' template variables, robots flags and keyword lists.
 */
class Transform {

	/**
	 * Variable map shared by Yoast (%%var%%) and Rank Math (%var%) => Advercio variable.
	 *
	 * @return array<string, string>
	 */
	public static function variable_map() {
		return array(
			'title'          => 'title',
			'post_title'     => 'title',
			'sitename'       => 'sitename',
			'sep'            => 'sep',
			'separator'      => 'sep',
			'excerpt'        => 'excerpt',
			'excerpt_only'   => 'excerpt',
			'seo_description' => 'excerpt',
			'term_title'     => 'term',
			'term'           => 'term',
			'category'       => 'term',
			'name'           => 'author',
			'post_author'    => 'author',
			'author'         => 'author',
			'page'           => 'page',
			'pagenumber'     => 'page',
			'sitedesc'       => 'tagline',
			'tagline'        => 'tagline',
		);
	}

	/**
	 * Convert a Yoast or Rank Math template to Advercio syntax.
	 *
	 * Unknown variables are removed (they would otherwise print literally) and reported.
	 *
	 * @param string $value  Template.
	 * @param string $syntax "yoast" (%%var%%) or "rankmath" (%var%).
	 * @return array{value:string, dropped:string[]}
	 */
	public static function template( $value, $syntax ) {
		$map     = self::variable_map();
		$dropped = array();
		$pattern = 'yoast' === $syntax ? '/%%([a-zA-Z0-9_\-]+)%%/' : '/%([a-zA-Z0-9_\-]+)(?:\([^)]*\))?%/';
		$out     = preg_replace_callback(
			$pattern,
			static function ( $m ) use ( $map, &$dropped ) {
				$key = strtolower( str_replace( '-', '_', $m[1] ) );
				if ( isset( $map[ $key ] ) ) {
					return '%' . $map[ $key ] . '%';
				}
				$dropped[] = $m[1];
				return '';
			},
			(string) $value
		);
		$out = trim( (string) preg_replace( '/\s+/u', ' ', (string) $out ) );
		return array(
			'value'   => $out,
			'dropped' => array_values( array_unique( $dropped ) ),
		);
	}

	/**
	 * Remove empty strings from a list.
	 *
	 * @param array<int|string, string> $values Values.
	 * @return array<int|string, string>
	 */
	public static function non_empty( array $values ) {
		return array_filter(
			$values,
			static function ( $v ) {
				return '' !== (string) $v;
			}
		);
	}

	/**
	 * Split a comma-separated keyword list into focus + related.
	 *
	 * @param string $value Keywords.
	 * @return array{focus:string, related:string}
	 */
	public static function keywords( $value ) {
		$parts = array_values( self::non_empty( array_map( 'trim', explode( ',', (string) $value ) ) ) );
		return array(
			'focus'   => isset( $parts[0] ) ? $parts[0] : '',
			'related' => implode( ', ', array_slice( $parts, 1 ) ),
		);
	}

	/**
	 * Robots list (Rank Math array or comma string) to Advercio tri-states.
	 *
	 * @param mixed $value Array like ['noindex','nofollow'] or string.
	 * @return array{robots_index:string, robots_follow:string}
	 */
	public static function robots_list( $value ) {
		$list = is_array( $value ) ? $value : explode( ',', (string) $value );
		$list = array_map( 'strtolower', array_map( 'trim', array_map( 'strval', $list ) ) );
		$out  = array(
			'robots_index'  => '',
			'robots_follow' => '',
		);
		if ( in_array( 'noindex', $list, true ) ) {
			$out['robots_index'] = 'noindex';
		} elseif ( in_array( 'index', $list, true ) ) {
			$out['robots_index'] = 'index';
		}
		if ( in_array( 'nofollow', $list, true ) ) {
			$out['robots_follow'] = 'nofollow';
		}
		return $out;
	}

	/**
	 * Yoast post noindex flag: "1" = noindex, "2" = index, "0"/"" = default.
	 *
	 * @param string $value Flag.
	 * @return string
	 */
	public static function yoast_noindex( $value ) {
		$value = (string) $value;
		if ( '1' === $value ) {
			return 'noindex';
		}
		return '2' === $value ? 'index' : '';
	}

	/**
	 * Yoast term noindex: "noindex" | "index" | "default".
	 *
	 * @param string $value Value.
	 * @return string
	 */
	public static function yoast_term_noindex( $value ) {
		$value = (string) $value;
		return in_array( $value, array( 'noindex', 'index' ), true ) ? $value : '';
	}

	/**
	 * Article schema type to Advercio schema override.
	 *
	 * @param string $value Source type.
	 * @return string
	 */
	public static function schema_type( $value ) {
		$value = (string) $value;
		$map   = array(
			'article'     => 'Article',
			'newsarticle' => 'NewsArticle',
			'blogposting' => 'BlogPosting',
			'none'        => 'none',
			'off'         => 'none',
		);
		$key = strtolower( $value );
		return isset( $map[ $key ] ) ? $map[ $key ] : '';
	}

	/**
	 * Convert a Rank Math redirect source to an Advercio rule (exact/prefix/regex).
	 *
	 * @param string $pattern    Pattern.
	 * @param string $comparison exact|start|end|contains|regex.
	 * @return array{source:string, match_type:string}|null
	 */
	public static function rank_math_source( $pattern, $comparison ) {
		$pattern = trim( (string) $pattern );
		if ( '' === $pattern ) {
			return null;
		}
		switch ( $comparison ) {
			case 'exact':
				return array(
					'source'     => '/' . ltrim( $pattern, '/' ),
					'match_type' => 'exact',
				);
			case 'start':
				return array(
					'source'     => '/' . ltrim( $pattern, '/' ),
					'match_type' => 'prefix',
				);
			case 'end':
				return array(
					'source'     => preg_quote( $pattern ) . '$', // phpcs:ignore WordPress.PHP.PregQuoteDelimiter.Missing -- Matcher::compile_regex() escapes its own delimiter.
					'match_type' => 'regex',
				);
			case 'contains':
				return array(
					'source'     => preg_quote( $pattern ), // phpcs:ignore WordPress.PHP.PregQuoteDelimiter.Missing -- Matcher::compile_regex() escapes its own delimiter.
					'match_type' => 'regex',
				);
			case 'regex':
				return array(
					'source'     => $pattern,
					'match_type' => 'regex',
				);
		}
		return null;
	}
}
