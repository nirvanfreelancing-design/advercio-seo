<?php
/**
 * XML sitemap renderers. Pure PHP (no WordPress dependency).
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Sitemaps;

/**
 * Renders sitemap index, URL set (with images) and Google News sitemaps.
 */
class Xml {

	/**
	 * Escape for XML text/attribute.
	 *
	 * @param string $s Value.
	 * @return string
	 */
	public static function e( $s ) {
		return htmlspecialchars( (string) $s, ENT_QUOTES | ENT_XML1, 'UTF-8' );
	}

	/**
	 * Header with optional stylesheet.
	 *
	 * @param string $xsl Stylesheet URL.
	 * @return string
	 */
	private static function head( $xsl ) {
		$out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		if ( '' !== $xsl ) {
			$out .= '<?xml-stylesheet type="text/xsl" href="' . self::e( $xsl ) . '"?>' . "\n";
		}
		return $out;
	}

	/**
	 * Sitemap index.
	 *
	 * @param array<int, array{loc:string,lastmod?:string}> $sitemaps Entries.
	 * @param string                                        $xsl      Stylesheet.
	 * @return string
	 */
	public static function index( array $sitemaps, $xsl = '' ) {
		$out = self::head( $xsl ) . '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		foreach ( $sitemaps as $s ) {
			$out .= "\t<sitemap>\n\t\t<loc>" . self::e( $s['loc'] ) . "</loc>\n";
			if ( ! empty( $s['lastmod'] ) ) {
				$out .= "\t\t<lastmod>" . self::e( $s['lastmod'] ) . "</lastmod>\n";
			}
			$out .= "\t</sitemap>\n";
		}
		return $out . "</sitemapindex>\n";
	}

	/**
	 * URL set.
	 *
	 * @param array<int, array{loc:string,lastmod?:string,images?:array<int,array{loc:string,title?:string}>}> $urls Entries.
	 * @param string                                                                                           $xsl  Stylesheet.
	 * @return string
	 */
	public static function urlset( array $urls, $xsl = '' ) {
		$has_images = false;
		foreach ( $urls as $u ) {
			if ( ! empty( $u['images'] ) ) {
				$has_images = true;
				break;
			}
		}
		$out = self::head( $xsl ) . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"' . ( $has_images ? ' xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"' : '' ) . ">\n";
		foreach ( $urls as $u ) {
			$out .= "\t<url>\n\t\t<loc>" . self::e( $u['loc'] ) . "</loc>\n";
			if ( ! empty( $u['lastmod'] ) ) {
				$out .= "\t\t<lastmod>" . self::e( $u['lastmod'] ) . "</lastmod>\n";
			}
			if ( ! empty( $u['images'] ) ) {
				foreach ( $u['images'] as $img ) {
					$out .= "\t\t<image:image>\n\t\t\t<image:loc>" . self::e( $img['loc'] ) . "</image:loc>\n\t\t</image:image>\n";
				}
			}
			$out .= "\t</url>\n";
		}
		return $out . "</urlset>\n";
	}

	/**
	 * Google News sitemap.
	 *
	 * @param array<int, array{loc:string,title:string,date:string}> $articles Articles.
	 * @param string                                                 $name     Publication name.
	 * @param string                                                 $language ISO 639 language code.
	 * @return string
	 */
	public static function news( array $articles, $name, $language ) {
		$out = self::head( '' ) . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">' . "\n";
		foreach ( $articles as $a ) {
			$out .= "\t<url>\n\t\t<loc>" . self::e( $a['loc'] ) . "</loc>\n\t\t<news:news>\n";
			$out .= "\t\t\t<news:publication>\n\t\t\t\t<news:name>" . self::e( $name ) . "</news:name>\n\t\t\t\t<news:language>" . self::e( $language ) . "</news:language>\n\t\t\t</news:publication>\n";
			$out .= "\t\t\t<news:publication_date>" . self::e( $a['date'] ) . "</news:publication_date>\n";
			$out .= "\t\t\t<news:title>" . self::e( $a['title'] ) . "</news:title>\n";
			$out .= "\t\t</news:news>\n\t</url>\n";
		}
		return $out . "</urlset>\n";
	}

	/**
	 * Extract image URLs from HTML content.
	 *
	 * @param string $html  Content.
	 * @param string $host  Only keep images from this host ('' = any).
	 * @param int    $limit Max images.
	 * @param string $base  Site base URL used to absolutise root-relative paths ('' = drop relative URLs).
	 * @return string[]
	 */
	public static function images_from_html( $html, $host = '', $limit = 10, $base = '' ) {
		if ( ! preg_match_all( '/<img\b[^>]*?\bsrc\s*=\s*["\']([^"\']+)["\']/i', (string) $html, $m ) ) {
			return array();
		}
		$out = array();
		foreach ( $m[1] as $src ) {
			$src = html_entity_decode( $src, ENT_QUOTES, 'UTF-8' );
			if ( 0 === strpos( $src, 'data:' ) ) {
				continue;
			}
			if ( 0 === strpos( $src, '//' ) ) {
				$src = 'https:' . $src;
			} elseif ( ! preg_match( '#^https?://#i', $src ) ) {
				// Sitemaps require absolute URLs.
				if ( '' === $base || 0 !== strpos( $src, '/' ) ) {
					continue;
				}
				$src = rtrim( $base, '/' ) . $src;
			}
			if ( '' !== $host ) {
				$h = parse_url( $src, PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
				if ( $h && strcasecmp( $h, $host ) !== 0 ) {
					continue;
				}
			}
			$out[ $src ] = true;
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		return array_keys( $out );
	}
}
