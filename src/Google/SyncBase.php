<?php
/**
 * Quota-aware day-by-day sync shared by Search Console and GA4.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Google;

use Advercio\SEO\Core\AbstractModule;
use Advercio\SEO\Core\Installer;
use Advercio\SEO\Core\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Each run re-fetches the most recent days (Google revises them) at most every
 * RECENT_EVERY seconds, then backfills older days until the chosen history is complete.
 * Rate-limit and server errors pause syncing for an hour. Each day's rows are replaced
 * on re-fetch, so a run can be repeated safely.
 *
 * Subclasses define the constants STATE, BACKOFF, RECENT_DAYS, RECENT_EVERY, RETENTION
 * and SERVICE, and the methods below.
 */
abstract class SyncBase extends AbstractModule {

	const STATE        = '';
	const BACKOFF      = '';
	const SERVICE      = '';
	const RECENT_DAYS  = 4;
	const RECENT_EVERY = 21600;
	const RETENTION    = 490;

	/**
	 * The service's grant.
	 *
	 * @return Grant
	 */
	abstract protected static function service_grant();

	/**
	 * Selected property ('' when none).
	 *
	 * @return string
	 */
	abstract protected static function current_property();

	/**
	 * Hash of the selected property.
	 *
	 * @return string
	 */
	abstract protected static function current_hash();

	/**
	 * Fetch and store one day.
	 *
	 * @param string $property Property.
	 * @param string $day      Y-m-d.
	 * @return int|\WP_Error Rows stored.
	 */
	abstract public static function sync_day( $property, $day );

	/**
	 * Table keys holding dated rows (pruned after RETENTION days).
	 *
	 * @return string[]
	 */
	abstract protected static function dated_tables();

	/**
	 * Human label.
	 *
	 * @return string
	 */
	abstract protected static function label();

	/**
	 * Sync state for the current property.
	 *
	 * @return array{property:string, cursor:string, recent_at:int, last_run:int, last_success:int, days:int, complete:bool}
	 */
	public static function state() {
		$fresh = array(
			'property'     => static::current_hash(),
			'cursor'       => '',
			'recent_at'    => 0,
			'last_run'     => 0,
			'last_success' => 0,
			'days'         => 0,
			'complete'     => false,
		);
		$s = get_option( static::STATE );
		$s = is_array( $s ) ? array_merge( $fresh, $s ) : $fresh;
		return static::current_hash() === $s['property'] ? $s : $fresh;
	}

	/**
	 * Run a sync pass.
	 *
	 * @param int      $budget        Max days fetched in this pass (recent + backfill).
	 * @param int      $backfill_days How far back to fetch (28–480).
	 * @param int|null $now           Timestamp (tests).
	 * @return array{days:int, error:string}
	 */
	public static function run( $budget = 7, $backfill_days = 90, $now = null ) {
		$now      = null === $now ? time() : (int) $now;
		$property = static::current_property();
		if ( ! Client::is_enabled() || ! static::service_grant()->is_connected() || '' === $property ) {
			return array(
				'days'  => 0,
				'error' => '',
			);
		}
		if ( get_transient( static::BACKOFF ) ) {
			return array(
				'days'  => 0,
				'error' => __( 'Paused after a rate-limit or server error; retrying later.', 'advercio-seo' ),
			);
		}
		$state             = static::state();
		$state['last_run'] = $now;
		$latest            = gmdate( 'Y-m-d', $now - DAY_IN_SECONDS );
		$floor             = gmdate( 'Y-m-d', (int) strtotime( $latest . ' -' . ( max( 28, min( 480, (int) $backfill_days ) ) - 1 ) . ' days' ) );
		if ( '' === $state['cursor'] ) {
			$state['cursor'] = gmdate( 'Y-m-d', (int) strtotime( $latest . ' -' . static::RECENT_DAYS . ' days' ) );
		}

		$recent = array();
		if ( $state['recent_at'] < $now - static::RECENT_EVERY ) {
			for ( $i = static::RECENT_DAYS - 1; $i >= 0; $i-- ) {
				$recent[] = gmdate( 'Y-m-d', (int) strtotime( $latest . ' -' . $i . ' days' ) );
			}
		}

		$done  = 0;
		$error = static::fetch_days( $property, $recent, $done );
		if ( '' === $error && $recent ) {
			$state['recent_at'] = $now;
		}
		while ( '' === $error && $done < $budget && $state['cursor'] >= $floor ) {
			$error = static::fetch_days( $property, array( $state['cursor'] ), $done );
			if ( '' === $error ) {
				$state['cursor'] = gmdate( 'Y-m-d', (int) strtotime( $state['cursor'] . ' -1 day' ) );
			}
		}
		$state['complete'] = $state['cursor'] < $floor;
		$state['days']    += $done;
		if ( '' === $error ) {
			$state['last_success'] = $now;
			static::service_grant()->set_error( '' );
		}
		update_option( static::STATE, $state, false );
		if ( $done ) {
			static::prune( $now );
		}
		return array(
			'days'  => $done,
			'error' => $error,
		);
	}

	/**
	 * Fetch days in order, stopping at the first error.
	 *
	 * @param string   $property Property.
	 * @param string[] $days     Days.
	 * @param int      $done     Counter (by reference).
	 * @return string Error message, empty on success.
	 */
	protected static function fetch_days( $property, array $days, &$done ) {
		foreach ( $days as $day ) {
			$result = static::sync_day( $property, $day );
			if ( is_wp_error( $result ) ) {
				$data   = $result->get_error_data();
				$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
				if ( 429 === $status || $status >= 500 || 'advercio_seo_' . static::SERVICE . '_http' === $result->get_error_code() ) {
					set_transient( static::BACKOFF, 1, HOUR_IN_SECONDS );
				}
				static::service_grant()->set_error( $result->get_error_message() );
				Logger::log(
					'error',
					static::SERVICE,
					static::label() . ' sync failed',
					array(
						'day'   => $day,
						'error' => $result->get_error_message(),
					)
				);
				return $result->get_error_message();
			}
			++$done;
		}
		return '';
	}

	/**
	 * Delete rows older than the retention window.
	 *
	 * @param int $now Timestamp.
	 * @return void
	 */
	public static function prune( $now ) {
		global $wpdb;
		$cut = gmdate( 'Y-m-d', (int) $now - static::RETENTION * DAY_IN_SECONDS );
		foreach ( static::dated_tables() as $key ) {
			$table = Installer::table( $key );
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE date < %s", $cut ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
	}

	/**
	 * Multi-row insert in chunks of 500.
	 *
	 * @param string   $table   Table.
	 * @param string   $columns Column list.
	 * @param string[] $rows    Prepared value tuples.
	 * @return int
	 */
	protected static function insert_rows( $table, $columns, array $rows ) {
		global $wpdb;
		foreach ( array_chunk( $rows, 500 ) as $chunk ) {
			$wpdb->query( "INSERT INTO {$table} {$columns} VALUES " . implode( ',', $chunk ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- tuples prepared by the caller.
		}
		return count( $rows );
	}

	/**
	 * Store hash → text pairs in the shared lookup table.
	 *
	 * @param array<string, string> $dims Hash => value.
	 * @return void
	 */
	protected static function store_dims( array $dims ) {
		global $wpdb;
		$table = Installer::table( 'gsc_dims' );
		$rows  = array();
		foreach ( $dims as $h => $value ) {
			$rows[] = $wpdb->prepare( '(%s,%s)', $h, $value );
		}
		foreach ( array_chunk( $rows, 500 ) as $chunk ) {
			$wpdb->query( "INSERT IGNORE INTO {$table} (hash,value) VALUES " . implode( ',', $chunk ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- tuples prepared above.
		}
	}
}
