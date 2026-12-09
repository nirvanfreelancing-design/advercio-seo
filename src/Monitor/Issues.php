<?php
/**
 * Technical issue store with lifecycle (open → resolved / ignored).
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Monitor;

use Advercio\SEO\Core\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * Issues are de-duplicated by hash(type, object_type, object_id).
 */
class Issues {

	const SEVERITIES = array( 'critical', 'error', 'warning', 'notice' );

	/**
	 * Upsert an issue observed in the current audit run.
	 *
	 * @param array{type:string,severity:string,object_type?:string,object_id?:int,url?:string,message:string,suggestion?:string,source?:string} $issue Issue.
	 * @return void
	 */
	public static function report( array $issue ) {
		global $wpdb;
		$table = Installer::table( 'issues' );
		$otype = isset( $issue['object_type'] ) ? $issue['object_type'] : 'site';
		$oid   = isset( $issue['object_id'] ) ? (int) $issue['object_id'] : 0;
		$hash  = md5( $issue['type'] . '|' . $otype . '|' . $oid );
		$now   = current_time( 'mysql', true );
		// Ignored issues stay ignored; resolved issues re-open when observed again.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (issue_hash, issue_type, severity, object_type, object_id, url, message, suggestion, source, status, detected_at, last_checked) VALUES (%s,%s,%s,%s,%d,%s,%s,%s,%s,'open',%s,%s) ON DUPLICATE KEY UPDATE severity = VALUES(severity), url = VALUES(url), message = VALUES(message), suggestion = VALUES(suggestion), last_checked = VALUES(last_checked), status = IF(status = 'ignored', 'ignored', 'open'), resolved_at = IF(status = 'ignored', resolved_at, NULL)",
				$hash,
				$issue['type'],
				in_array( $issue['severity'], self::SEVERITIES, true ) ? $issue['severity'] : 'warning',
				$otype,
				$oid,
				isset( $issue['url'] ) ? $issue['url'] : '',
				$issue['message'],
				isset( $issue['suggestion'] ) ? $issue['suggestion'] : '',
				isset( $issue['source'] ) ? $issue['source'] : 'rule',
				$now,
				$now
			)
		);
		// phpcs:enable
	}

	/**
	 * Resolve open issues of the given types that were not observed since $since.
	 *
	 * @param string[] $types Issue types checked in this run.
	 * @param string   $since Run start (GMT mysql).
	 * @return int Rows resolved.
	 */
	public static function resolve_stale( array $types, $since ) {
		global $wpdb;
		if ( ! $types ) {
			return 0;
		}
		$table = Installer::table( 'issues' );
		$place = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
		return (int) $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = 'resolved', resolved_at = %s WHERE status = 'open' AND last_checked < %s AND issue_type IN ($place)", array_merge( array( current_time( 'mysql', true ), $since ), $types ) ) );
	}

	/**
	 * Query issues.
	 *
	 * @param array{status?:string,severity?:string,per_page?:int,page?:int} $args Args.
	 * @return array{items:array<int,array<string,mixed>>,total:int}
	 */
	public static function query( array $args = array() ) {
		global $wpdb;
		$table    = Installer::table( 'issues' );
		$per_page = isset( $args['per_page'] ) ? max( 1, (int) $args['per_page'] ) : 50;
		$page     = isset( $args['page'] ) ? max( 1, (int) $args['page'] ) : 1;
		$where    = $wpdb->prepare( 'status = %s', isset( $args['status'] ) ? sanitize_key( $args['status'] ) : 'open' );
		if ( ! empty( $args['severity'] ) && in_array( $args['severity'], self::SEVERITIES, true ) ) {
			$where .= $wpdb->prepare( ' AND severity = %s', $args['severity'] );
		}
		$order = "FIELD(severity,'critical','error','warning','notice'), detected_at DESC";
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$where}" );
		$items = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} ORDER BY {$order} LIMIT %d OFFSET %d", $per_page, ( $page - 1 ) * $per_page ), ARRAY_A );
		// phpcs:enable
		return array(
			'items' => $items,
			'total' => $total,
		);
	}

	/**
	 * Counts by severity for open issues.
	 *
	 * @return array<string, int>
	 */
	public static function counts() {
		global $wpdb;
		$table = Installer::table( 'issues' );
		$out   = array_fill_keys( self::SEVERITIES, 0 );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( (array) $wpdb->get_results( "SELECT severity, COUNT(*) AS n FROM {$table} WHERE status = 'open' GROUP BY severity", ARRAY_A ) as $row ) {
			$out[ $row['severity'] ] = (int) $row['n'];
		}
		return $out;
	}

	/**
	 * Set status.
	 *
	 * @param int    $id     Id.
	 * @param string $status open|resolved|ignored.
	 * @return void
	 */
	public static function set_status( $id, $status ) {
		global $wpdb;
		if ( ! in_array( $status, array( 'open', 'resolved', 'ignored' ), true ) ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update(
			Installer::table( 'issues' ),
			array(
				'status'      => $status,
				'resolved_at' => 'open' === $status ? null : current_time( 'mysql', true ),
			),
			array( 'id' => (int) $id )
		);
	}
}
