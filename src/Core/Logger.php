<?php
/**
 * Database logger with secret redaction.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Writes audit/operational log rows. Never logs credentials.
 */
class Logger {

	const SENSITIVE_KEYS = array( 'token', 'access_token', 'refresh_token', 'secret', 'client_secret', 'password', 'api_key', 'apikey', 'authorization', 'key' );

	/**
	 * Write a log row.
	 *
	 * @param string               $level   info|warning|error|audit.
	 * @param string               $channel Channel.
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context (redacted).
	 * @return void
	 */
	public static function log( $level, $channel, $message, array $context = array() ) {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			Installer::table( 'log' ),
			array(
				'level'      => substr( sanitize_key( $level ), 0, 10 ),
				'channel'    => substr( sanitize_key( $channel ), 0, 40 ),
				'message'    => wp_strip_all_tags( (string) $message ),
				'context'    => $context ? wp_json_encode( self::redact( $context ) ) : null,
				'user_id'    => get_current_user_id(),
				'created_at' => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%s', '%s', '%d', '%s' )
		);
	}

	/**
	 * Recursively redact sensitive values.
	 *
	 * @param array<mixed> $data Data.
	 * @return array<mixed>
	 */
	public static function redact( array $data ) {
		foreach ( $data as $k => $v ) {
			if ( is_string( $k ) && in_array( strtolower( $k ), self::SENSITIVE_KEYS, true ) ) {
				$data[ $k ] = '[redacted]';
			} elseif ( is_array( $v ) ) {
				$data[ $k ] = self::redact( $v );
			}
		}
		return $data;
	}

	/**
	 * Recent rows.
	 *
	 * @param int    $limit   Limit.
	 * @param string $channel Optional channel.
	 * @return array<int, object>
	 */
	public static function recent( $limit = 50, $channel = '' ) {
		global $wpdb;
		$table = Installer::table( 'log' );
		if ( $channel ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE channel = %s ORDER BY id DESC LIMIT %d", $channel, $limit ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", $limit ) );
	}

	/**
	 * Prune rows older than N days.
	 *
	 * @param int $days Days.
	 * @return void
	 */
	public static function prune( $days = 90 ) {
		global $wpdb;
		$table = Installer::table( 'log' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS * (int) $days ) ) );
	}
}
