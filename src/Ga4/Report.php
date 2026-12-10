<?php
/**
 * Pure helpers for GA4 Data API and Admin API payloads. No WordPress dependency.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Ga4;

/**
 * Builds runReport bodies limited to the "Organic Search" default channel group, parses
 * responses and aggregates rows. Engagement rate = engaged sessions ÷ sessions; average
 * engagement time = user engagement duration ÷ sessions (seconds).
 */
class Report {

	const CHANNEL = 'Organic Search';
	const METRICS = array( 'sessions', 'engagedSessions', 'userEngagementDuration', 'keyEvents' );

	/**
	 * Request body (runReport) for one day.
	 *
	 * @param string   $day        Y-m-d.
	 * @param string[] $dimensions Dimension names (empty = one totals row).
	 * @param int      $limit      Row limit.
	 * @return array<string, mixed>
	 */
	public static function body( $day, array $dimensions = array(), $limit = 10000 ) {
		$body = array(
			'dateRanges'      => array(
				array(
					'startDate' => $day,
					'endDate'   => $day,
				),
			),
			'metrics'         => array_map(
				static function ( $m ) {
					return array( 'name' => $m );
				},
				self::METRICS
			),
			'dimensionFilter' => array(
				'filter' => array(
					'fieldName'    => 'sessionDefaultChannelGroup',
					'stringFilter' => array(
						'matchType' => 'EXACT',
						'value'     => self::CHANNEL,
					),
				),
			),
			'limit'           => (int) $limit,
		);
		if ( $dimensions ) {
			$body['dimensions'] = array_map(
				static function ( $d ) {
					return array( 'name' => $d );
				},
				$dimensions
			);
			$body['orderBys']   = array(
				array(
					'metric' => array( 'metricName' => 'sessions' ),
					'desc'   => true,
				),
			);
		}
		return $body;
	}

	/**
	 * Parse a runReport response (metric order = METRICS).
	 *
	 * @param mixed $data Decoded JSON.
	 * @return array<int, array{keys:string[], sessions:int, engaged_sessions:int, engagement_seconds:int, key_events:int}>
	 */
	public static function rows( $data ) {
		$out = array();
		if ( ! is_array( $data ) || empty( $data['rows'] ) || ! is_array( $data['rows'] ) ) {
			return $out;
		}
		foreach ( $data['rows'] as $row ) {
			$keys = array();
			foreach ( isset( $row['dimensionValues'] ) ? (array) $row['dimensionValues'] : array() as $d ) {
				$keys[] = isset( $d['value'] ) ? (string) $d['value'] : '';
			}
			$m     = isset( $row['metricValues'] ) ? array_values( (array) $row['metricValues'] ) : array();
			$val   = static function ( $i ) use ( $m ) {
				return isset( $m[ $i ]['value'] ) ? max( 0, (int) round( (float) $m[ $i ]['value'] ) ) : 0;
			};
			$out[] = array(
				'keys'               => $keys,
				'sessions'           => $val( 0 ),
				'engaged_sessions'   => $val( 1 ),
				'engagement_seconds' => $val( 2 ),
				'key_events'         => $val( 3 ),
			);
		}
		return $out;
	}

	/**
	 * Aggregate rows.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows.
	 * @return array{sessions:int, engaged_sessions:int, engagement_seconds:int, key_events:int, engagement_rate:float, avg_engagement:float}
	 */
	public static function totals( array $rows ) {
		$t = array(
			'sessions'           => 0,
			'engaged_sessions'   => 0,
			'engagement_seconds' => 0,
			'key_events'         => 0,
		);
		foreach ( $rows as $r ) {
			foreach ( $t as $k => $v ) {
				$t[ $k ] = $v + (int) $r[ $k ];
			}
		}
		$t['engagement_rate'] = $t['sessions'] > 0 ? $t['engaged_sessions'] / $t['sessions'] : 0.0;
		$t['avg_engagement']  = $t['sessions'] > 0 ? $t['engagement_seconds'] / $t['sessions'] : 0.0;
		return $t;
	}

	/**
	 * Properties from an accountSummaries response.
	 *
	 * @param mixed $data Decoded JSON.
	 * @return array<int, array{id:string, name:string, account:string}>
	 */
	public static function properties( $data ) {
		$out = array();
		foreach ( is_array( $data ) && isset( $data['accountSummaries'] ) ? (array) $data['accountSummaries'] : array() as $acc ) {
			foreach ( isset( $acc['propertySummaries'] ) ? (array) $acc['propertySummaries'] : array() as $p ) {
				if ( empty( $p['property'] ) || ! preg_match( '#^properties/\d+$#', (string) $p['property'] ) ) {
					continue;
				}
				$out[] = array(
					'id'      => (string) $p['property'],
					'name'    => isset( $p['displayName'] ) ? (string) $p['displayName'] : (string) $p['property'],
					'account' => isset( $acc['displayName'] ) ? (string) $acc['displayName'] : '',
				);
			}
		}
		return $out;
	}

	/**
	 * Format seconds as m:ss.
	 *
	 * @param float $seconds Seconds.
	 * @return string
	 */
	public static function duration( $seconds ) {
		$s = (int) round( $seconds );
		return sprintf( '%d:%02d', intdiv( $s, 60 ), $s % 60 );
	}
}
