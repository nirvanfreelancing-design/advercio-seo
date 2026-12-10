<?php
/**
 * Server-rendered SVG charts (no external libraries). Hover tooltips are added by admin.js.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * One series per chart (different measures go in separate charts, never a second axis).
 */
class Charts {

	/**
	 * "Nice" axis maximum and tick step.
	 *
	 * @param float $max Data max.
	 * @return array{0:float, 1:float} [axis max, step]
	 */
	private static function nice( $max ) {
		if ( $max <= 0 ) {
			return array( 1.0, 0.5 );
		}
		$raw  = $max / 3;
		$mag  = pow( 10, floor( log10( $raw ) ) );
		$step = $mag;
		foreach ( array( 1, 2, 2.5, 5, 10 ) as $m ) {
			if ( $mag * $m >= $raw ) {
				$step = $mag * $m;
				break;
			}
		}
		return array( $step * ceil( $max / $step ), $step );
	}

	/**
	 * Compact number for axis labels.
	 *
	 * @param float $v Value.
	 * @return string
	 */
	private static function short( $v ) {
		if ( $v >= 1000000 ) {
			return rtrim( rtrim( number_format_i18n( $v / 1000000, 1 ), '0' ), '.,' ) . 'M';
		}
		if ( $v >= 1000 ) {
			return rtrim( rtrim( number_format_i18n( $v / 1000, 1 ), '0' ), '.,' ) . 'k';
		}
		return number_format_i18n( $v );
	}

	/**
	 * Tooltip lines for a Search Console day.
	 *
	 * @param array<string, mixed> $r Row.
	 * @return array<int, array{0:string, 1:string}>
	 */
	private static function gsc_tip( array $r ) {
		$impr = (int) $r['impressions'];
		return array(
			array( __( 'Clicks', 'advercio-seo' ), number_format_i18n( (int) $r['clicks'] ) ),
			array( __( 'Impressions', 'advercio-seo' ), number_format_i18n( $impr ) ),
			array( __( 'CTR', 'advercio-seo' ), $impr > 0 ? number_format_i18n( 100 * (int) $r['clicks'] / $impr, 1 ) . '%' : '—' ),
			array( __( 'Avg. position', 'advercio-seo' ), $impr > 0 ? number_format_i18n( (float) $r['position'], 1 ) : '—' ),
		);
	}

	/**
	 * Tooltip lines for a GA4 day.
	 *
	 * @param array<string, mixed> $r Row.
	 * @return array<int, array{0:string, 1:string}>
	 */
	private static function ga4_tip( array $r ) {
		$sessions = (int) $r['sessions'];
		return array(
			array( __( 'Sessions', 'advercio-seo' ), number_format_i18n( $sessions ) ),
			array( __( 'Engagement rate', 'advercio-seo' ), $sessions > 0 ? number_format_i18n( 100 * (int) $r['engaged_sessions'] / $sessions, 1 ) . '%' : '—' ),
			array( __( 'Key events', 'advercio-seo' ), number_format_i18n( (int) $r['key_events'] ) ),
		);
	}

	/**
	 * Daily line chart.
	 *
	 * @param string                           $title  Chart title (what it shows).
	 * @param string                           $metric Key in each row to plot.
	 * @param array<int, array<string, mixed>> $rows   Rows with date + metrics (also used by the tooltip).
	 * @return void
	 */
	public static function daily_line( $title, $metric, array $rows ) {
		$w  = 640;
		$h  = 190;
		$ml = 46;
		$mr = 64;
		$mt = 12;
		$mb = 26;
		$pw = $w - $ml - $mr;
		$ph = $h - $mt - $mb;
		$n  = count( $rows );
		if ( $n < 2 ) {
			return;
		}
		$values           = array_map( 'floatval', wp_list_pluck( $rows, $metric ) );
		list( $top, $step ) = self::nice( max( $values ) );
		$x = static function ( $i ) use ( $ml, $pw, $n ) {
			return $ml + $pw * $i / ( $n - 1 );
		};
		$y = static function ( $v ) use ( $mt, $ph, $top ) {
			return $mt + $ph - $ph * $v / $top;
		};

		$path = '';
		foreach ( $values as $i => $v ) {
			$path .= ( 0 === $i ? 'M' : 'L' ) . round( $x( $i ), 1 ) . ' ' . round( $y( $v ), 1 );
		}
		$points = array();
		foreach ( $rows as $r ) {
			$points[] = array(
				'd' => wp_date( get_option( 'date_format' ), strtotime( $r['date'] . ' 12:00:00 UTC' ) ),
				't' => isset( $r['sessions'] ) ? self::ga4_tip( $r ) : self::gsc_tip( $r ),
			);
		}
		echo '<figure class="advercio-chart" data-points="' . esc_attr( (string) wp_json_encode( $points ) ) . '" data-w="' . (int) $w . '" data-ml="' . (int) $ml . '" data-pw="' . (int) $pw . '">';
		echo '<figcaption class="advercio-chart__title">' . esc_html( $title ) . '</figcaption>';
		echo '<div class="advercio-chart__plot"><svg viewBox="0 0 ' . (int) $w . ' ' . (int) $h . '" role="img" aria-label="' . esc_attr( $title ) . '">';
		for ( $v = 0; $v <= $top + 1e-9; $v += $step ) {
			$gy = round( $y( $v ), 1 );
			echo '<line class="advercio-chart__grid" x1="' . (int) $ml . '" x2="' . (int) ( $ml + $pw ) . '" y1="' . esc_attr( (string) $gy ) . '" y2="' . esc_attr( (string) $gy ) . '" />';
			echo '<text class="advercio-chart__axis" x="' . (int) ( $ml - 8 ) . '" y="' . esc_attr( (string) ( $gy + 4 ) ) . '" text-anchor="end">' . esc_html( self::short( $v ) ) . '</text>';
		}
		foreach ( array_unique( array( 0, (int) floor( ( $n - 1 ) / 2 ), $n - 1 ) ) as $i ) {
			$anchor = 0 === $i ? 'start' : ( $n - 1 === $i ? 'end' : 'middle' );
			echo '<text class="advercio-chart__axis" x="' . esc_attr( (string) round( $x( $i ), 1 ) ) . '" y="' . (int) ( $h - 6 ) . '" text-anchor="' . esc_attr( $anchor ) . '">' . esc_html( wp_date( 'M j', strtotime( $rows[ $i ]['date'] . ' 12:00:00 UTC' ) ) ) . '</text>';
		}
		echo '<path class="advercio-chart__line" d="' . esc_attr( $path ) . '" />';
		$lx = round( $x( $n - 1 ), 1 );
		$ly = round( $y( end( $values ) ), 1 );
		echo '<circle class="advercio-chart__end" cx="' . esc_attr( (string) $lx ) . '" cy="' . esc_attr( (string) $ly ) . '" r="4" />';
		echo '<text class="advercio-chart__value" x="' . esc_attr( (string) ( $lx + 8 ) ) . '" y="' . esc_attr( (string) ( $ly + 4 ) ) . '">' . esc_html( self::short( end( $values ) ) ) . '</text>';
		echo '<line class="advercio-chart__cross" x1="0" x2="0" y1="' . (int) $mt . '" y2="' . (int) ( $mt + $ph ) . '" visibility="hidden" />';
		echo '</svg><div class="advercio-chart__tip" role="status" hidden></div></div></figure>';
	}
}
