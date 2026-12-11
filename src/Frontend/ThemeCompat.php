<?php
/**
 * Theme compatibility and the integration contract for Advercio products.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Frontend;

use Advercio\SEO\Admin\Inspector;

defined( 'ABSPATH' ) || exit;

/**
 * What the active theme supports, a live check of the pages it renders for duplicate SEO
 * tags, and the registry other (Advercio) products use to announce their integration.
 *
 * Nothing here changes frontend output; it only reports.
 */
class ThemeCompat {

	const OPTION   = 'advercio_seo_theme_check';
	const FEATURE  = 'advercio-seo';
	const MAX_URLS = 3;

	/**
	 * Theme support declared with add_theme_support( 'advercio-seo', $args ), normalised.
	 *
	 * Args: `breadcrumbs` (bool, the theme prints advercio_seo_breadcrumbs() itself),
	 * `schema` (bool, the theme prints no JSON-LD / microdata of its own).
	 *
	 * @return array{declared:bool,breadcrumbs:bool,schema:bool}
	 */
	public static function declared_support() {
		$support = get_theme_support( self::FEATURE );
		if ( ! $support ) {
			return array(
				'declared'    => false,
				'breadcrumbs' => false,
				'schema'      => false,
			);
		}
		$args = is_array( $support ) && isset( $support[0] ) && is_array( $support[0] ) ? $support[0] : array();
		return array(
			'declared'    => true,
			'breadcrumbs' => ! empty( $args['breadcrumbs'] ),
			'schema'      => ! empty( $args['schema'] ),
		);
	}

	/**
	 * Facts about the active theme.
	 *
	 * @return array{name:string,version:string,stylesheet:string,parent:string,block_theme:bool,title_tag:bool,support:array{declared:bool,breadcrumbs:bool,schema:bool}}
	 */
	public static function status() {
		$theme  = wp_get_theme();
		$parent = $theme->parent();
		$block  = function_exists( 'wp_is_block_theme' ) && wp_is_block_theme();
		return array(
			'name'        => (string) $theme->get( 'Name' ),
			'version'     => (string) $theme->get( 'Version' ),
			'stylesheet'  => (string) $theme->get_stylesheet(),
			'parent'      => $parent ? (string) $parent->get( 'Name' ) : '',
			'block_theme' => $block,
			// Block themes don't declare title-tag; WordPress prints their title through wp_get_document_title().
			'title_tag'   => $block || current_theme_supports( 'title-tag' ),
			'support'     => self::declared_support(),
		);
	}

	/**
	 * Theme identity used to tell whether a stored check is still about the active theme.
	 *
	 * @return string
	 */
	public static function fingerprint() {
		$theme = wp_get_theme();
		return $theme->get_stylesheet() . '@' . $theme->get( 'Version' );
	}

	/**
	 * Pages the live check fetches: the homepage, the newest post and the newest page.
	 *
	 * @return string[]
	 */
	public static function sample_urls() {
		$urls = array( home_url( '/' ) );
		foreach ( array( 'post', 'page' ) as $type ) {
			$ids = get_posts(
				array(
					'post_type'      => $type,
					'post_status'    => 'publish',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'has_password'   => false,
					'no_found_rows'  => true,
				)
			);
			if ( $ids ) {
				$url = (string) get_permalink( (int) $ids[0] );
				if ( '' !== $url && ! in_array( $url, $urls, true ) ) {
					$urls[] = $url;
				}
			}
		}
		return array_slice( $urls, 0, self::MAX_URLS );
	}

	/**
	 * Fetch the sample pages and record which SEO tags appear more than once and whether
	 * Advercio SEO's own output is present. Runs only on an admin's request.
	 *
	 * @return array{time:int,theme:string,pages:array<int,array{url:string,status:int,error:string,duplicates:array<string,int>,ours:bool,title:string}>}
	 */
	public static function run_check() {
		$pages = array();
		foreach ( self::sample_urls() as $url ) {
			$r = Inspector::inspect( $url );
			if ( is_wp_error( $r ) ) {
				$pages[] = array(
					'url'        => $url,
					'status'     => 0,
					'error'      => $r->get_error_message(),
					'duplicates' => array(),
					'ours'       => false,
					'title'      => '',
				);
				continue;
			}
			$pages[] = self::summarize( $url, $r );
		}
		$result = array(
			'time'  => time(),
			'theme' => self::fingerprint(),
			'pages' => $pages,
		);
		update_option( self::OPTION, $result, false );
		return $result;
	}

	/**
	 * Reduce an inspection to what the theme card shows. Pure apart from esc functions (testable).
	 *
	 * @param string               $url URL.
	 * @param array<string, mixed> $r   Result of Inspector::inspect() / parse() plus status.
	 * @return array{url:string,status:int,error:string,duplicates:array<string,int>,ours:bool,title:string}
	 */
	public static function summarize( $url, array $r ) {
		return array(
			'url'        => (string) $url,
			'status'     => isset( $r['status'] ) ? (int) $r['status'] : 200,
			'error'      => '',
			'duplicates' => Inspector::duplicates( $r ),
			'ours'       => ! empty( $r['advercio'] ),
			'title'      => isset( $r['title'] ) ? (string) $r['title'] : '',
		);
	}

	/**
	 * The last stored check, or null when none was run for the active theme.
	 *
	 * @return array{time:int,theme:string,pages:array<int,array<string,mixed>>}|null
	 */
	public static function last_check() {
		$stored = get_option( self::OPTION );
		if ( ! is_array( $stored ) || empty( $stored['theme'] ) || self::fingerprint() !== $stored['theme'] ) {
			return null;
		}
		return $stored;
	}

	/**
	 * Products that announced an integration through the `advercio_seo_integrations` filter.
	 *
	 * Each entry: `label` (required), optional `version`, `description` and `url` (a settings
	 * screen in this admin). Invalid entries are dropped.
	 *
	 * @return array<string, array{label:string,version:string,description:string,url:string}>
	 */
	public static function integrations() {
		/**
		 * Register an integration (Advercio theme, Visual Builder, Story Studio, VSK News Core...).
		 *
		 * @param array<string, array<string, string>> $integrations id => details.
		 */
		$raw = apply_filters( 'advercio_seo_integrations', array() );
		$out = array();
		foreach ( is_array( $raw ) ? $raw : array() as $id => $item ) {
			$id = sanitize_key( (string) $id );
			if ( '' === $id || ! is_array( $item ) || empty( $item['label'] ) || ! is_scalar( $item['label'] ) ) {
				continue;
			}
			$url = isset( $item['url'] ) ? esc_url_raw( (string) $item['url'] ) : '';
			if ( '' !== $url && 0 !== strpos( $url, admin_url() ) ) {
				$url = ''; // Only links inside this admin.
			}
			$out[ $id ] = array(
				'label'       => sanitize_text_field( (string) $item['label'] ),
				'version'     => isset( $item['version'] ) && is_scalar( $item['version'] ) ? sanitize_text_field( (string) $item['version'] ) : '',
				'description' => isset( $item['description'] ) && is_scalar( $item['description'] ) ? sanitize_text_field( (string) $item['description'] ) : '',
				'url'         => $url,
			);
		}
		ksort( $out );
		return $out;
	}
}
