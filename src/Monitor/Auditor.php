<?php
/**
 * Technical SEO audit (site-level + content-level), run by cron or on demand.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Monitor;

use Advercio\SEO\Analysis\Text;
use Advercio\SEO\Core\Conflicts;
use Advercio\SEO\Core\Settings;
use Advercio\SEO\Meta\Meta;
use Advercio\SEO\Redirects\Matcher;
use Advercio\SEO\Redirects\Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Audit runner. Content checks are batched to keep each run bounded.
 */
class Auditor {

	const BATCH = 500;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Site-level checks: returns raw results (also used by the diagnostics screen).
	 *
	 * @return array<int, array{type:string,severity:string,message:string,suggestion:string,ok:bool}>
	 */
	public function site_checks() {
		$checks = array();
		$add    = static function ( $type, $ok, $severity, $message, $suggestion = '' ) use ( &$checks ) {
			$checks[] = array(
				'type'       => $type,
				'ok'         => (bool) $ok,
				'severity'   => $severity,
				'message'    => $message,
				'suggestion' => $suggestion,
			);
		};

		$public = (bool) get_option( 'blog_public' );
		$add( 'site_noindex', $public, 'critical', $public ? __( 'Search engines are allowed to index the site.', 'advercio-seo' ) : __( 'Settings → Reading → "Discourage search engines" is enabled. The whole site is noindex.', 'advercio-seo' ), __( 'Disable it when the site is ready to launch.', 'advercio-seo' ) );

		$https = 0 === strpos( home_url(), 'https://' );
		$add( 'https', $https, 'error', $https ? __( 'Site URL uses HTTPS.', 'advercio-seo' ) : __( 'Site URL does not use HTTPS.', 'advercio-seo' ), __( 'Install a TLS certificate and update the WordPress and Site Address.', 'advercio-seo' ) );

		$pretty = '' !== (string) get_option( 'permalink_structure' );
		$add( 'permalinks', $pretty, 'warning', $pretty ? __( 'Pretty permalinks are enabled.', 'advercio-seo' ) : __( 'Plain permalinks (?p=123) are in use; sitemaps and readable URLs need pretty permalinks.', 'advercio-seo' ), __( 'Choose a permalink structure under Settings → Permalinks.', 'advercio-seo' ) );

		$robots_file = file_exists( ABSPATH . 'robots.txt' );
		$add( 'robots_file', ! $robots_file, 'notice', $robots_file ? __( 'A physical robots.txt file exists; virtual robots.txt rules from Advercio SEO are not served.', 'advercio-seo' ) : __( 'robots.txt is generated virtually by WordPress.', 'advercio-seo' ), __( 'Remove the physical file or add the sitemap line to it manually.', 'advercio-seo' ) );

		$conflicts = Conflicts::active();
		$add( 'seo_conflict', empty( $conflicts ) || ! $this->settings->get( 'force_output' ), 'error', empty( $conflicts ) ? __( 'No other SEO plugin detected.', 'advercio-seo' ) : sprintf( /* translators: %s plugin names */ __( 'Other SEO plugin(s) active: %s. Advercio SEO frontend output is paused to avoid duplicates unless forced.', 'advercio-seo' ), implode( ', ', $conflicts ) ), __( 'Migrate data, then deactivate the other plugin.', 'advercio-seo' ) );

		$tagline = (string) get_bloginfo( 'description' );
		$default = 'Just another WordPress site' === $tagline;
		$add( 'tagline', ! $default, 'notice', $default ? __( 'The site tagline is the WordPress default.', 'advercio-seo' ) : __( 'Site tagline is customised.', 'advercio-seo' ), __( 'Update Settings → General → Tagline.', 'advercio-seo' ) );

		if ( $this->settings->get( 'news_enabled' ) ) {
			$named = '' !== (string) $this->settings->get( 'news_publication_name' );
			$add( 'news_publication', $named, 'warning', $named ? __( 'News publication name configured.', 'advercio-seo' ) : __( 'News sitemap uses the site title as publication name. It must match the name shown in Google News.', 'advercio-seo' ), __( 'Set it under Newsroom SEO settings.', 'advercio-seo' ) );
		}

		$rules = Repository::all();
		if ( $rules ) {
			$analysis = Matcher::analyze( $rules, (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
			$add( 'redirect_loops', empty( $analysis['loops'] ), 'error', empty( $analysis['loops'] ) ? __( 'No redirect loops.', 'advercio-seo' ) : sprintf( /* translators: %d count */ __( '%d redirect loop(s) detected.', 'advercio-seo' ), count( $analysis['loops'] ) ), __( 'Open Redirect Manager → Analysis.', 'advercio-seo' ) );
			$add( 'redirect_chains', empty( $analysis['chains'] ), 'warning', empty( $analysis['chains'] ) ? __( 'No redirect chains.', 'advercio-seo' ) : sprintf( /* translators: %d count */ __( '%d redirect chain(s) detected.', 'advercio-seo' ), count( $analysis['chains'] ) ), __( 'Point the first redirect directly at the final URL.', 'advercio-seo' ) );
		}
		return $checks;
	}

	/**
	 * Run full audit.
	 *
	 * @return array<string, int>
	 */
	public function run() {
		$start   = current_time( 'mysql', true );
		$types   = array();
		$counted = 0;

		foreach ( $this->site_checks() as $c ) {
			$types[] = $c['type'];
			if ( ! $c['ok'] ) {
				Issues::report(
					array(
						'type'       => $c['type'],
						'severity'   => $c['severity'],
						'message'    => $c['message'],
						'suggestion' => $c['suggestion'],
						'url'        => home_url( '/' ),
					)
				);
				++$counted;
			}
		}

		$content_types = array( 'missing_description', 'title_too_long', 'duplicate_title', 'duplicate_description', 'canonical_invalid', 'canonical_cross_domain', 'canonical_bad_target', 'thin_content', 'missing_alt', 'noindex_post', 'missing_featured_image' );
		$types         = array_merge( $types, $content_types );
		$counted      += $this->content_checks();

		$resolved = Issues::resolve_stale( $types, $start );
		update_option(
			'advercio_seo_last_audit',
			array(
				'time' => time(),
				'issues' => $counted,
				'resolved' => $resolved,
			),
			false
		);
		return array(
			'issues'   => $counted,
			'resolved' => $resolved,
		);
	}

	/**
	 * Content checks over published posts (bounded batch, newest first).
	 *
	 * @return int Issues reported.
	 */
	private function content_checks() {
		global $wpdb;
		$types = Meta::post_types();
		if ( ! $types ) {
			return 0;
		}
		$count = 0;
		$place = implode( ',', array_fill( 0, count( $types ), '%s' ) );

		// Duplicate titles (single grouped query).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
		$dupes = (array) $wpdb->get_results( $wpdb->prepare( "SELECT post_title, GROUP_CONCAT(ID) AS ids, COUNT(*) AS n FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($place) AND post_title <> '' GROUP BY post_title HAVING n > 1 LIMIT 200", $types ), ARRAY_A );
		$dupe_ids = array();
		foreach ( $dupes as $row ) {
			foreach ( array_map( 'intval', explode( ',', (string) $row['ids'] ) ) as $id ) {
				$dupe_ids[ $id ] = (int) $row['n'];
			}
		}

		// Duplicate custom meta descriptions (single grouped query).
		$meta_key = Meta::PREFIX . 'description';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		$ddupes    = (array) $wpdb->get_results( $wpdb->prepare( "SELECT GROUP_CONCAT(p.ID) AS ids, COUNT(*) AS n FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND pm.meta_value <> '' AND p.post_status = 'publish' AND p.post_type IN ($place) GROUP BY pm.meta_value HAVING COUNT(*) > 1 LIMIT 200", array_merge( array( $meta_key ), $types ) ), ARRAY_A );
		$ddupe_ids = array();
		foreach ( $ddupes as $row ) {
			foreach ( array_map( 'intval', explode( ',', (string) $row['ids'] ) ) as $id ) {
				$ddupe_ids[ $id ] = (int) $row['n'];
			}
		}

		$news_types = (array) $this->settings->get( 'news_post_types' );
		$auto_desc  = (bool) $this->settings->get( 'auto_description' );

		$q = new \WP_Query(
			array(
				'post_type'              => $types,
				'post_status'            => 'publish',
				'posts_per_page'         => self::BATCH,
				'orderby'                => 'modified',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'has_password'           => false,
			)
		);
		foreach ( $q->posts as $post ) {
			$url   = (string) get_permalink( $post );
			$base  = array(
				'object_type' => 'post',
				'object_id'   => $post->ID,
				'url'         => $url,
			);
			$noidx = 'noindex' === Meta::post( $post->ID, 'robots_index' );
			if ( $noidx ) {
				Issues::report(
					$base + array(
						'type' => 'noindex_post',
						'severity' => 'notice',
						'message' => sprintf( /* translators: %s title */ __( '"%s" is set to noindex.', 'advercio-seo' ), get_the_title( $post ) ),
						'suggestion' => __( 'Confirm this is intentional.', 'advercio-seo' ),
					)
				);
				++$count;
				continue; // Other checks are irrelevant for noindex pages.
			}
			$desc = (string) Meta::post( $post->ID, 'description' );
			if ( '' === $desc ) {
				Issues::report(
					$base + array(
						'type' => 'missing_description',
						'severity' => $auto_desc ? 'notice' : 'warning',
						'message' => sprintf( /* translators: %s title */ __( '"%s" has no custom meta description.', 'advercio-seo' ), get_the_title( $post ) ),
						'suggestion' => $auto_desc ? __( 'An automatic excerpt is used; a handwritten summary usually performs better.', 'advercio-seo' ) : __( 'Write a meta description.', 'advercio-seo' ),
					)
				);
				++$count;
			}
			$title = (string) Meta::post( $post->ID, 'title' );
			if ( '' !== $title && Text::length( $title ) > 70 ) {
				Issues::report(
					$base + array(
						'type' => 'title_too_long',
						'severity' => 'notice',
						'message' => sprintf( /* translators: %d length */ __( 'Custom SEO title is %d characters.', 'advercio-seo' ), Text::length( $title ) ),
						'suggestion' => __( 'Shorten to about 60 characters.', 'advercio-seo' ),
					)
				);
				++$count;
			}
			if ( isset( $dupe_ids[ $post->ID ] ) ) {
				Issues::report(
					$base + array(
						'type' => 'duplicate_title',
						'severity' => 'warning',
						'message' => sprintf( /* translators: 1: title 2: count */ __( '"%1$s" shares its title with %2$d other published item(s).', 'advercio-seo' ), get_the_title( $post ), $dupe_ids[ $post->ID ] - 1 ),
						'suggestion' => __( 'Give each page a distinct title or consolidate them.', 'advercio-seo' ),
					)
				);
				++$count;
			}
			if ( isset( $ddupe_ids[ $post->ID ] ) ) {
				Issues::report(
					$base + array(
						'type' => 'duplicate_description',
						'severity' => 'notice',
						'message' => sprintf( /* translators: 1: title 2: count */ __( '"%1$s" shares its meta description with %2$d other published item(s).', 'advercio-seo' ), get_the_title( $post ), $ddupe_ids[ $post->ID ] - 1 ),
						'suggestion' => __( 'Write a description that summarises this page specifically.', 'advercio-seo' ),
					)
				);
				++$count;
			}
			$canonical = self::canonical_issue( $post->ID, (string) Meta::post( $post->ID, 'canonical' ) );
			if ( $canonical ) {
				Issues::report( $base + $canonical );
				++$count;
			}
			$words = Text::word_count( Text::plain( $post->post_content ) );
			if ( 'page' !== $post->post_type && $words < 150 ) {
				Issues::report(
					$base + array(
						'type' => 'thin_content',
						'severity' => 'notice',
						'message' => sprintf( /* translators: %d words */ __( 'Only %d words of content.', 'advercio-seo' ), $words ),
						'suggestion' => __( 'Expand the article or consider noindex if it has little standalone value.', 'advercio-seo' ),
					)
				);
				++$count;
			}
			if ( preg_match_all( '#<img\b[^>]*>#i', $post->post_content, $m ) ) {
				$missing = 0;
				foreach ( $m[0] as $tag ) {
					if ( ! preg_match( '/\balt\s*=\s*["\']\s*[^"\'\s]/i', $tag ) ) {
						++$missing;
					}
				}
				if ( $missing ) {
					Issues::report(
						$base + array(
							'type' => 'missing_alt',
							'severity' => 'warning',
							'message' => sprintf( /* translators: %d count */ __( '%d image(s) without alt text.', 'advercio-seo' ), $missing ),
							'suggestion' => __( 'Describe each informative image in its alt attribute.', 'advercio-seo' ),
						)
					);
					++$count;
				}
			}
			if ( in_array( $post->post_type, $news_types, true ) && ! has_post_thumbnail( $post ) ) {
				Issues::report(
					$base + array(
						'type' => 'missing_featured_image',
						'severity' => 'warning',
						'message' => __( 'News article without a featured image.', 'advercio-seo' ),
						'suggestion' => __( 'Add a relevant image at least 1200px wide.', 'advercio-seo' ),
					)
				);
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Check a post's custom canonical URL.
	 *
	 * @param int    $post_id   Post id.
	 * @param string $canonical Custom canonical ('' = default self-canonical).
	 * @return array{type:string,severity:string,message:string,suggestion:string}|null
	 */
	public static function canonical_issue( $post_id, $canonical ) {
		$canonical = trim( $canonical );
		if ( '' === $canonical ) {
			return null;
		}
		$host   = wp_parse_url( $canonical, PHP_URL_HOST );
		$scheme = wp_parse_url( $canonical, PHP_URL_SCHEME );
		if ( ! is_string( $host ) || '' === $host || ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return array(
				'type'       => 'canonical_invalid',
				'severity'   => 'warning',
				'message'    => sprintf( /* translators: %s URL */ __( 'Custom canonical is not an absolute URL: %s', 'advercio-seo' ), $canonical ),
				'suggestion' => __( 'Use a full URL starting with https://, or clear the field to use the page\'s own URL.', 'advercio-seo' ),
			);
		}
		$home = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( ! is_string( $home ) || strtolower( $host ) !== strtolower( $home ) ) {
			return array(
				'type'       => 'canonical_cross_domain',
				'severity'   => 'notice',
				'message'    => sprintf( /* translators: %s URL */ __( 'Canonical points to another domain: %s', 'advercio-seo' ), $canonical ),
				'suggestion' => __( 'Correct for syndicated copies; otherwise this page will not be indexed on this site.', 'advercio-seo' ),
			);
		}
		$target = url_to_postid( $canonical );
		if ( $target && $target !== (int) $post_id ) {
			$published = 'publish' === get_post_status( $target );
			$noindex   = 'noindex' === Meta::post( $target, 'robots_index' );
			if ( ! $published || $noindex ) {
				return array(
					'type'       => 'canonical_bad_target',
					'severity'   => 'error',
					'message'    => sprintf( /* translators: %s URL */ __( 'Canonical points to a page that is not published or is noindex: %s', 'advercio-seo' ), $canonical ),
					'suggestion' => __( 'Point the canonical to an indexable page, or clear it. Otherwise neither page may be indexed.', 'advercio-seo' ),
				);
			}
		}
		return null;
	}
}
