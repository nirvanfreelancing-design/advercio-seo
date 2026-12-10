<?php
/**
 * Editorial tasks for the Content Growth Planner.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Planner;

use Advercio\SEO\Core\Capabilities;
use Advercio\SEO\Core\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * Tasks are plans, not changes: creating, assigning or completing one never edits content.
 * Assignment follows WordPress permissions: a task about a post can only be assigned to a
 * user who may edit that post.
 */
class Tasks {

	const STATUSES = array( 'open', 'in_progress', 'done' );

	/**
	 * Task types: key => label.
	 *
	 * @return array<string, string>
	 */
	public static function types() {
		return array(
			'custom'      => __( 'Task', 'advercio-seo' ),
			'refresh'     => __( 'Refresh content', 'advercio-seo' ),
			'metadata'    => __( 'Fix metadata', 'advercio-seo' ),
			'links'       => __( 'Add internal links', 'advercio-seo' ),
			'consolidate' => __( 'Consolidate overlapping articles', 'advercio-seo' ),
			'new'         => __( 'New article', 'advercio-seo' ),
		);
	}

	/**
	 * Table.
	 *
	 * @return string
	 */
	private static function table() {
		return Installer::table( 'tasks' );
	}

	/**
	 * Can a user be assigned a task (about a post)?
	 *
	 * @param int $user_id User id (0 = unassigned, always allowed).
	 * @param int $post_id Post id (0 = not about a post).
	 * @return bool
	 */
	public static function can_assign( $user_id, $post_id ) {
		$user_id = (int) $user_id;
		if ( 0 === $user_id ) {
			return true;
		}
		if ( ! get_userdata( $user_id ) ) {
			return false;
		}
		return $post_id ? user_can( $user_id, 'edit_post', (int) $post_id ) : user_can( $user_id, 'edit_posts' );
	}

	/**
	 * Users who may be assigned tasks (can edit posts), for the assignee picker.
	 *
	 * @return array<int, string> id => display name
	 */
	public static function assignable_users() {
		$out = array();
		foreach ( get_users(
			array(
				'capability' => 'edit_posts',
				'fields'     => array( 'ID', 'display_name' ),
				'number'     => 200,
				'orderby'    => 'display_name',
			)
		) as $user ) {
			$out[ (int) $user->ID ] = (string) $user->display_name;
		}
		return $out;
	}

	/**
	 * Create a task.
	 *
	 * @param array<string, mixed> $data title, type, post_id, assignee, due_date, note.
	 * @return int|\WP_Error Task id.
	 */
	public static function create( array $data ) {
		global $wpdb;
		$clean = self::clean( $data );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		$now                 = current_time( 'mysql', true );
		$clean['status']     = 'open';
		$clean['created_by'] = get_current_user_id();
		$clean['created_at'] = $now;
		$clean['updated_at'] = $now;
		$wpdb->insert( self::table(), $clean ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (int) $wpdb->insert_id;
	}

	/**
	 * Validate and sanitise task fields.
	 *
	 * @param array<string, mixed> $data Raw data.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function clean( array $data ) {
		$post_id = isset( $data['post_id'] ) ? absint( $data['post_id'] ) : 0;
		if ( $post_id && ! get_post( $post_id ) ) {
			return new \WP_Error( 'advercio_task_post', __( 'That post does not exist.', 'advercio-seo' ) );
		}
		$type  = isset( $data['type'] ) ? sanitize_key( (string) $data['type'] ) : 'custom';
		$type  = array_key_exists( $type, self::types() ) ? $type : 'custom';
		$title = isset( $data['title'] ) ? sanitize_text_field( (string) $data['title'] ) : '';
		if ( '' === $title && $post_id ) {
			$types = self::types();
			$title = $types[ $type ] . ': ' . wp_strip_all_tags( get_the_title( $post_id ) );
		}
		if ( '' === $title ) {
			return new \WP_Error( 'advercio_task_title', __( 'Give the task a title.', 'advercio-seo' ) );
		}
		$assignee = isset( $data['assignee'] ) ? absint( $data['assignee'] ) : 0;
		if ( ! self::can_assign( $assignee, $post_id ) ) {
			return new \WP_Error( 'advercio_task_assignee', __( 'That person cannot edit this content, so the task cannot be assigned to them.', 'advercio-seo' ) );
		}
		$due = isset( $data['due_date'] ) ? (string) $data['due_date'] : '';
		if ( '' !== $due && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $due ) ) {
			return new \WP_Error( 'advercio_task_due', __( 'Use a valid due date.', 'advercio-seo' ) );
		}
		if ( '' !== $due ) {
			list( $y, $m, $d ) = array_map( 'intval', explode( '-', $due ) );
			if ( ! checkdate( $m, $d, $y ) ) {
				return new \WP_Error( 'advercio_task_due', __( 'Use a valid due date.', 'advercio-seo' ) );
			}
		}
		return array(
			'post_id'  => $post_id,
			'type'     => $type,
			'title'    => mb_substr( $title, 0, 255, 'UTF-8' ),
			'note'     => isset( $data['note'] ) ? sanitize_textarea_field( (string) $data['note'] ) : '',
			'assignee' => $assignee,
			'due_date' => '' !== $due ? $due : null,
		);
	}

	/**
	 * One task.
	 *
	 * @param int $id Task id.
	 * @return array<string, mixed>|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$t = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ), ARRAY_A );
		return $row ? $row : null;
	}

	/**
	 * May the current user change a task's status? Planners (edit SEO meta) and the assignee may.
	 *
	 * @param array<string, mixed> $task Task.
	 * @return bool
	 */
	public static function can_update( array $task ) {
		return current_user_can( Capabilities::EDIT_META ) || ( (int) $task['assignee'] > 0 && (int) $task['assignee'] === get_current_user_id() );
	}

	/**
	 * Change status.
	 *
	 * @param int    $id     Task id.
	 * @param string $status New status.
	 * @return true|\WP_Error
	 */
	public static function set_status( $id, $status ) {
		global $wpdb;
		$task = self::get( $id );
		if ( ! $task ) {
			return new \WP_Error( 'advercio_task_missing', __( 'Task not found.', 'advercio-seo' ) );
		}
		if ( ! in_array( $status, self::STATUSES, true ) ) {
			return new \WP_Error( 'advercio_task_status', __( 'Unknown status.', 'advercio-seo' ) );
		}
		if ( ! self::can_update( $task ) ) {
			return new \WP_Error( 'advercio_task_forbidden', __( 'Only planners and the assignee can update this task.', 'advercio-seo' ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update(
			self::table(),
			array(
				'status'     => $status,
				'updated_at' => current_time( 'mysql', true ),
			),
			array( 'id' => (int) $id )
		);
		return true;
	}

	/**
	 * Delete a task (planners only).
	 *
	 * @param int $id Task id.
	 * @return true|\WP_Error
	 */
	public static function delete( $id ) {
		global $wpdb;
		if ( ! current_user_can( Capabilities::EDIT_META ) ) {
			return new \WP_Error( 'advercio_task_forbidden', __( 'Only planners can delete tasks.', 'advercio-seo' ) );
		}
		$wpdb->delete( self::table(), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return true;
	}

	/**
	 * Tasks for the planner list, ordered by due date (undated last).
	 *
	 * @param array{status?:string, assignee?:int} $filter Filters. status 'active' = open + in progress.
	 * @param int                                  $limit  Max rows.
	 * @return array<int, array<string, mixed>>
	 */
	public static function query( array $filter = array(), $limit = 200 ) {
		global $wpdb;
		$t      = self::table();
		$where  = array( '1=1' );
		$status = isset( $filter['status'] ) ? (string) $filter['status'] : 'active';
		if ( 'active' === $status ) {
			$where[] = "status IN ('open','in_progress')";
		} elseif ( in_array( $status, self::STATUSES, true ) ) {
			$where[] = $wpdb->prepare( 'status = %s', $status );
		}
		if ( ! empty( $filter['assignee'] ) ) {
			$where[] = $wpdb->prepare( 'assignee = %d', (int) $filter['assignee'] );
		}
		$sql = implode( ' AND ', $where );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE {$sql} ORDER BY due_date IS NULL, due_date ASC, id DESC LIMIT %d", $limit ), ARRAY_A );
	}

	/**
	 * Open tasks keyed by post id and type, to mark recommendations already planned.
	 *
	 * @return array<string, int> "type:post_id" => task id
	 */
	public static function planned_keys() {
		$out = array();
		foreach ( self::query( array( 'status' => 'active' ), 1000 ) as $task ) {
			if ( (int) $task['post_id'] > 0 ) {
				$out[ $task['type'] . ':' . $task['post_id'] ] = (int) $task['id'];
			}
		}
		return $out;
	}

	/**
	 * Group tasks by due week (calendar view): "overdue", ISO week start dates, and "unscheduled".
	 *
	 * @param array<int, array<string, mixed>> $tasks Tasks.
	 * @param string                           $today Today (Y-m-d).
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	public static function by_week( array $tasks, $today ) {
		$out = array();
		foreach ( $tasks as $task ) {
			$due = (string) $task['due_date'];
			if ( '' === $due ) {
				$key = 'unscheduled';
			} elseif ( $due < $today && 'done' !== $task['status'] ) {
				$key = 'overdue';
			} else {
				$ts  = strtotime( $due . ' 00:00:00 UTC' );
				$key = gmdate( 'Y-m-d', $ts - ( (int) gmdate( 'N', $ts ) - 1 ) * DAY_IN_SECONDS );
			}
			$out[ $key ][] = $task;
		}
		uksort(
			$out,
			static function ( $a, $b ) {
				$rank = static function ( $k ) {
					return 'overdue' === $k ? '0' : ( 'unscheduled' === $k ? '9' : '1' . $k );
				};
				return strcmp( $rank( $a ), $rank( $b ) );
			}
		);
		return $out;
	}
}
