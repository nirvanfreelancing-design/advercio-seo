<?php
/**
 * Scheduled, quota-aware Search Console sync into local tables.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Gsc;

use Advercio\SEO\Core\Cron;
use Advercio\SEO\Core\Installer;
use Advercio\SEO\Core\Logger;
use Advercio\SEO\Google\Grant;
use Advercio\SEO\Google\SyncBase;

defined( 'ABSPATH' ) || exit;

/**
 * Search Console sync (scheduling in Google\SyncBase). One day = totals by date, rows by
 * page and page+query rows (paged, capped by advercio_seo_gsc_max_query_rows).
 */
class Sync extends SyncBase {

	const STATE        = 'advercio_seo_gsc_sync';
	const BACKOFF      = 'advercio_seo_gsc_backoff';
	const SERVICE      = 'gsc';
	const ROW_LIMIT    = 25000;
	const RECENT_DAYS  = 4;
	const RECENT_EVERY = 21600; // 6 hours.
	const RETENTION    = 490;   // Search Console keeps ~16 months.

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
	 * Grant.
	 *
	 * @return Grant
	 */
	protected static function service_grant() {
		return Connection::grant();
	}

	/**
	 * Property.
	 *
	 * @return string
	 */
	protected static function current_property() {
		return Connection::property();
	}

	/**
	 * Property hash.
	 *
	 * @return string
	 */
	protected static function current_hash() {
		return Connection::property_hash();
	}

	/**
	 * Dated tables.
	 *
	 * @return string[]
	 */
	protected static function dated_tables() {
		return array( 'gsc_totals', 'gsc_pages', 'gsc_queries' );
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	protected static function label() {
		return 'Search Console';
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
		self::store_dims( $dims );
		// phpcs:enable
		return $stored;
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
