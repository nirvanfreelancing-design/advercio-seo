<?php
/**
 * Virtual robots.txt management.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Frontend;

use Advercio\SEO\Core\AbstractModule;
use Advercio\SEO\Core\Conflicts;

defined( 'ABSPATH' ) || exit;

/**
 * Extends the WordPress virtual robots.txt. A physical robots.txt file takes precedence
 * at the web-server level; the Technical SEO screen reports that case.
 */
class RobotsTxt extends AbstractModule {

	/**
	 * Module id.
	 *
	 * @return string
	 */
	public function id() {
		return 'robots_txt';
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'robots_txt', array( $this, 'filter' ), 20, 2 );
	}

	/**
	 * Filter robots.txt.
	 *
	 * @param string $output Existing output.
	 * @param bool   $is_public Whether the site is public.
	 * @return string
	 */
	public function filter( $output, $is_public ) {
		if ( ! $is_public ) {
			return $output; // Respect "Discourage search engines".
		}
		$custom = trim( (string) $this->settings->get( 'robots_txt_custom' ) );
		if ( '' !== $custom ) {
			$output = rtrim( (string) $output ) . "\n\n# Advercio SEO custom rules\n" . self::clean_rules( $custom ) . "\n";
		}
		if ( $this->settings->get( 'sitemap_enabled' ) && Conflicts::should_output( $this->settings ) ) {
			// Remove the core sitemap line (core sitemaps are disabled when ours are on).
			$output = (string) preg_replace( '#^Sitemap:\s*\S*wp-sitemap\.xml\s*$#mi', '', (string) $output );
			$output = rtrim( $output ) . "\n\nSitemap: " . esc_url_raw( home_url( '/sitemap_index.xml' ) ) . "\n";
			if ( $this->settings->get( 'news_enabled' ) ) {
				$output .= 'Sitemap: ' . esc_url_raw( home_url( '/news-sitemap.xml' ) ) . "\n";
			}
		}
		return $output;
	}

	/**
	 * Keep only syntactically valid robots.txt lines.
	 *
	 * @param string $rules Raw rules.
	 * @return string
	 */
	public static function clean_rules( $rules ) {
		$allowed = array( 'user-agent', 'disallow', 'allow', 'crawl-delay', 'sitemap', 'host' );
		$out     = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $rules ) as $line ) {
			$line = trim( (string) $line );
			if ( '' === $line || 0 === strpos( $line, '#' ) ) {
				$out[] = $line;
				continue;
			}
			$pos = strpos( $line, ':' );
			if ( false === $pos ) {
				continue;
			}
			$directive = strtolower( trim( substr( $line, 0, $pos ) ) );
			if ( in_array( $directive, $allowed, true ) ) {
				$out[] = $line;
			}
		}
		return trim( implode( "\n", $out ) );
	}
}
