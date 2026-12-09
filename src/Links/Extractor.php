<?php
/**
 * Extract links from post HTML. Pure (no WordPress dependency).
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Links;

/**
 * Finds <a href> targets and resolves them against the site URL.
 */
class Extractor {

	/**
	 * Absolute http(s) links found in HTML, de-duplicated, fragments removed.
	 *
	 * @param string $html  HTML.
	 * @param string $base  Site URL used to resolve root-relative links (e.g. https://example.com).
	 * @param int    $limit Maximum links.
	 * @return string[]
	 */
	public static function links( $html, $base, $limit = 200 ) {
		$out = array();
		if ( ! preg_match_all( '/<a\s[^>]*?href\s*=\s*(["\'])(.*?)\1/is', (string) $html, $m ) ) {
			return $out;
		}
		$base = rtrim( (string) $base, '/' );
		foreach ( $m[2] as $href ) {
			$href = trim( html_entity_decode( (string) $href, ENT_QUOTES, 'UTF-8' ) );
			$hash = strpos( $href, '#' );
			if ( false !== $hash ) {
				$href = substr( $href, 0, $hash );
			}
			if ( '' === $href ) {
				continue;
			}
			if ( 0 === strpos( $href, '//' ) ) {
				$href = 'https:' . $href;
			} elseif ( '/' === $href[0] ) {
				if ( '' === $base ) {
					continue;
				}
				$href = $base . $href;
			}
			if ( ! preg_match( '#^https?://[^\s/?\#]+#i', $href ) || preg_match( '/\s/', $href ) ) {
				continue; // mailto:, tel:, javascript:, relative paths and malformed URLs are skipped.
			}
			if ( strlen( $href ) > 2000 ) {
				continue;
			}
			$out[ $href ] = true;
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		return array_keys( $out );
	}

	/**
	 * Lower-case host of a URL.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function host( $url ) {
		$host = parse_url( (string) $url, PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- pure class.
		return is_string( $host ) ? strtolower( $host ) : '';
	}

	/**
	 * Is the status code a broken link?
	 *
	 * @param int $code HTTP status (0 = network error).
	 * @return bool
	 */
	public static function is_broken( $code ) {
		$code = (int) $code;
		return 0 === $code || $code >= 400;
	}
}
