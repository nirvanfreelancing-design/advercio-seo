<?php
/**
 * URL inspector: fetches a page of this site and reports measured head/schema output.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Admin;

use Advercio\SEO\Schema\Validator;

defined( 'ABSPATH' ) || exit;

/**
 * Only URLs on the site's own host can be inspected (prevents SSRF).
 */
class Inspector {

	/**
	 * Whether URL is on this site.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function is_own_url( $url ) {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		$home = wp_parse_url( home_url(), PHP_URL_HOST );
		$scheme = wp_parse_url( $url, PHP_URL_SCHEME );
		return is_string( $host ) && is_string( $home ) && strtolower( $host ) === strtolower( $home ) && in_array( $scheme, array( 'http', 'https' ), true );
	}

	/**
	 * Inspect.
	 *
	 * @param string $url URL.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function inspect( $url ) {
		if ( ! self::is_own_url( $url ) ) {
			return new \WP_Error( 'advercio_seo_foreign_url', __( 'Only URLs on this site can be inspected.', 'advercio-seo' ) );
		}
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 15,
				'redirection' => 0,
				'user-agent'  => 'AdvercioSEO-Inspector/' . ADVERCIO_SEO_VERSION,
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );
		$out  = self::parse( $body );

		$out['url']          = $url;
		$out['status']       = $code;
		$out['location']     = (string) wp_remote_retrieve_header( $response, 'location' );
		$out['x_robots_tag'] = (string) wp_remote_retrieve_header( $response, 'x-robots-tag' );
		$out['checked_at']   = gmdate( 'c' );
		return $out;
	}

	/**
	 * Head tags that appear more than once on a page (from parse()). Pure (testable).
	 *
	 * Duplicates usually mean a theme hard-codes its own tags in header.php, or another
	 * plugin prints them as well.
	 *
	 * @param array<string, mixed> $head Result of parse().
	 * @return array<string, int> Tag label => count, only for tags found more than once.
	 */
	public static function duplicates( array $head ) {
		$counts = array(
			'<title>'                   => isset( $head['title_count'] ) ? (int) $head['title_count'] : 0,
			'meta description'          => isset( $head['description'] ) ? count( (array) $head['description'] ) : 0,
			'canonical'                 => isset( $head['canonical'] ) ? count( (array) $head['canonical'] ) : 0,
			'meta robots'               => isset( $head['robots'] ) ? count( (array) $head['robots'] ) : 0,
			'og:title'                  => isset( $head['og_title_count'] ) ? (int) $head['og_title_count'] : 0,
			'JSON-LD'                   => isset( $head['schema_raw'] ) ? count( (array) $head['schema_raw'] ) : 0,
		);
		return array_filter(
			$counts,
			static function ( $n ) {
				return $n > 1;
			}
		);
	}

	/**
	 * Parse HTML head output. Pure (testable).
	 *
	 * @param string $html HTML.
	 * @return array<string, mixed>
	 */
	public static function parse( $html ) {
		$out = array(
			'title'        => '',
			'title_count'  => 0,
			'og_title_count' => 0,
			'description'  => array(),
			'canonical'    => array(),
			'robots'       => array(),
			'og'           => array(),
			'schema'       => array(),
			'schema_raw'   => array(),
			'schema_issues' => array(),
			'h1'           => 0,
			'advercio'     => false,
		);
		if ( '' === trim( $html ) ) {
			return $out;
		}
		$out['advercio'] = false !== strpos( $html, '<!-- Advercio SEO ' );
		$prev            = libxml_use_internal_errors( true );
		$doc             = new \DOMDocument();
		$doc->loadHTML( '<?xml encoding="UTF-8">' . $html );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );

		foreach ( $doc->getElementsByTagName( 'title' ) as $title ) {
			// Inline SVG icons carry their own <title> elements; only document titles count.
			for ( $node = $title->parentNode; $node; $node = $node->parentNode ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				if ( 'svg' === strtolower( (string) $node->nodeName ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
					continue 2;
				}
			}
			if ( 0 === $out['title_count'] ) {
				$out['title'] = trim( (string) $title->textContent /* phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase */ );
			}
			++$out['title_count'];
		}
		foreach ( $doc->getElementsByTagName( 'meta' ) as $meta ) {
			$name     = strtolower( (string) $meta->getAttribute( 'name' ) );
			$property = strtolower( (string) $meta->getAttribute( 'property' ) );
			$content  = (string) $meta->getAttribute( 'content' );
			if ( 'description' === $name ) {
				$out['description'][] = $content;
			} elseif ( 'robots' === $name ) {
				$out['robots'][] = $content;
			} elseif ( 'og:title' === $property ) {
				$out['og']['og:title'] = isset( $out['og']['og:title'] ) ? $out['og']['og:title'] : $content;
				++$out['og_title_count'];
			} elseif ( 0 === strpos( $property, 'og:' ) || 0 === strpos( $name, 'twitter:' ) ) {
				$out['og'][ '' !== $property ? $property : $name ] = $content;
			}
		}
		foreach ( $doc->getElementsByTagName( 'link' ) as $link ) {
			if ( 'canonical' === strtolower( (string) $link->getAttribute( 'rel' ) ) ) {
				$out['canonical'][] = (string) $link->getAttribute( 'href' );
			}
		}
		$out['h1'] = $doc->getElementsByTagName( 'h1' )->length;

		$graph = array();
		foreach ( $doc->getElementsByTagName( 'script' ) as $script ) {
			if ( 'application/ld+json' !== strtolower( (string) $script->getAttribute( 'type' ) ) ) {
				continue;
			}
			$raw  = trim( (string) $script->textContent /* phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase */ );
			$data = json_decode( $raw, true );
			$out['schema_raw'][] = $raw;
			if ( ! is_array( $data ) ) {
				$out['schema_issues'][] = array(
					'severity' => 'error',
					'type'     => 'json',
					'message'  => 'Invalid JSON-LD block.',
				);
				continue;
			}
			if ( isset( $data['@graph'] ) && is_array( $data['@graph'] ) ) {
				$graph = array_merge( $graph, $data['@graph'] );
			} elseif ( isset( $data[0] ) ) {
				$graph = array_merge( $graph, $data );
			} else {
				$graph[] = $data;
			}
		}
		foreach ( $graph as $piece ) {
			if ( is_array( $piece ) && isset( $piece['@type'] ) ) {
				$out['schema'][] = implode( '/', (array) $piece['@type'] );
			}
		}
		$out['schema_issues'] = array_merge( $out['schema_issues'], Validator::validate( array_values( array_filter( $graph, 'is_array' ) ) ) );
		if ( count( $out['schema_raw'] ) > 1 ) {
			$out['schema_issues'][] = array(
				'severity' => 'warning',
				'type'     => 'duplicate',
				'message'  => sprintf( '%d separate JSON-LD blocks found; another plugin or the theme may also output schema.', count( $out['schema_raw'] ) ),
			);
		}
		return $out;
	}
}
