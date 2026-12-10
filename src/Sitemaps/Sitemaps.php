<?php
/**
 * XML, image and Google News sitemaps.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Sitemaps;

use Advercio\SEO\Core\AbstractModule;
use Advercio\SEO\Core\Conflicts;
use Advercio\SEO\Frontend\Template;
use Advercio\SEO\Meta\Meta;

defined( 'ABSPATH' ) || exit;

/**
 * Routes:
 *   /sitemap_index.xml
 *   /sitemap-pt-{post_type}-{n}.xml
 *   /sitemap-tax-{taxonomy}-{n}.xml
 *   /news-sitemap.xml
 *   /video-sitemap.xml
 *   /advercio-sitemap.xsl
 */
class Sitemaps extends AbstractModule {

	const QV         = 'advercio_sitemap';
	const CACHE_VER  = 'advercio_seo_sitemap_cache_ver';
	const REWRITE_OK = 'advercio_seo_rewrite_version';

	/**
	 * Module id.
	 *
	 * @return string
	 */
	public function id() {
		return 'sitemaps';
	}

	/**
	 * Active when enabled and no other SEO plugin owns sitemaps.
	 *
	 * @return bool
	 */
	public function is_active() {
		return ( $this->settings->get( 'sitemap_enabled' ) || $this->settings->get( 'news_enabled' ) ) && Conflicts::should_output( $this->settings );
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'init', array( $this, 'rewrites' ), 5 );
		add_action( 'init', array( $this, 'maybe_flush' ), 99 );
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		add_action( 'template_redirect', array( $this, 'serve' ), 0 );
		add_filter( 'redirect_canonical', array( $this, 'no_trailing_slash' ), 10, 2 );

		if ( $this->settings->get( 'sitemap_enabled' ) ) {
			add_filter( 'wp_sitemaps_enabled', '__return_false' );
		}

		foreach ( array( 'save_post', 'deleted_post', 'trashed_post', 'edited_term', 'delete_term', 'created_term' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'invalidate' ) );
		}
	}

	/**
	 * Rewrite rules.
	 *
	 * @return void
	 */
	public function rewrites() {
		add_rewrite_rule( '^sitemap_index\.xml$', 'index.php?' . self::QV . '=index', 'top' );
		add_rewrite_rule( '^sitemap-(pt|tax)-([a-z0-9_-]+)-([0-9]+)\.xml$', 'index.php?' . self::QV . '=$matches[1]:$matches[2]:$matches[3]', 'top' );
		add_rewrite_rule( '^news-sitemap\.xml$', 'index.php?' . self::QV . '=news', 'top' );
		add_rewrite_rule( '^video-sitemap\.xml$', 'index.php?' . self::QV . '=video', 'top' );
		add_rewrite_rule( '^advercio-sitemap\.xsl$', 'index.php?' . self::QV . '=xsl', 'top' );
		add_rewrite_rule( '^wp-sitemap\.xml$', 'index.php?' . self::QV . '=legacy', 'top' );
	}

	/**
	 * Flush rewrite rules once after install/upgrade.
	 *
	 * @return void
	 */
	public function maybe_flush() {
		$want = ADVERCIO_SEO_VERSION;
		if ( get_option( self::REWRITE_OK ) !== $want ) {
			flush_rewrite_rules( false );
			update_option( self::REWRITE_OK, $want, true );
		}
	}

	/**
	 * Register query var.
	 *
	 * @param string[] $vars Vars.
	 * @return string[]
	 */
	public function query_vars( $vars ) {
		$vars[] = self::QV;
		return $vars;
	}

	/**
	 * Prevent canonical redirect adding a trailing slash to sitemap URLs.
	 *
	 * @param string|false $redirect Redirect URL.
	 * @param string       $requested Requested URL.
	 * @return string|false
	 */
	public function no_trailing_slash( $redirect, $requested ) {
		if ( get_query_var( self::QV ) ) {
			return false;
		}
		return $redirect;
	}

	/**
	 * Bump cache version.
	 *
	 * @return void
	 */
	public static function invalidate() {
		update_option( self::CACHE_VER, uniqid( '', true ), false ); // Unique even within the same second.
	}

	/**
	 * Sitemap URL helper.
	 *
	 * @param string $kind pt|tax.
	 * @param string $name Object name.
	 * @param int    $page Page.
	 * @return string
	 */
	public static function url( $kind, $name, $page = 1 ) {
		return home_url( sprintf( '/sitemap-%s-%s-%d.xml', $kind, $name, $page ) );
	}

	/**
	 * Route request.
	 *
	 * @return void
	 */
	public function serve() {
		$request = (string) get_query_var( self::QV );
		if ( '' === $request && $this->settings->get( 'sitemap_enabled' ) && 'index' === get_query_var( 'sitemap' ) ) {
			$request = 'legacy'; // Core /wp-sitemap.xml rule matched; send crawlers to our index.
		}
		if ( '' === $request ) {
			return;
		}
		if ( 'legacy' === $request ) {
			wp_safe_redirect( home_url( '/sitemap_index.xml' ), 301, 'Advercio SEO' );
			exit;
		}
		if ( 'xsl' === $request ) {
			$this->send( self::xsl(), 'text/xsl' );
		}

		$xml = $this->render( $request );
		if ( null === $xml ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			return;
		}
		$this->send( $xml, 'application/xml' );
	}

	/**
	 * Send response and exit.
	 *
	 * @param string $body Body.
	 * @param string $type Content type.
	 * @return void
	 */
	private function send( $body, $type ) {
		status_header( 200 );
		header( 'Content-Type: ' . $type . '; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex, follow', true );
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML escaped by Xml renderer.
		exit;
	}

	/**
	 * Render (cached) XML for a request token. Null when not found.
	 *
	 * @param string $request Token.
	 * @return string|null
	 */
	public function render( $request ) {
		$key    = 'advercio_sm_' . md5( $request . '|' . get_option( self::CACHE_VER, 0 ) . '|' . ADVERCIO_SEO_VERSION );
		$cached = 'news' === $request ? false : get_transient( $key ); // News sitemap is time-sensitive.
		if ( is_string( $cached ) ) {
			return $cached;
		}
		$xml = $this->build( $request );
		if ( null !== $xml && 'news' !== $request ) {
			set_transient( $key, $xml, 12 * HOUR_IN_SECONDS );
		}
		return $xml;
	}

	/**
	 * Build XML.
	 *
	 * @param string $request Token.
	 * @return string|null
	 */
	public function build( $request ) {
		$xsl = home_url( '/advercio-sitemap.xsl' );
		if ( 'index' === $request ) {
			return $this->settings->get( 'sitemap_enabled' ) ? Xml::index( $this->index_entries(), $xsl ) : null;
		}
		if ( 'news' === $request ) {
			return $this->settings->get( 'news_enabled' ) ? $this->news() : null;
		}
		if ( ! $this->settings->get( 'sitemap_enabled' ) ) {
			return null;
		}
		if ( 'video' === $request ) {
			return $this->settings->get( 'video_seo' ) ? $this->video() : null;
		}
		$parts = explode( ':', $request );
		if ( 3 !== count( $parts ) ) {
			return null;
		}
		list( $kind, $name, $page ) = $parts;
		$page = max( 1, (int) $page );
		if ( 'pt' === $kind && in_array( $name, $this->post_types(), true ) ) {
			$urls = $this->post_urls( $name, $page );
			return ( $urls || 1 === $page ) ? Xml::urlset( $urls, $xsl ) : null;
		}
		if ( 'tax' === $kind && in_array( $name, $this->taxonomies(), true ) ) {
			$urls = $this->term_urls( $name, $page );
			return ( $urls || 1 === $page ) ? Xml::urlset( $urls, $xsl ) : null;
		}
		return null;
	}

	/**
	 * Enabled post types (filtered to existing public ones).
	 *
	 * @return string[]
	 */
	public function post_types() {
		return array_values( array_intersect( (array) $this->settings->get( 'sitemap_post_types' ), Meta::post_types() ) );
	}

	/**
	 * Enabled taxonomies.
	 *
	 * @return string[]
	 */
	public function taxonomies() {
		return array_values( array_intersect( (array) $this->settings->get( 'sitemap_taxonomies' ), Meta::taxonomies() ) );
	}

	/**
	 * Entries per page.
	 *
	 * @return int
	 */
	private function per_page() {
		return min( 50000, max( 10, (int) $this->settings->get( 'sitemap_max_entries', 1000 ) ) );
	}

	/**
	 * Index entries.
	 *
	 * @return array<int, array{loc:string,lastmod?:string}>
	 */
	public function index_entries() {
		global $wpdb;
		$entries = array();
		foreach ( $this->post_types() as $type ) {
			$count = $this->count_posts( $type );
			$pages = max( 1, (int) ceil( $count / $this->per_page() ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$last = $wpdb->get_var( $wpdb->prepare( "SELECT MAX(post_modified_gmt) FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish'", $type ) );
			for ( $p = 1; $p <= $pages; $p++ ) {
				$entry = array( 'loc' => self::url( 'pt', $type, $p ) );
				if ( $last ) {
					$entry['lastmod'] = mysql2date( 'c', $last . ' +00:00', false );
				}
				if ( $count > 0 ) {
					$entries[] = $entry;
				}
			}
		}
		if ( $this->settings->get( 'video_seo' ) ) {
			$entries[] = array( 'loc' => home_url( '/video-sitemap.xml' ) );
		}
		foreach ( $this->taxonomies() as $tax ) {
			$count = (int) wp_count_terms(
				array(
					'taxonomy'   => $tax,
					'hide_empty' => true,
				)
			);
			$pages = (int) ceil( $count / $this->per_page() );
			for ( $p = 1; $p <= $pages; $p++ ) {
				$entries[] = array( 'loc' => self::url( 'tax', $tax, $p ) );
			}
		}
		return $entries;
	}

	/**
	 * SQL fragment excluding noindex posts.
	 *
	 * @return string
	 */
	private function noindex_exclusion() {
		global $wpdb;
		return $wpdb->prepare(
			"AND p.ID NOT IN (SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = 'noindex')",
			Meta::PREFIX . 'robots_index'
		);
	}

	/**
	 * Count indexable posts.
	 *
	 * @param string $type Post type.
	 * @return int
	 */
	private function count_posts( $type ) {
		global $wpdb;
		$exclude = $this->noindex_exclusion();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} p WHERE p.post_type = %s AND p.post_status = 'publish' AND p.post_password = '' {$exclude}", $type ) );
	}

	/**
	 * Post URLs for a page.
	 *
	 * @param string $type Post type.
	 * @param int    $page Page.
	 * @return array<int, array{loc:string,lastmod?:string,images?:array<int,array{loc:string}>}>
	 */
	public function post_urls( $type, $page ) {
		global $wpdb;
		$per     = $this->per_page();
		$exclude = $this->noindex_exclusion();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p WHERE p.post_type = %s AND p.post_status = 'publish' AND p.post_password = '' {$exclude} ORDER BY p.post_modified_gmt DESC, p.ID DESC LIMIT %d OFFSET %d", $type, $per, ( $page - 1 ) * $per ) );
		$ids = array_map( 'intval', (array) $ids );
		if ( ! $ids ) {
			return array();
		}
		_prime_post_caches( $ids, false, true );

		$host       = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$images_on  = (bool) $this->settings->get( 'sitemap_images' );
		$front_id   = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		$urls       = array();

		if ( 1 === $page && 'page' === $type && ! $front_id ) {
			$urls[] = array( 'loc' => home_url( '/' ) );
		}

		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( ! $post ) {
				continue;
			}
			$canonical = (string) Meta::post( $id, 'canonical' );
			$permalink = (string) get_permalink( $post );
			// Skip posts canonicalised elsewhere.
			if ( '' !== $canonical && untrailingslashit( $canonical ) !== untrailingslashit( $permalink ) ) {
				continue;
			}
			$entry = array(
				'loc'     => $id === $front_id ? home_url( '/' ) : $permalink,
				'lastmod' => mysql2date( 'c', $post->post_modified_gmt . ' +00:00', false ),
			);
			if ( $images_on ) {
				$images = array();
				$thumb  = (int) get_post_thumbnail_id( $post );
				if ( $thumb ) {
					$src = wp_get_attachment_image_url( $thumb, 'full' );
					if ( $src ) {
						$images[] = $src;
					}
				}
				$images = array_values( array_unique( array_merge( $images, Xml::images_from_html( $post->post_content, $host, 10, home_url() ) ) ) );
				if ( $images ) {
					$entry['images'] = array_map(
						static function ( $loc ) {
							return array( 'loc' => $loc );
						},
						array_slice( $images, 0, 10 )
					);
				}
			}
			$urls[] = $entry;
		}
		/**
		 * Filter URLs in a post-type sitemap page.
		 *
		 * @param array  $urls URLs.
		 * @param string $type Post type.
		 * @param int    $page Page.
		 */
		return (array) apply_filters( 'advercio_seo_sitemap_post_urls', $urls, $type, $page );
	}

	/**
	 * Term URLs for a page.
	 *
	 * @param string $tax  Taxonomy.
	 * @param int    $page Page.
	 * @return array<int, array{loc:string}>
	 */
	public function term_urls( $tax, $page ) {
		$per   = $this->per_page();
		$terms = get_terms(
			array(
				'taxonomy'   => $tax,
				'hide_empty' => true,
				'number'     => $per,
				'offset'     => ( $page - 1 ) * $per,
				'orderby'    => 'term_id',
			)
		);
		if ( is_wp_error( $terms ) ) {
			return array();
		}
		$urls = array();
		foreach ( $terms as $term ) {
			if ( 'noindex' === Meta::term( $term->term_id, 'robots_index' ) ) {
				continue;
			}
			$link = get_term_link( $term );
			if ( ! is_wp_error( $link ) ) {
				$urls[] = array( 'loc' => $link );
			}
		}
		return $urls;
	}

	/**
	 * Google News sitemap: articles published in the last 48 hours (max 1000).
	 *
	 * @return string
	 */
	public function news() {
		$types = array_values( array_intersect( (array) $this->settings->get( 'news_post_types' ), Meta::post_types() ) );
		$items = array();
		if ( $types ) {
			$query = new \WP_Query(
				array(
					'post_type'              => $types,
					'post_status'            => 'publish',
					'has_password'           => false,
					'posts_per_page'         => 1000, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Google News sitemap limit.
					'orderby'                => 'date',
					'order'                  => 'DESC',
					'no_found_rows'          => true,
					'update_post_term_cache' => false,
					'date_query'             => array(
						array(
							'column' => 'post_date_gmt',
							'after'  => gmdate( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS ),
						),
					),
				)
			);
			foreach ( $query->posts as $post ) {
				if ( Meta::post( $post->ID, 'news_exclude' ) || 'noindex' === Meta::post( $post->ID, 'robots_index' ) ) {
					continue;
				}
				$items[] = array(
					'loc'   => (string) get_permalink( $post ),
					'title' => wp_strip_all_tags( get_the_title( $post ) ),
					'date'  => (string) get_post_time( 'c', true, $post ),
				);
			}
		}
		return Xml::news( $items, self::publication_name( $this->settings ), self::publication_language( $this->settings ) );
	}

	/**
	 * Video sitemap: the 1,000 most recently modified indexable posts that embed a video.
	 *
	 * @return string
	 */
	public function video() {
		global $wpdb;
		$types = $this->post_types();
		$pages = array();
		if ( $types ) {
			$place   = implode( ',', array_fill( 0, count( $types ), '%s' ) );
			$exclude = $this->noindex_exclusion();
			$like    = array( '%youtube%', '%youtu.be%', '%vimeo.com%', '%<video%', '%[video%' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p WHERE p.post_status = 'publish' AND p.post_password = '' AND p.post_type IN ($place) {$exclude} AND ( p.post_content LIKE %s OR p.post_content LIKE %s OR p.post_content LIKE %s OR p.post_content LIKE %s OR p.post_content LIKE %s ) ORDER BY p.post_modified_gmt DESC, p.ID DESC LIMIT 1000", array_merge( $types, $like ) ) );
			$ids = array_map( 'intval', (array) $ids );
			_prime_post_caches( $ids, false, true );
			foreach ( $ids as $id ) {
				$post = get_post( $id );
				if ( ! $post ) {
					continue;
				}
				$canonical = (string) Meta::post( $id, 'canonical' );
				$permalink = (string) get_permalink( $post );
				if ( '' !== $canonical && untrailingslashit( $canonical ) !== untrailingslashit( $permalink ) ) {
					continue;
				}
				$videos = self::post_videos( $post );
				if ( $videos ) {
					$pages[] = array(
						'loc'    => $permalink,
						'date'   => (string) get_post_time( 'c', true, $post ),
						'videos' => $videos,
					);
				}
			}
		}
		return Video::sitemap( $pages );
	}

	/**
	 * Videos in a post, completed with title, description and thumbnail (see Video::complete()).
	 *
	 * @param \WP_Post $post Post.
	 * @return array<int, array<string, string>>
	 */
	public static function post_videos( $post ) {
		$home   = home_url();
		$parts  = wp_parse_url( $home );
		$host   = isset( $parts['host'] ) ? (string) $parts['host'] : '';
		$base   = ( isset( $parts['scheme'] ) ? $parts['scheme'] : 'https' ) . '://' . $host . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
		$videos = Video::detect( (string) $post->post_content, $host, $base );
		if ( ! $videos ) {
			return array();
		}
		$desc = (string) Meta::post( $post->ID, 'description' );
		if ( '' === $desc ) {
			$desc = '' !== $post->post_excerpt ? wp_strip_all_tags( $post->post_excerpt ) : Template::excerpt( (string) $post->post_content );
		}
		$image = (string) Meta::post( $post->ID, 'og_image' );
		if ( '' === $image && get_post_thumbnail_id( $post ) ) {
			$image = (string) wp_get_attachment_image_url( (int) get_post_thumbnail_id( $post ), 'full' );
		}
		return Video::complete( $videos, wp_strip_all_tags( get_the_title( $post ) ), $desc, $image );
	}

	/**
	 * Publication name.
	 *
	 * @param \Advercio\SEO\Core\Settings $settings Settings.
	 * @return string
	 */
	public static function publication_name( $settings ) {
		$name = (string) $settings->get( 'news_publication_name' );
		return '' !== $name ? $name : wp_strip_all_tags( get_bloginfo( 'name' ) );
	}

	/**
	 * Publication language (ISO 639-1, e.g. "hi", "en"; Chinese keeps zh-cn/zh-tw).
	 *
	 * @param \Advercio\SEO\Core\Settings $settings Settings.
	 * @return string
	 */
	public static function publication_language( $settings ) {
		$lang = strtolower( (string) $settings->get( 'news_language' ) );
		if ( '' === $lang ) {
			$lang = strtolower( str_replace( '_', '-', get_locale() ) );
		}
		if ( 0 === strpos( $lang, 'zh-' ) ) {
			return $lang;
		}
		return substr( $lang, 0, strcspn( $lang, '-' ) );
	}

	/**
	 * Human-readable stylesheet.
	 *
	 * @return string
	 */
	public static function xsl() {
		return '<?xml version="1.0" encoding="UTF-8"?>
<xsl:stylesheet version="1.0" xmlns:xsl="http://www.w3.org/1999/XSL/Transform" xmlns:s="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">
<xsl:output method="html" encoding="UTF-8" indent="yes"/>
<xsl:template match="/">
<html><head><meta charset="UTF-8"/><title>XML Sitemap</title>
<style>body{font:14px/1.5 system-ui,sans-serif;margin:2rem;color:#1d2327}table{border-collapse:collapse;width:100%}th,td{text-align:left;padding:.4rem .6rem;border-bottom:1px solid #dcdcde}th{background:#f6f7f7}a{color:#2563eb}</style>
</head><body>
<h1>XML Sitemap</h1><p>Generated by Advercio SEO. This sitemap is for search engines.</p>
<xsl:if test="s:sitemapindex"><table><tr><th>Sitemap</th><th>Last modified</th></tr>
<xsl:for-each select="s:sitemapindex/s:sitemap"><tr><td><a href="{s:loc}"><xsl:value-of select="s:loc"/></a></td><td><xsl:value-of select="s:lastmod"/></td></tr></xsl:for-each></table></xsl:if>
<xsl:if test="s:urlset"><p><xsl:value-of select="count(s:urlset/s:url)"/> URLs</p><table><tr><th>URL</th><th>Images</th><th>Last modified</th></tr>
<xsl:for-each select="s:urlset/s:url"><tr><td><a href="{s:loc}"><xsl:value-of select="s:loc"/></a></td><td><xsl:value-of select="count(image:image)"/></td><td><xsl:value-of select="s:lastmod"/></td></tr></xsl:for-each></table></xsl:if>
</body></html>
</xsl:template>
</xsl:stylesheet>';
	}
}
