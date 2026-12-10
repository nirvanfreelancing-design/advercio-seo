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
 * Issues are de-duplicated by hash(type, object_type, object_id), or hash(type, url) for
 * issues about a URL (object_type 'url'). Every status change is recorded in issue_events.
 */
class Issues {

	const SEVERITIES = array( 'critical', 'error', 'warning', 'notice' );
	const EVENTS     = array( 'opened', 'reopened', 'resolved', 'ignored' );

	/**
	 * Hash identifying an issue.
	 *
	 * @param string $type        Issue type.
	 * @param string $object_type Object type.
	 * @param int    $object_id   Object id.
	 * @param string $url         URL (keys issues whose object_type is 'url').
	 * @return string
	 */
	public static function hash( $type, $object_type = 'site', $object_id = 0, $url = '' ) {
		return 'url' === $object_type ? md5( $type . '|url|' . $url ) : md5( $type . '|' . $object_type . '|' . (int) $object_id );
	}

	/**
	 * Upsert an issue observed in the current run.
	 *
	 * @param array{type:string,severity:string,object_type?:string,object_id?:int,url?:string,message:string,suggestion?:string,source?:string} $issue Issue.
	 * @return void
	 */
	public static function report( array $issue ) {
		global $wpdb;
		$table = Installer::table( 'issues' );
		$otype = isset( $issue['object_type'] ) ? $issue['object_type'] : 'site';
		$oid   = isset( $issue['object_id'] ) ? (int) $issue['object_id'] : 0;
		$url   = isset( $issue['url'] ) ? (string) $issue['url'] : '';
		$hash  = self::hash( $issue['type'], $otype, $oid, $url );
		$now   = current_time( 'mysql', true );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$before = $wpdb->get_row( $wpdb->prepare( "SELECT id, status FROM {$table} WHERE issue_hash = %s", $hash ), ARRAY_A );
		// Ignored issues stay ignored; resolved issues re-open when observed again.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (issue_hash, issue_type, severity, object_type, object_id, url, message, suggestion, source, status, detected_at, last_checked) VALUES (%s,%s,%s,%s,%d,%s,%s,%s,%s,'open',%s,%s) ON DUPLICATE KEY UPDATE severity = VALUES(severity), url = VALUES(url), message = VALUES(message), suggestion = VALUES(suggestion), last_checked = VALUES(last_checked), status = IF(status = 'ignored', 'ignored', 'open'), resolved_at = IF(status = 'ignored', resolved_at, NULL)",
				$hash,
				$issue['type'],
				in_array( $issue['severity'], self::SEVERITIES, true ) ? $issue['severity'] : 'warning',
				$otype,
				$oid,
				$url,
				$issue['message'],
				isset( $issue['suggestion'] ) ? $issue['suggestion'] : '',
				isset( $issue['source'] ) ? $issue['source'] : 'rule',
				$now,
				$now
			)
		);
		if ( ! $before ) {
			$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE issue_hash = %s", $hash ) );
			self::event( $id, 'opened', 0 );
		} elseif ( 'resolved' === $before['status'] ) {
			self::event( (int) $before['id'], 'reopened', 0 );
		}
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
		$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE status = 'open' AND last_checked < %s AND issue_type IN ($place)", array_merge( array( $since ), $types ) ) ) );
		return self::resolve_ids( $ids );
	}

	/**
	 * Resolve open URL issues of the given types for one URL (it was checked and they were not seen).
	 *
	 * @param string[] $types Issue types.
	 * @param string   $url   URL.
	 * @return int Rows resolved.
	 */
	public static function resolve_url( array $types, $url ) {
		global $wpdb;
		if ( ! $types ) {
			return 0;
		}
		$hashes = array();
		foreach ( $types as $type ) {
			$hashes[] = self::hash( $type, 'url', 0, $url );
		}
		$table = Installer::table( 'issues' );
		$place = implode( ',', array_fill( 0, count( $hashes ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
		$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE status = 'open' AND issue_hash IN ($place)", $hashes ) ) );
		return self::resolve_ids( $ids );
	}

	/**
	 * Open URL issues of the given types.
	 *
	 * @param string[] $types Issue types.
	 * @return array<int, array{id:string,url:string}>
	 */
	public static function open_url_issues( array $types ) {
		global $wpdb;
		if ( ! $types ) {
			return array();
		}
		$table = Installer::table( 'issues' );
		$place = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, url FROM {$table} WHERE status = 'open' AND object_type = 'url' AND issue_type IN ($place)", $types ), ARRAY_A );
	}

	/**
	 * Mark issues resolved (system action) and record the event.
	 *
	 * @param int[] $ids Issue ids.
	 * @return int Rows resolved.
	 */
	public static function resolve_ids( array $ids ) {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( ! $ids ) {
			return 0;
		}
		$table = Installer::table( 'issues' );
		$list  = implode( ',', $ids );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $list is integers only.
		$done = (int) $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = 'resolved', resolved_at = %s WHERE status = 'open' AND id IN ($list)", current_time( 'mysql', true ) ) );
		foreach ( $ids as $id ) {
			self::event( $id, 'resolved', 0 );
		}
		return $done;
	}

	/**
	 * Record a lifecycle event.
	 *
	 * @param int    $issue_id Issue id.
	 * @param string $event    opened|reopened|resolved|ignored.
	 * @param int    $user_id  User who acted (0 = automatic).
	 * @return void
	 */
	public static function event( $issue_id, $event, $user_id ) {
		global $wpdb;
		if ( ! $issue_id || ! in_array( $event, self::EVENTS, true ) ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			Installer::table( 'issue_events' ),
			array(
				'issue_id'   => (int) $issue_id,
				'event'      => $event,
				'user_id'    => (int) $user_id,
				'created_at' => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%d', '%s' )
		);
	}

	/**
	 * Event history for several issues, oldest first.
	 *
	 * @param int[] $ids Issue ids.
	 * @return array<int, array<int, array{event:string,user_id:int,created_at:string}>>
	 */
	public static function history( array $ids ) {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		$out = array();
		if ( ! $ids ) {
			return $out;
		}
		$table = Installer::table( 'issue_events' );
		$list  = implode( ',', $ids );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $list is integers only.
		foreach ( (array) $wpdb->get_results( "SELECT issue_id, event, user_id, created_at FROM {$table} WHERE issue_id IN ($list) ORDER BY id ASC", ARRAY_A ) as $row ) {
			$out[ (int) $row['issue_id'] ][] = array(
				'event'      => (string) $row['event'],
				'user_id'    => (int) $row['user_id'],
				'created_at' => (string) $row['created_at'],
			);
		}
		return $out;
	}

	/**
	 * Remove events older than $days for issues that are no longer open.
	 *
	 * @param int $days Retention.
	 * @return void
	 */
	public static function prune_history( $days ) {
		global $wpdb;
		$events = Installer::table( 'issue_events' );
		$issues = Installer::table( 'issues' );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - max( 1, (int) $days ) * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$events} WHERE created_at < %s AND issue_id NOT IN (SELECT id FROM {$issues} WHERE status = 'open')", $cutoff ) );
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
		$table = Installer::table( 'issues' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$current = $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$table} WHERE id = %d", (int) $id ) );
		if ( null === $current || $current === $status ) {
			return;
		}
		$map = array(
			'open'     => 'reopened',
			'resolved' => 'resolved',
			'ignored'  => 'ignored',
		);
		self::event( (int) $id, $map[ $status ], get_current_user_id() );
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
