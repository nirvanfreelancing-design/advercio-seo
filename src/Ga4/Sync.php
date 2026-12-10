<?php
/**
 * Scheduled GA4 sync of organic-search sessions into local tables.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Ga4;

use Advercio\SEO\Core\Cron;
use Advercio\SEO\Core\Installer;
use Advercio\SEO\Core\Logger;
use Advercio\SEO\Google\Grant;
use Advercio\SEO\Google\SyncBase;

defined( 'ABSPATH' ) || exit;

/**
 * One day = two runReport requests (site totals and landing pages), both limited to the
 * "Organic Search" channel. Scheduling, backoff and retention come from Google\SyncBase.
 */
class Sync extends SyncBase {

	const STATE        = 'advercio_seo_ga4_sync';
	const BACKOFF      = 'advercio_seo_ga4_backoff';
	const SERVICE      = 'ga4';
	const PAGE_LIMIT   = 10000;
	const RECENT_DAYS  = 3;     // GA4 finalises data within about 48 hours.
	const RECENT_EVERY = 21600;
	const RETENTION    = 490;

	/**
	 * Module id.
	 *
	 * @return string
	 */
	public function id() {
		return 'ga4';
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( Cron::GA4, array( $this, 'scheduled' ) );
	}

	/**
	 * Cron entry point.
	 *
	 * @return void
	 */
	public function scheduled() {
		Cron::with_lock(
			'ga4',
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
		return array( 'ga4_totals', 'ga4_pages' );
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	protected static function label() {
		return 'GA4';
	}

	/**
	 * Fetch and store one day.
	 *
	 * @param string $property Property.
	 * @param string $day      Y-m-d.
	 * @return int|\WP_Error Rows stored.
	 */
	public static function sync_day( $property, $day ) {
		$totals = Api::run_report( $property, Report::body( $day ) );
		if ( is_wp_error( $totals ) ) {
			return $totals;
		}
		$pages = Api::run_report( $property, Report::body( $day, array( 'landingPage' ), self::PAGE_LIMIT ) );
		if ( is_wp_error( $pages ) ) {
			return $pages;
		}
		return self::store( Connection::property_hash(), $day, $totals, $pages );
	}

	/**
	 * Replace one day's rows. A day without organic sessions still gets a zero totals row,
	 * so coverage reflects the days that were checked.
	 *
	 * @param string                           $prop   Property hash.
	 * @param string                           $day    Day.
	 * @param array<int, array<string, mixed>> $totals Totals (0 or 1 row).
	 * @param array<int, array<string, mixed>> $pages  Landing-page rows.
	 * @return int Rows stored.
	 */
	public static function store( $prop, $day, array $totals, array $pages ) {
		global $wpdb;
		$t = Installer::tables();
		foreach ( array( 'ga4_totals', 'ga4_pages' ) as $key ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$t[ $key ]} WHERE property = %s AND date = %s", $prop, $day ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		$sum = Report::totals( array_slice( $totals, 0, 1 ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			$t['ga4_totals'],
			array(
				'property'           => $prop,
				'date'               => $day,
				'sessions'           => $sum['sessions'],
				'engaged_sessions'   => $sum['engaged_sessions'],
				'engagement_seconds' => $sum['engagement_seconds'],
				'key_events'         => $sum['key_events'],
			)
		);
		$dims = array();
		$rows = array();
		foreach ( $pages as $r ) {
			$path         = isset( $r['keys'][0] ) ? (string) $r['keys'][0] : '';
			$h            = md5( $path );
			$dims[ $h ]   = $path;
			$rows[ $h ]   = $wpdb->prepare( '(%s,%s,%s,%d,%d,%d,%d)', $prop, $day, $h, (int) $r['sessions'], (int) $r['engaged_sessions'], (int) $r['engagement_seconds'], (int) $r['key_events'] );
		}
		$stored = 1 + self::insert_rows( $t['ga4_pages'], '(property,date,url_hash,sessions,engaged_sessions,engagement_seconds,key_events)', array_values( $rows ) );
		self::store_dims( $dims );
		return $stored;
	}

	/**
	 * Delete all synced GA4 data.
	 *
	 * @return void
	 */
	public static function delete_data() {
		global $wpdb;
		foreach ( array( 'ga4_totals', 'ga4_pages' ) as $key ) {
			$wpdb->query( 'DELETE FROM ' . Installer::table( $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		}
		delete_option( self::STATE );
		Logger::log( 'audit', 'ga4', 'GA4 data deleted' );
	}
}
