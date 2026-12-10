<?php
/**
 * Pure aggregation and rule helpers for Search Console data. No WordPress dependency.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Gsc;

/**
 * All inputs are measured Search Console rows: clicks, impressions and average position.
 * CTR is always derived as clicks / impressions, and average position is weighted by
 * impressions, the way Search Console reports it.
 */
class Metrics {

	/**
	 * Aggregate rows.
	 *
	 * @param array<int, array{clicks:int|string, impressions:int|string, position:float|string}> $rows Rows.
	 * @return array{clicks:int, impressions:int, ctr:float, position:float}
	 */
	public static function totals( array $rows ) {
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
	 * Relative change, or null when there is no previous value to compare with.
	 *
	 * @param float|int $current  Current.
	 * @param float|int $previous Previous.
	 * @return float|null
	 */
	public static function change( $current, $previous ) {
		if ( (float) $previous <= 0.0 ) {
			return null;
		}
		return ( (float) $current - (float) $previous ) / (float) $previous;
	}

	/**
	 * Position bucket.
	 *
	 * @param float $position Average position.
	 * @return string
	 */
	public static function bucket( $position ) {
		$position = (float) $position;
		if ( $position < 3.5 ) {
			return '1-3';
		}
		if ( $position < 10.5 ) {
			return '4-10';
		}
		return $position < 20.5 ? '11-20' : '21+';
	}

	/**
	 * The site's own CTR per position bucket (the baseline for opportunities).
	 *
	 * @param array<int, array<string, mixed>> $rows Rows.
	 * @return array<string, float>
	 */
	public static function baselines( array $rows ) {
		$sum = array();
		foreach ( $rows as $r ) {
			$b = self::bucket( (float) $r['position'] );
			if ( ! isset( $sum[ $b ] ) ) {
				$sum[ $b ] = array( 0, 0 );
			}
			$sum[ $b ][0] += (int) $r['clicks'];
			$sum[ $b ][1] += (int) $r['impressions'];
		}
		$out = array();
		foreach ( $sum as $b => $s ) {
			$out[ $b ] = $s[1] > 0 ? $s[0] / $s[1] : 0.0;
		}
		return $out;
	}

	/**
	 * Low-CTR opportunities: enough impressions, ranking on page 1–2, and CTR below half
	 * of the site's own CTR at a similar position. Rule-based on measured data.
	 *
	 * @param array<int, array<string, mixed>> $rows            Rows with key, clicks, impressions, position.
	 * @param array<string, float>             $baselines       From baselines().
	 * @param int                              $min_impressions Minimum impressions.
	 * @param int                              $limit           Max results.
	 * @return array<int, array<string, mixed>> Rows plus ctr, bucket, baseline; sorted by impressions.
	 */
	public static function opportunities( array $rows, array $baselines, $min_impressions = 100, $limit = 20 ) {
		$out = array();
		foreach ( $rows as $r ) {
			$impr = (int) $r['impressions'];
			if ( $impr < $min_impressions ) {
				continue;
			}
			$bucket = self::bucket( (float) $r['position'] );
			if ( '21+' === $bucket || empty( $baselines[ $bucket ] ) ) {
				continue;
			}
			$ctr = (int) $r['clicks'] / $impr;
			if ( $ctr >= $baselines[ $bucket ] * 0.5 ) {
				continue;
			}
			$out[] = array_merge(
				$r,
				array(
					'ctr'      => $ctr,
					'bucket'   => $bucket,
					'baseline' => $baselines[ $bucket ],
				)
			);
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return (int) $b['impressions'] - (int) $a['impressions'];
			}
		);
		return array_slice( $out, 0, $limit );
	}

	/**
	 * Pages or queries whose clicks fell by at least $drop compared with the previous period.
	 *
	 * @param array<string, int> $current    key => clicks this period.
	 * @param array<string, int> $previous   key => clicks previous period.
	 * @param int                $min_clicks Minimum clicks in the previous period.
	 * @param float              $drop       Minimum relative drop (0.3 = 30 %).
	 * @param int                $limit      Max results.
	 * @return array<int, array{key:string, current:int, previous:int, change:float}>
	 */
	public static function declines( array $current, array $previous, $min_clicks = 20, $drop = 0.3, $limit = 20 ) {
		$out = array();
		foreach ( $previous as $key => $prev ) {
			if ( (int) $prev < $min_clicks ) {
				continue;
			}
			$cur    = isset( $current[ $key ] ) ? (int) $current[ $key ] : 0;
			$change = self::change( $cur, $prev );
			if ( null !== $change && $change <= -$drop ) {
				$out[] = array(
					'key'      => (string) $key,
					'current'  => $cur,
					'previous' => (int) $prev,
					'change'   => $change,
				);
			}
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return ( $b['previous'] - $b['current'] ) - ( $a['previous'] - $a['current'] );
			}
		);
		return array_slice( $out, 0, $limit );
	}

	/**
	 * Date ranges: the selected period ending at the latest available date and the previous period of equal length.
	 *
	 * @param string $latest Latest date with data (Y-m-d).
	 * @param int    $days   Period length.
	 * @return array{start:string, end:string, prev_start:string, prev_end:string}
	 */
	public static function ranges( $latest, $days ) {
		$days = max( 1, (int) $days );
		$end  = new \DateTimeImmutable( $latest, new \DateTimeZone( 'UTC' ) );
		$start = $end->modify( '-' . ( $days - 1 ) . ' days' );
		$pend  = $start->modify( '-1 day' );
		$pstart = $pend->modify( '-' . ( $days - 1 ) . ' days' );
		return array(
			'start'      => $start->format( 'Y-m-d' ),
			'end'        => $end->format( 'Y-m-d' ),
			'prev_start' => $pstart->format( 'Y-m-d' ),
			'prev_end'   => $pend->format( 'Y-m-d' ),
		);
	}
}
