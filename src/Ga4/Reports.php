<?php
/**
 * Read-side queries over synced GA4 organic-search data.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Ga4;

use Advercio\SEO\Core\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * Figures cover sessions in GA4's "Organic Search" channel only (all search engines, not
 * just Google), for the selected property. They are kept apart from Search Console data.
 */
class Reports {

	/**
	 * Latest and earliest dates with data.
	 *
	 * @return array{first:string, latest:string, days:int}
	 */
	public static function coverage() {
		global $wpdb;
		$t   = Installer::table( 'ga4_totals' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT MIN(date) AS first, MAX(date) AS latest, COUNT(*) AS days FROM {$t} WHERE property = %s", Connection::property_hash() ), ARRAY_A );
		return array(
			'first'  => $row && $row['first'] ? (string) $row['first'] : '',
			'latest' => $row && $row['latest'] ? (string) $row['latest'] : '',
			'days'   => $row ? (int) $row['days'] : 0,
		);
	}

	/**
	 * Daily site rows.
	 *
	 * @param string $start Start.
	 * @param string $end   End.
	 * @return array<int, array{date:string, sessions:int, engaged_sessions:int, engagement_seconds:int, key_events:int}>
	 */
	public static function daily( $start, $end ) {
		global $wpdb;
		$t    = Installer::table( 'ga4_totals' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT date, sessions, engaged_sessions, engagement_seconds, key_events FROM {$t} WHERE property = %s AND date BETWEEN %s AND %s ORDER BY date ASC", Connection::property_hash(), $start, $end ), ARRAY_A );
		return array_map(
			static function ( $r ) {
				return array(
					'date'               => (string) $r['date'],
					'sessions'           => (int) $r['sessions'],
					'engaged_sessions'   => (int) $r['engaged_sessions'],
					'engagement_seconds' => (int) $r['engagement_seconds'],
					'key_events'         => (int) $r['key_events'],
				);
			},
			(array) $rows
		);
	}

	/**
	 * Totals for a range.
	 *
	 * @param string $start Start.
	 * @param string $end   End.
	 * @return array{sessions:int, engaged_sessions:int, engagement_seconds:int, key_events:int, engagement_rate:float, avg_engagement:float}
	 */
	public static function totals( $start, $end ) {
		return Report::totals( self::daily( $start, $end ) );
	}

	/**
	 * Landing pages for a range, by sessions.
	 *
	 * @param string $start Start.
	 * @param string $end   End.
	 * @param int    $limit Limit (0 = all).
	 * @param string $path  Only this landing page ('' = all).
	 * @return array<int, array{key:string, label:string, sessions:int, engaged_sessions:int, engagement_seconds:int, key_events:int, engagement_rate:float, avg_engagement:float}>
	 */
	public static function pages( $start, $end, $limit = 25, $path = '' ) {
		global $wpdb;
		$t     = Installer::tables();
		$where = '' !== $path ? $wpdb->prepare( ' AND p.url_hash = %s', md5( $path ) ) : '';
		$lim   = $limit > 0 ? ' LIMIT ' . (int) $limit : '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT p.url_hash AS k, d.value AS label, SUM(p.sessions) AS sessions, SUM(p.engaged_sessions) AS engaged_sessions, SUM(p.engagement_seconds) AS engagement_seconds, SUM(p.key_events) AS key_events FROM {$t['ga4_pages']} p LEFT JOIN {$t['gsc_dims']} d ON d.hash = p.url_hash WHERE p.property = %s AND p.date BETWEEN %s AND %s{$where} GROUP BY p.url_hash, d.value ORDER BY sessions DESC{$lim}", Connection::property_hash(), $start, $end ), ARRAY_A );
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$sum   = Report::totals( array( $r ) );
			$out[] = array_merge(
				array(
					'key'   => (string) $r['k'],
					'label' => null === $r['label'] ? '' : (string) $r['label'],
				),
				$sum
			);
		}
		return $out;
	}

	/**
	 * Sessions per landing page (hash => sessions) for comparisons.
	 *
	 * @param string $start Start.
	 * @param string $end   End.
	 * @return array<string, int>
	 */
	public static function sessions_map( $start, $end ) {
		$map = array();
		foreach ( self::pages( $start, $end, 0 ) as $p ) {
			$map[ $p['key'] ] = $p['sessions'];
		}
		return $map;
	}
}
