<?php
/**
 * Pure parsers for the JSON that Site Kit's REST routes return. No WordPress dependency.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\SiteKit;

/**
 * Search Console rows come from modules/search-console/data/searchanalytics (a list of
 * Search Analytics API rows). GA4 rows come from modules/analytics-4/data/report (a GA4
 * Data API runReport response). Metrics are read by name from metricHeaders, never by
 * position, and a metric Site Kit did not return stays null instead of becoming zero.
 */
class Parse {

	/**
	 * GA4 metrics requested through Site Kit. All of them are on Site Kit's allow-list for
	 * shared (view-only) dashboard requests.
	 */
	const GA4_METRICS = array( 'sessions', 'engagedSessions', 'engagementRate', 'keyEvents', 'averageSessionDuration' );

	/**
	 * Search Analytics rows.
	 *
	 * @param mixed $data Decoded JSON.
	 * @return array<int, array{keys:string[], clicks:int, impressions:int, ctr:float, position:float}>
	 */
	public static function gsc_rows( $data ) {
		$rows = array();
		if ( is_array( $data ) && isset( $data['rows'] ) && is_array( $data['rows'] ) ) {
			$data = $data['rows'];
		}
		if ( ! is_array( $data ) ) {
			return $rows;
		}
		foreach ( $data as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$clicks = isset( $r['clicks'] ) ? max( 0, (int) round( (float) $r['clicks'] ) ) : 0;
			$impr   = isset( $r['impressions'] ) ? max( 0, (int) round( (float) $r['impressions'] ) ) : 0;
			$rows[] = array(
				'keys'        => isset( $r['keys'] ) ? array_map( 'strval', (array) $r['keys'] ) : array(),
				'clicks'      => $clicks,
				'impressions' => $impr,
				'ctr'         => $impr > 0 ? $clicks / $impr : 0.0,
				'position'    => isset( $r['position'] ) ? (float) $r['position'] : 0.0,
			);
		}
		return $rows;
	}

	/**
	 * Totals over Search Analytics rows (CTR derived, position weighted by impressions).
	 *
	 * @param array<int, array<string, mixed>> $rows Rows from gsc_rows().
	 * @return array{clicks:int, impressions:int, ctr:float, position:float}
	 */
	public static function gsc_totals( array $rows ) {
		$clicks = 0;
		$impr   = 0;
		$pos    = 0.0;
		foreach ( $rows as $r ) {
			$clicks += (int) $r['clicks'];
			$impr   += (int) $r['impressions'];
			$pos    += (float) $r['position'] * (int) $r['impressions'];
		}
		return array(
			'clicks'      => $clicks,
			'impressions' => $impr,
			'ctr'         => $impr > 0 ? $clicks / $impr : 0.0,
			'position'    => $impr > 0 ? $pos / $impr : 0.0,
		);
	}

	/**
	 * GA4 runReport rows with metrics keyed by name.
	 *
	 * @param mixed $data Decoded JSON.
	 * @return array<int, array{keys:string[], metrics:array<string, float>}>
	 */
	public static function ga4_rows( $data ) {
		$out = array();
		if ( ! is_array( $data ) || empty( $data['rows'] ) || ! is_array( $data['rows'] ) ) {
			return $out;
		}
		$names = array();
		foreach ( isset( $data['metricHeaders'] ) ? (array) $data['metricHeaders'] : array() as $i => $h ) {
			if ( is_array( $h ) && isset( $h['name'] ) ) {
				$names[ $i ] = (string) $h['name'];
			}
		}
		foreach ( $data['rows'] as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$keys = array();
			foreach ( isset( $row['dimensionValues'] ) ? (array) $row['dimensionValues'] : array() as $d ) {
				$keys[] = is_array( $d ) && isset( $d['value'] ) ? (string) $d['value'] : '';
			}
			$metrics = array();
			foreach ( isset( $row['metricValues'] ) ? array_values( (array) $row['metricValues'] ) : array() as $i => $m ) {
				if ( isset( $names[ $i ] ) && is_array( $m ) && isset( $m['value'] ) && is_numeric( $m['value'] ) ) {
					$metrics[ $names[ $i ] ] = (float) $m['value'];
				}
			}
			$out[] = array(
				'keys'    => $keys,
				'metrics' => $metrics,
			);
		}
		return $out;
	}

	/**
	 * Normalise one GA4 row into Advercio's organic-search metric set (null = not returned).
	 *
	 * @param array{keys:string[], metrics:array<string, float>}|null $row Row or null (no data).
	 * @return array{sessions:int, engaged_sessions:int|null, engagement_rate:float|null, key_events:float|null, avg_session_duration:float|null}
	 */
	public static function ga4_metrics( $row ) {
		$m = is_array( $row ) && isset( $row['metrics'] ) ? $row['metrics'] : array();
		return array(
			'sessions'             => isset( $m['sessions'] ) ? (int) round( $m['sessions'] ) : 0,
			'engaged_sessions'     => isset( $m['engagedSessions'] ) ? (int) round( $m['engagedSessions'] ) : ( null === $row ? 0 : null ),
			'engagement_rate'      => isset( $m['engagementRate'] ) ? (float) $m['engagementRate'] : null,
			'key_events'           => isset( $m['keyEvents'] ) ? (float) $m['keyEvents'] : ( null === $row ? 0.0 : null ),
			'avg_session_duration' => isset( $m['averageSessionDuration'] ) ? (float) $m['averageSessionDuration'] : null,
		);
	}

	/**
	 * Request parameters for a GA4 Organic Search report through Site Kit.
	 *
	 * @param string   $start      Y-m-d.
	 * @param string   $end        Y-m-d.
	 * @param string[] $metrics    Metric names.
	 * @param string[] $dimensions Dimensions.
	 * @param int      $limit      Row limit (0 = default).
	 * @param string   $landing    Only sessions that started on this path ('' = all).
	 * @return array<string, mixed>
	 */
	public static function ga4_params( $start, $end, array $metrics, array $dimensions = array(), $limit = 0, $landing = '' ) {
		$filters = array( 'sessionDefaultChannelGroup' => 'Organic Search' );
		if ( '' !== (string) $landing ) {
			$filters['landingPage'] = (string) $landing;
		}
		$params = array(
			'startDate'        => (string) $start,
			'endDate'          => (string) $end,
			'metrics'          => implode( ',', $metrics ),
			'dimensionFilters' => $filters,
		);
		if ( $dimensions ) {
			$params['dimensions'] = implode( ',', $dimensions );
			$params['orderby']    = array(
				array(
					'metric' => array( 'metricName' => 'sessions' ),
					'desc'   => true,
				),
			);
		}
		if ( $limit > 0 ) {
			$params['limit'] = (int) $limit;
		}
		return $params;
	}

	/**
	 * Request parameters for Search Analytics through Site Kit.
	 *
	 * @param string   $start      Y-m-d.
	 * @param string   $end        Y-m-d.
	 * @param string[] $dimensions Dimensions (empty = one totals row).
	 * @param int      $limit      Row limit.
	 * @param string   $url        Only this page ('' = whole site).
	 * @return array<string, mixed>
	 */
	public static function gsc_params( $start, $end, array $dimensions = array(), $limit = 0, $url = '' ) {
		$params = array(
			'startDate' => (string) $start,
			'endDate'   => (string) $end,
		);
		if ( $dimensions ) {
			$params['dimensions'] = implode( ',', $dimensions );
		}
		if ( $limit > 0 ) {
			$params['limit'] = (int) $limit;
		}
		if ( '' !== (string) $url ) {
			$params['url'] = (string) $url;
		}
		return $params;
	}
}
