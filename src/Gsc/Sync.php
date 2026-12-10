<?php
/**
 * Scheduled, quota-aware Search Console sync into local tables.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Gsc;

use Advercio\SEO\Core\AbstractModule;
use Advercio\SEO\Core\Cron;
use Advercio\SEO\Core\Installer;
use Advercio\SEO\Core\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Each hourly run re-fetches the most recent days (Search Console revises them) at most
 * every 6 hours, then backfills a few older days until the chosen history is complete.
 * One day = 3 kinds of request: totals, pages and page+query rows (paged, capped).
 * Rate-limit and server errors pause syncing for an hour. Data is stored per day and
 * replaced on re-fetch, so a run can be repeated safely.
 */
class Sync extends AbstractModule {

	const STATE         = 'advercio_seo_gsc_sync';
	const BACKOFF       = 'advercio_seo_gsc_backoff';
	const ROW_LIMIT     = 25000;
	const RECENT_DAYS   = 4;
	const RECENT_EVERY  = 21600; // 6 hours.
	const RETENTION     = 490;   // Search Console keeps ~16 months.

	/**
	 * Module id.
	 *
	 * @return string
	 */
	public function id() {
		return 'gsc';
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( Cron::GSC, array( $this, 'scheduled' ) );
	}

	/**
	 * Cron entry point.
	 *
	 * @return void
	 */
	public function scheduled() {
		Cron::with_lock(
			'gsc',
			function () {
				self::run( 7, (int) $this->settings->get( 'gsc_backfill_days', 90 ) );
			},
			1200
		);
	}

	/**
	 * Sync state for the current property.
	 *
	 * @return array{property:string, cursor:string, recent_at:int, last_run:int, last_success:int, days:int, complete:bool}
	 */
	public static function state() {
		$s = get_option( self::STATE );
		$s = is_array( $s ) ? $s : array();
		$s = array_merge(
			array(
				'property'     => '',
				'cursor'       => '',
				'recent_at'    => 0,
				'last_run'     => 0,
				'last_success' => 0,
				'days'         => 0,
				'complete'     => false,
			),
			$s
		);
		if ( Connection::property_hash() !== $s['property'] ) {
			$s = array(
				'property'     => Connection::property_hash(),
				'cursor'       => '',
				'recent_at'    => 0,
				'last_run'     => 0,
				'last_success' => 0,
				'days'         => 0,
				'complete'     => false,
			);
		}
		return $s;
	}

	/**
	 * Run a sync pass.
	 *
	 * @param int      $budget        Max days fetched in this pass (recent + backfill).
	 * @param int      $backfill_days How far back to fetch.
	 * @param int|null $now           Timestamp (tests).
	 * @return array{days:int, error:string}
	 */
	public static function run( $budget = 7, $backfill_days = 90, $now = null ) {
		$now      = null === $now ? time() : (int) $now;
		$property = Connection::property();
		if ( ! Connection::is_connected() || '' === $property ) {
			return array(
				'days'  => 0,
				'error' => '',
			);
		}
		if ( get_transient( self::BACKOFF ) ) {
			return array(
				'days'  => 0,
				'error' => __( 'Paused after a rate-limit or server error; retrying later.', 'advercio-seo' ),
			);
		}
		$state             = self::state();
		$state['last_run'] = $now;
		$latest            = gmdate( 'Y-m-d', $now - DAY_IN_SECONDS );
		$floor             = gmdate( 'Y-m-d', strtotime( $latest . ' -' . ( max( 28, min( 480, (int) $backfill_days ) ) - 1 ) . ' days' ) );
		if ( '' === $state['cursor'] ) {
			$state['cursor'] = gmdate( 'Y-m-d', strtotime( $latest . ' -' . self::RECENT_DAYS . ' days' ) );
		}

		$recent = array();
		if ( $state['recent_at'] < $now - self::RECENT_EVERY ) {
			for ( $i = self::RECENT_DAYS - 1; $i >= 0; $i-- ) {
				$recent[] = gmdate( 'Y-m-d', strtotime( $latest . ' -' . $i . ' days' ) );
			}
		}

		$done  = 0;
		$error = self::fetch_days( $property, $recent, $done );
		if ( '' === $error && $recent ) {
			$state['recent_at'] = $now;
		}
		while ( '' === $error && $done < $budget && $state['cursor'] >= $floor ) {
			$error = self::fetch_days( $property, array( $state['cursor'] ), $done );
			if ( '' === $error ) {
				$state['cursor'] = gmdate( 'Y-m-d', strtotime( $state['cursor'] . ' -1 day' ) );
			}
		}
		$state['complete'] = $state['cursor'] < $floor;
		$state['days']    += $done;
		if ( '' === $error ) {
			$state['last_success'] = $now;
			Connection::set_error( '' );
		}
		update_option( self::STATE, $state, false );
		if ( $done ) {
			self::prune( $now );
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
	private static function fetch_days( $property, array $days, &$done ) {
		foreach ( $days as $day ) {
			$result = self::sync_day( $property, $day );
			if ( is_wp_error( $result ) ) {
				$data   = $result->get_error_data();
				$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
				if ( 429 === $status || $status >= 500 || 'advercio_seo_gsc_http' === $result->get_error_code() ) {
					set_transient( self::BACKOFF, 1, HOUR_IN_SECONDS );
				}
				Connection::set_error( $result->get_error_message() );
				Logger::log(
					'error',
					'gsc',
					'Search Console sync failed',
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
	 * Fetch and store one day.
	 *
	 * @param string $property Property id.
	 * @param string $day      Y-m-d.
	 * @return int|\WP_Error Rows stored.
	 */
	public static function sync_day( $property, $day ) {
		$base = array(
			'startDate' => $day,
			'endDate'   => $day,
		);

		$totals = Api::search_analytics( $property, array_merge( $base, array( 'dimensions' => array( 'date' ) ) ) );
		if ( is_wp_error( $totals ) ) {
			return $totals;
		}
		$pages = Api::search_analytics(
			$property,
			array_merge(
				$base,
				array(
					'dimensions' => array( 'page' ),
					'rowLimit'   => self::ROW_LIMIT,
				)
			)
		);
		if ( is_wp_error( $pages ) ) {
			return $pages;
		}
		$queries = array();
		/**
		 * Maximum page+query rows stored per day (multiples of 25,000 = API requests).
		 *
		 * @param int $max Rows.
		 */
		$max = (int) apply_filters( 'advercio_seo_gsc_max_query_rows', 50000 );
		for ( $start = 0; $start < $max; $start += self::ROW_LIMIT ) {
			$batch = Api::search_analytics(
				$property,
				array_merge(
					$base,
					array(
						'dimensions' => array( 'page', 'query' ),
						'rowLimit'   => self::ROW_LIMIT,
						'startRow'   => $start,
					)
				)
			);
			if ( is_wp_error( $batch ) ) {
				return $batch;
			}
			$queries = array_merge( $queries, $batch );
			if ( count( $batch ) < self::ROW_LIMIT ) {
				break;
			}
		}
		return self::store( Connection::property_hash( $property ), $day, $totals, $pages, $queries );
	}

	/**
	 * Replace one day's rows.
	 *
	 * @param string                           $prop    Property hash.
	 * @param string                           $day     Day.
	 * @param array<int, array<string, mixed>> $totals  Totals rows (dimension date).
	 * @param array<int, array<string, mixed>> $pages   Page rows.
	 * @param array<int, array<string, mixed>> $queries Page+query rows.
	 * @return int Rows stored.
	 */
	public static function store( $prop, $day, array $totals, array $pages, array $queries ) {
		global $wpdb;
		$t = Installer::tables();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		foreach ( array( 'gsc_totals', 'gsc_pages', 'gsc_queries' ) as $key ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$t[ $key ]} WHERE property = %s AND date = %s", $prop, $day ) );
		}
		$stored = 0;
		foreach ( $totals as $r ) {
			$wpdb->insert(
				$t['gsc_totals'],
				array(
					'property'    => $prop,
					'date'        => $day,
					'clicks'      => (int) $r['clicks'],
					'impressions' => (int) $r['impressions'],
					'position'    => (float) $r['position'],
				)
			);
			++$stored;
			break; // One row per day.
		}
		$dims = array();
		$rows = array();
		foreach ( $pages as $r ) {
			$url          = isset( $r['keys'][0] ) ? (string) $r['keys'][0] : '';
			$h            = md5( $url );
			$dims[ $h ]   = $url;
			$rows[ $h ]   = $wpdb->prepare( '(%s,%s,%s,%d,%d,%f)', $prop, $day, $h, (int) $r['clicks'], (int) $r['impressions'], (float) $r['position'] );
		}
		$stored += self::insert_rows( $t['gsc_pages'], '(property,date,url_hash,clicks,impressions,position)', array_values( $rows ) );
		$rows = array();
		foreach ( $queries as $r ) {
			$url  = isset( $r['keys'][0] ) ? (string) $r['keys'][0] : '';
			$q    = isset( $r['keys'][1] ) ? (string) $r['keys'][1] : '';
			$uh   = md5( $url );
			$qh   = md5( 'q:' . $q );
			$dims[ $uh ] = $url;
			$dims[ $qh ] = $q;
			$rows[ $uh . $qh ] = $wpdb->prepare( '(%s,%s,%s,%s,%d,%d,%f)', $prop, $day, $uh, $qh, (int) $r['clicks'], (int) $r['impressions'], (float) $r['position'] );
		}
		$stored += self::insert_rows( $t['gsc_queries'], '(property,date,url_hash,query_hash,clicks,impressions,position)', array_values( $rows ) );
		$dim_rows = array();
		foreach ( $dims as $h => $value ) {
			$dim_rows[] = $wpdb->prepare( '(%s,%s)', $h, $value );
		}
		foreach ( array_chunk( $dim_rows, 500 ) as $chunk ) {
			$wpdb->query( "INSERT IGNORE INTO {$t['gsc_dims']} (hash,value) VALUES " . implode( ',', $chunk ) );
		}
		// phpcs:enable
		return $stored;
	}

	/**
	 * Multi-row insert in chunks.
	 *
	 * @param string   $table   Table.
	 * @param string   $columns Column list.
	 * @param string[] $rows    Prepared value tuples.
	 * @return int
	 */
	private static function insert_rows( $table, $columns, array $rows ) {
		global $wpdb;
		foreach ( array_chunk( $rows, 500 ) as $chunk ) {
			$wpdb->query( "INSERT INTO {$table} {$columns} VALUES " . implode( ',', $chunk ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- tuples prepared above.
		}
		return count( $rows );
	}

	/**
	 * Delete data older than the retention window.
	 *
	 * @param int $now Timestamp.
	 * @return void
	 */
	public static function prune( $now ) {
		global $wpdb;
		$cut = gmdate( 'Y-m-d', (int) $now - self::RETENTION * DAY_IN_SECONDS );
		foreach ( array( 'gsc_totals', 'gsc_pages', 'gsc_queries' ) as $key ) {
			$table = Installer::table( $key );
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE date < %s", $cut ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
	}

	/**
	 * Delete all synced data (all properties).
	 *
	 * @return void
	 */
	public static function delete_data() {
		global $wpdb;
		foreach ( array( 'gsc_totals', 'gsc_pages', 'gsc_queries', 'gsc_dims' ) as $key ) {
			$wpdb->query( 'DELETE FROM ' . Installer::table( $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		}
		delete_option( self::STATE );
		Logger::log( 'audit', 'gsc', 'Search Console data deleted' );
	}
}
