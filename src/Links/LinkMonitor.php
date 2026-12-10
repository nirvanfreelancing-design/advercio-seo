<?php
/**
 * Outgoing link index and broken-link checker.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Links;

use Advercio\SEO\Core\AbstractModule;
use Advercio\SEO\Core\Cron;
use Advercio\SEO\Core\Installer;
use Advercio\SEO\Meta\Meta;

defined( 'ABSPATH' ) || exit;

/**
 * Indexing (local, no HTTP) runs on save and in hourly batches. HTTP checking is opt-in
 * (setting link_check_enabled), batched, rate-limited per host, uses wp_safe_remote_*
 * (which refuses private/internal addresses) and backs off from hosts that throttle.
 * Content is never modified.
 */
class LinkMonitor extends AbstractModule {

	const HOOK        = Cron::LINKS;
	const STATE       = 'advercio_seo_links_state';
	const RECHECK_AGE = 7; // Days before a checked URL is checked again.

	/**
	 * Module id.
	 *
	 * @return string
	 */
	public function id() {
		return 'links';
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'save_post', array( $this, 'on_save' ), 20, 2 );
		add_action( 'deleted_post', array( __CLASS__, 'forget_post' ) );
		add_action( self::HOOK, array( $this, 'run' ) );
	}

	/**
	 * Table.
	 *
	 * @return string
	 */
	private static function table() {
		return Installer::table( 'links' );
	}

	/**
	 * Re-index a post when saved.
	 *
	 * @param int      $post_id Post id.
	 * @param \WP_Post $post    Post.
	 * @return void
	 */
	public function on_save( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		self::index_post( $post );
		delete_transient( \Advercio\SEO\Intelligence\Clusters::CACHE );
	}

	/**
	 * Hourly job: continue the full index, then check a batch if enabled.
	 *
	 * @return void
	 */
	public function run() {
		Cron::with_lock(
			'links',
			function () {
				// Up to 1,000 posts or 20 seconds per hourly run (about 5 ms per post).
				$deadline = microtime( true ) + 20;
				for ( $i = 0; $i < 10; $i++ ) {
					if ( self::index_batch( 100 ) < 100 || microtime( true ) >= $deadline ) {
						break;
					}
					if ( function_exists( 'wp_cache_flush_runtime' ) ) {
						wp_cache_flush_runtime(); // Keep memory flat on large sites.
					}
				}
				if ( $this->settings->get( 'link_check_enabled' ) ) {
					self::check_batch( 25, 3 );
				}
			},
			600
		);
	}

	/**
	 * Index (or un-index) one post's links.
	 *
	 * @param \WP_Post|int $post Post.
	 * @return int Number of links stored for the post.
	 */
	public static function index_post( $post ) {
		global $wpdb;
		$post = get_post( $post );
		if ( ! $post ) {
			return 0;
		}
		if ( 'publish' !== $post->post_status || ! in_array( $post->post_type, Meta::post_types(), true ) ) {
			self::forget_post( $post->ID );
			return 0;
		}
		$home  = home_url();
		$parts = wp_parse_url( $home );
		$base  = ( isset( $parts['scheme'] ) ? $parts['scheme'] : 'https' ) . '://' . ( isset( $parts['host'] ) ? $parts['host'] : '' ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
		$own   = isset( $parts['host'] ) ? strtolower( $parts['host'] ) : '';
		$urls  = Extractor::links( (string) $post->post_content, $base );
		$table = self::table();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$existing = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT url_hash, target_id FROM {$table} WHERE post_id = %d", $post->ID ), ARRAY_A ) as $row ) {
			$existing[ $row['url_hash'] ] = (int) $row['target_id'];
		}
		$wanted = array();
		foreach ( $urls as $url ) {
			$wanted[ md5( $url ) ] = $url;
		}
		foreach ( array_diff( array_keys( $existing ), array_keys( $wanted ) ) as $hash ) {
			$wpdb->delete(
				$table,
				array(
					'post_id'  => $post->ID,
					'url_hash' => $hash,
				)
			);
		}
		foreach ( $wanted as $hash => $url ) {
			$host   = Extractor::host( $url );
			$target = $host === $own ? self::resolve_target( $url ) : 0;
			if ( isset( $existing[ $hash ] ) ) {
				if ( $existing[ $hash ] !== $target ) {
					$wpdb->update(
						$table,
						array( 'target_id' => $target ),
						array(
							'post_id'  => $post->ID,
							'url_hash' => $hash,
						)
					);
				}
				continue;
			}
			$known = $wpdb->get_row( $wpdb->prepare( "SELECT status_code, error, checked_at FROM {$table} WHERE url_hash = %s AND checked_at IS NOT NULL LIMIT 1", $hash ), ARRAY_A );
			$wpdb->insert(
				$table,
				array(
					'post_id'     => $post->ID,
					'url_hash'    => $hash,
					'url'         => $url,
					'host'        => substr( $host, 0, 191 ),
					'is_internal' => $host === $own ? 1 : 0,
					'target_id'   => $target,
					'status_code' => $known ? (int) $known['status_code'] : 0,
					'error'       => $known ? (string) $known['error'] : '',
					'checked_at'  => $known ? $known['checked_at'] : null,
				)
			);
		}
		// phpcs:enable
		return count( $wanted );
	}

	/**
	 * Post id an internal URL points to (0 = not a post, or not published content we track).
	 *
	 * @param string $url Absolute URL on this site.
	 * @return int
	 */
	public static function resolve_target( $url ) {
		if ( untrailingslashit( current( explode( '?', $url ) ) ) === untrailingslashit( home_url() ) && 'page' === get_option( 'show_on_front' ) ) {
			$id = (int) get_option( 'page_on_front' );
		} else {
			$id = (int) url_to_postid( $url );
		}
		if ( $id ) {
			$post = get_post( $id );
			if ( ! $post || ! in_array( $post->post_type, Meta::post_types(), true ) ) {
				$id = 0;
			}
		}
		return $id;
	}

	/**
	 * Remove a post's links.
	 *
	 * @param int $post_id Post id.
	 * @return void
	 */
	public static function forget_post( $post_id ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'post_id' => (int) $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Index state.
	 *
	 * @return array{cursor:int, complete:bool, last_full:int}
	 */
	public static function state() {
		$state = get_option( self::STATE );
		$state = is_array( $state ) ? $state : array();
		return array(
			'cursor'    => isset( $state['cursor'] ) ? (int) $state['cursor'] : 0,
			'complete'  => ! empty( $state['complete'] ),
			'last_full' => isset( $state['last_full'] ) ? (int) $state['last_full'] : 0,
		);
	}

	/**
	 * Start a fresh full re-index (runs in the hourly batches).
	 *
	 * @return void
	 */
	public static function reset_index() {
		$state             = self::state();
		$state['cursor']   = 0;
		$state['complete'] = false;
		update_option( self::STATE, $state, false );
	}

	/**
	 * Index the next batch of published posts until the whole site is indexed once.
	 *
	 * @param int $limit Posts per batch.
	 * @return int Posts processed.
	 */
	public static function index_batch( $limit = 100 ) {
		global $wpdb;
		$state = self::state();
		if ( $state['complete'] ) {
			return 0;
		}
		$types = Meta::post_types();
		if ( ! $types ) {
			return 0;
		}
		$place = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($place) AND ID > %d ORDER BY ID ASC LIMIT %d", array_merge( $types, array( $state['cursor'], (int) $limit ) ) ) );
		foreach ( array_map( 'intval', (array) $ids ) as $id ) {
			self::index_post( $id );
			$state['cursor'] = $id;
		}
		if ( count( (array) $ids ) < $limit ) {
			$state['complete']  = true;
			$state['cursor']    = 0;
			$state['last_full'] = time();
		}
		update_option( self::STATE, $state, false );
		return count( (array) $ids );
	}

	/**
	 * Check a batch of due URLs.
	 *
	 * @param int $limit    Max URLs per run.
	 * @param int $per_host Max URLs per host per run.
	 * @return int URLs checked.
	 */
	public static function check_batch( $limit = 25, $per_host = 3 ) {
		global $wpdb;
		$table  = self::table();
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - self::RECHECK_AGE * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$due     = $wpdb->get_results( $wpdb->prepare( "SELECT url_hash, MIN(url) AS url, MIN(host) AS host FROM {$table} WHERE checked_at IS NULL OR checked_at < %s GROUP BY url_hash ORDER BY MIN(id) ASC LIMIT %d", $cutoff, $limit * 8 ), ARRAY_A );
		$per     = array();
		$checked = 0;
		foreach ( (array) $due as $row ) {
			if ( $checked >= $limit ) {
				break;
			}
			$host = (string) $row['host'];
			if ( get_transient( 'advercio_seo_link_backoff_' . md5( $host ) ) ) {
				continue;
			}
			$per[ $host ] = isset( $per[ $host ] ) ? $per[ $host ] + 1 : 1;
			if ( $per[ $host ] > $per_host ) {
				continue;
			}
			$result = self::request( (string) $row['url'] );
			if ( in_array( $result['code'], array( 429, 503 ), true ) ) {
				set_transient( 'advercio_seo_link_backoff_' . md5( $host ), 1, HOUR_IN_SECONDS );
			}
			self::store_result( (string) $row['url_hash'], $result['code'], $result['error'] );
			++$checked;
		}
		return $checked;
	}

	/**
	 * Store a check result for every post linking to the URL.
	 *
	 * @param string $hash  URL hash.
	 * @param int    $code  Status (0 = error).
	 * @param string $error Error text.
	 * @return void
	 */
	public static function store_result( $hash, $code, $error ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update(
			self::table(),
			array(
				'status_code' => (int) $code,
				'error'       => substr( (string) $error, 0, 255 ),
				'checked_at'  => current_time( 'mysql', true ),
			),
			array( 'url_hash' => (string) $hash )
		);
	}

	/**
	 * Request a URL: HEAD first, GET (1 KB) when HEAD is not supported.
	 *
	 * @param string $url URL.
	 * @return array{code:int, error:string}
	 */
	public static function request( $url ) {
		$args = array(
			'timeout'     => 8,
			'redirection' => 5,
			'user-agent'  => 'Mozilla/5.0 (compatible; AdvercioSEO-LinkCheck/' . ADVERCIO_SEO_VERSION . ')',
		);
		$res  = wp_safe_remote_head( $url, $args );
		$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		if ( is_wp_error( $res ) || in_array( $code, array( 403, 405, 501 ), true ) ) {
			$res  = wp_safe_remote_get( $url, array_merge( $args, array( 'limit_response_size' => 1024 ) ) );
			$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		}
		return array(
			'code'  => $code,
			'error' => is_wp_error( $res ) ? $res->get_error_message() : '',
		);
	}

	/**
	 * Mark a URL for re-checking.
	 *
	 * @param string $hash URL hash.
	 * @return void
	 */
	public static function recheck( $hash ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update( self::table(), array( 'checked_at' => null ), array( 'url_hash' => (string) $hash ) );
	}

	/**
	 * Counts.
	 *
	 * @return array{links:int, urls:int, checked:int, broken:int}
	 */
	public static function counts() {
		global $wpdb;
		$table = self::table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out = array(
			'links'   => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ),
			'urls'    => (int) $wpdb->get_var( "SELECT COUNT(DISTINCT url_hash) FROM {$table}" ),
			'checked' => (int) $wpdb->get_var( "SELECT COUNT(DISTINCT url_hash) FROM {$table} WHERE checked_at IS NOT NULL" ),
			'broken'  => (int) $wpdb->get_var( "SELECT COUNT(DISTINCT url_hash) FROM {$table} WHERE checked_at IS NOT NULL AND ( status_code = 0 OR status_code >= 400 )" ),
		);
		// phpcs:enable
		return $out;
	}

	/**
	 * Broken URLs with the posts that contain them.
	 *
	 * @param int $page     Page.
	 * @param int $per_page Per page.
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	public static function broken( $page = 1, $per_page = 30 ) {
		global $wpdb;
		$table = self::table();
		$where = 'checked_at IS NOT NULL AND ( status_code = 0 OR status_code >= 400 )';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT url_hash) FROM {$table} WHERE {$where}" );
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT url_hash, MIN(url) AS url, MAX(status_code) AS status_code, MAX(error) AS error, MAX(checked_at) AS checked_at, MAX(is_internal) AS is_internal FROM {$table} WHERE {$where} GROUP BY url_hash ORDER BY MAX(checked_at) DESC LIMIT %d OFFSET %d", $per_page, ( max( 1, $page ) - 1 ) * $per_page ), ARRAY_A );
		foreach ( $rows as &$row ) {
			$row['posts'] = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$table} WHERE url_hash = %s LIMIT 20", $row['url_hash'] ) ) );
		}
		unset( $row );
		// phpcs:enable
		return array(
			'items' => $rows,
			'total' => $total,
		);
	}
}
