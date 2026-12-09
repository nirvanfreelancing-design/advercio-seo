<?php
/**
 * 404 monitoring with aggregation and rate limiting.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Monitor;

use Advercio\SEO\Core\AbstractModule;
use Advercio\SEO\Core\Installer;
use Advercio\SEO\Redirects\RedirectHandler;

defined( 'ABSPATH' ) || exit;

/**
 * Logs 404 URLs (one row per URL, hit counter). Single indexed upsert per 404 request.
 */
class NotFoundMonitor extends AbstractModule {

	const MAX_WRITES_PER_MINUTE = 120;

	/**
	 * Module id.
	 *
	 * @return string
	 */
	public function id() {
		return '404';
	}

	/**
	 * Active when logging enabled.
	 *
	 * @return bool
	 */
	public function is_active() {
		return ! is_admin() && (bool) $this->settings->get( 'log_404' );
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'template_redirect', array( $this, 'maybe_log' ), 99 );
	}

	/**
	 * Log current 404.
	 *
	 * @return void
	 */
	public function maybe_log() {
		if ( ! is_404() ) {
			return;
		}
		$uri = RedirectHandler::request_uri();
		if ( strlen( $uri ) > 2000 ) {
			return;
		}
		// Global write budget protects the database from 404 floods.
		$bucket = 'advercio_seo_404_rate_' . gmdate( 'YmdHi' );
		$count  = (int) wp_cache_get( $bucket, 'advercio_seo' );
		if ( ! $count ) {
			$count = (int) get_transient( $bucket );
		}
		if ( $count >= self::MAX_WRITES_PER_MINUTE ) {
			return;
		}
		wp_cache_set( $bucket, $count + 1, 'advercio_seo', 120 );
		set_transient( $bucket, $count + 1, 120 );

		$referrer = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$agent    = isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 255 ) : '';
		self::record( $uri, $referrer, $agent );
	}

	/**
	 * Upsert a 404 row.
	 *
	 * @param string $uri      URI.
	 * @param string $referrer Referrer.
	 * @param string $agent    User agent.
	 * @return void
	 */
	public static function record( $uri, $referrer = '', $agent = '' ) {
		global $wpdb;
		$table = Installer::table( 'not_found' );
		$now   = current_time( 'mysql', true );
		$uri   = sanitize_text_field( $uri );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$table} (url_hash, url, referrer, user_agent, hits, status, first_seen, last_seen) VALUES (%s, %s, %s, %s, 1, 'open', %s, %s) ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = VALUES(last_seen), referrer = IF(VALUES(referrer) <> '', VALUES(referrer), referrer), user_agent = VALUES(user_agent)", md5( $uri ), $uri, $referrer, $agent, $now, $now ) );
	}

	/**
	 * List.
	 *
	 * @param array{status?:string,per_page?:int,page?:int,search?:string} $args Args.
	 * @return array{items:array<int,array<string,mixed>>,total:int}
	 */
	public static function query( array $args = array() ) {
		global $wpdb;
		$table    = Installer::table( 'not_found' );
		$per_page = isset( $args['per_page'] ) ? max( 1, (int) $args['per_page'] ) : 50;
		$page     = isset( $args['page'] ) ? max( 1, (int) $args['page'] ) : 1;
		$status   = isset( $args['status'] ) ? sanitize_key( $args['status'] ) : 'open';
		$where    = $wpdb->prepare( 'status = %s', $status );
		if ( ! empty( $args['search'] ) ) {
			$where .= $wpdb->prepare( ' AND url LIKE %s', '%' . $wpdb->esc_like( (string) $args['search'] ) . '%' );
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$where}" );
		$items = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} ORDER BY hits DESC, last_seen DESC LIMIT %d OFFSET %d", $per_page, ( $page - 1 ) * $per_page ), ARRAY_A );
		// phpcs:enable
		return array(
			'items' => $items,
			'total' => $total,
		);
	}

	/**
	 * Set status.
	 *
	 * @param int    $id     Id.
	 * @param string $status open|ignored|redirected.
	 * @return void
	 */
	public static function set_status( $id, $status ) {
		global $wpdb;
		if ( ! in_array( $status, array( 'open', 'ignored', 'redirected' ), true ) ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update( Installer::table( 'not_found' ), array( 'status' => $status ), array( 'id' => (int) $id ) );
	}

	/**
	 * Get row.
	 *
	 * @param int $id Id.
	 * @return array<string, mixed>|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$table = Installer::table( 'not_found' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
		return $row ? $row : null;
	}

	/**
	 * Delete everything.
	 *
	 * @return void
	 */
	public static function clear() {
		global $wpdb;
		$table = Installer::table( 'not_found' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "TRUNCATE TABLE {$table}" );
	}

	/**
	 * Prune old rows.
	 *
	 * @param int $days Days.
	 * @return void
	 */
	public static function prune( $days ) {
		global $wpdb;
		$table = Installer::table( 'not_found' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE last_seen < %s AND status <> 'redirected'", gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS * max( 1, (int) $days ) ) ) );
	}

	/**
	 * Count open.
	 *
	 * @return int
	 */
	public static function count_open() {
		global $wpdb;
		$table = Installer::table( 'not_found' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status = 'open'" );
	}
}
