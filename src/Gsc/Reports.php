<?php
/**
 * Read-side queries over synced Search Console data.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Gsc;

use Advercio\SEO\Core\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * All figures come from the local copy of Search Console data for the selected property.
 * Site totals use the date-only report (includes anonymised queries), so they can be
 * higher than the sum of the page or query rows, exactly as in Search Console.
 */
class Reports {

	/**
	 * Property hash.
	 *
	 * @return string
	 */
	private static function prop() {
		return Connection::property_hash();
	}

	/**
	 * Latest and earliest dates with data.
	 *
	 * @return array{first:string, latest:string, days:int}
	 */
	public static function coverage() {
		global $wpdb;
		$t   = Installer::table( 'gsc_totals' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT MIN(date) AS first, MAX(date) AS latest, COUNT(*) AS days FROM {$t} WHERE property = %s", self::prop() ), ARRAY_A );
		return array(
			'first'  => $row && $row['first'] ? (string) $row['first'] : '',
			'latest' => $row && $row['latest'] ? (string) $row['latest'] : '',
			'days'   => $row ? (int) $row['days'] : 0,
		);
	}

	/**
	 * Site totals for a range.
	 *
	 * @param string $start Start.
	 * @param string $end   End.
	 * @return array{clicks:int, impressions:int, ctr:float, position:float}
	 */
	public static function totals( $start, $end ) {
		return Metrics::totals( self::daily( $start, $end ) );
	}

	/**
	 * Daily site rows.
	 *
	 * @param string $start Start.
	 * @param string $end   End.
	 * @return array<int, array{date:string, clicks:int, impressions:int, position:float}>
	 */
	public static function daily( $start, $end ) {
		global $wpdb;
		$t = Installer::table( 'gsc_totals' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT date, clicks, impressions, position FROM {$t} WHERE property = %s AND date BETWEEN %s AND %s ORDER BY date ASC", self::prop(), $start, $end ), ARRAY_A );
		return array_map(
			static function ( $r ) {
				return array(
					'date'        => (string) $r['date'],
					'clicks'      => (int) $r['clicks'],
					'impressions' => (int) $r['impressions'],
					'position'    => (float) $r['position'],
				);
			},
			(array) $rows
		);
	}

	/**
	 * Grouped rows (pages or queries) for a range.
	 *
	 * @param string $kind  page|query.
	 * @param string $start Start.
	 * @param string $end   End.
	 * @param int    $limit Limit (0 = all).
	 * @param string $order clicks|impressions.
	 * @param string $url   Optional page URL filter (queries only).
	 * @return array<int, array{key:string, label:string, clicks:int, impressions:int, ctr:float, position:float}>
	 */
	public static function grouped( $kind, $start, $end, $limit = 50, $order = 'clicks', $url = '' ) {
		global $wpdb;
		$table = Installer::table( 'page' === $kind ? 'gsc_pages' : 'gsc_queries' );
		$col   = 'page' === $kind ? 'url_hash' : 'query_hash';
		$dims  = Installer::table( 'gsc_dims' );
		$order = 'impressions' === $order ? 'impressions' : 'clicks';
		$where = $wpdb->prepare( 'property = %s AND date BETWEEN %s AND %s', self::prop(), $start, $end );
		if ( '' !== $url && 'query' === $kind ) {
			$where .= $wpdb->prepare( ' AND url_hash = %s', md5( $url ) );
		}
		$sql = "SELECT g.{$col} AS k, SUM(g.clicks) AS clicks, SUM(g.impressions) AS impressions, SUM(g.position * g.impressions) AS pos_sum FROM {$table} g WHERE {$where} GROUP BY g.{$col} ORDER BY {$order} DESC" . ( $limit > 0 ? $wpdb->prepare( ' LIMIT %d', $limit ) : '' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- parts prepared above; identifiers are fixed.
		$rows = (array) $wpdb->get_results( $sql, ARRAY_A );
		if ( ! $rows ) {
			return array();
		}
		$hashes = array_map(
			static function ( $r ) {
				return (string) $r['k'];
			},
			$rows
		);
		$labels = array();
		foreach ( array_chunk( $hashes, 500 ) as $chunk ) {
			$place = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT hash, value FROM {$dims} WHERE hash IN ($place)", $chunk ), ARRAY_A ) as $d ) {
				$labels[ $d['hash'] ] = (string) $d['value'];
			}
		}
		$out = array();
		foreach ( $rows as $r ) {
			$impr  = (int) $r['impressions'];
			$out[] = array(
				'key'         => (string) $r['k'],
				'label'       => isset( $labels[ $r['k'] ] ) ? $labels[ $r['k'] ] : '',
				'clicks'      => (int) $r['clicks'],
				'impressions' => $impr,
				'ctr'         => $impr > 0 ? (int) $r['clicks'] / $impr : 0.0,
				'position'    => $impr > 0 ? (float) $r['pos_sum'] / $impr : 0.0,
			);
		}
		return $out;
	}

	/**
	 * Map of key => clicks, for comparisons.
	 *
	 * @param string $kind  page|query.
	 * @param string $start Start.
	 * @param string $end   End.
	 * @return array<string, int>
	 */
	public static function clicks_map( $kind, $start, $end ) {
		$out = array();
		foreach ( self::grouped( $kind, $start, $end, 0 ) as $r ) {
			$out[ $r['key'] ] = $r['clicks'];
		}
		return $out;
	}

	/**
	 * Dimension label by hash.
	 *
	 * @param string[] $hashes Hashes.
	 * @return array<string, string>
	 */
	public static function labels( array $hashes ) {
		global $wpdb;
		$out = array();
		if ( ! $hashes ) {
			return $out;
		}
		$dims  = Installer::table( 'gsc_dims' );
		$place = implode( ',', array_fill( 0, count( $hashes ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT hash, value FROM {$dims} WHERE hash IN ($place)", array_values( $hashes ) ), ARRAY_A ) as $d ) {
			$out[ $d['hash'] ] = (string) $d['value'];
		}
		return $out;
	}

	/**
	 * Page totals for one URL, trying common variants (trailing slash, http/https).
	 *
	 * @param string $url   URL.
	 * @param string $start Start.
	 * @param string $end   End.
	 * @return array{url:string, totals:array<string, mixed>, queries:array<int, array<string, mixed>>}|null
	 */
	public static function for_url( $url, $start, $end ) {
		global $wpdb;
		$table    = Installer::table( 'gsc_pages' );
		$variants = array_unique(
			array(
				$url,
				untrailingslashit( $url ),
				trailingslashit( $url ),
				set_url_scheme( $url, 'https' ),
				set_url_scheme( $url, 'http' ),
			)
		);
		foreach ( $variants as $v ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT clicks, impressions, position FROM {$table} WHERE property = %s AND url_hash = %s AND date BETWEEN %s AND %s", self::prop(), md5( $v ), $start, $end ), ARRAY_A );
			if ( $rows ) {
				return array(
					'url'     => $v,
					'totals'  => Metrics::totals( (array) $rows ),
					'queries' => self::grouped( 'query', $start, $end, 10, 'clicks', $v ),
				);
			}
		}
		return null;
	}
}
