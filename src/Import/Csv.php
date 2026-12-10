<?php
/**
 * Pure parser and validator for Search Console and GA4 CSV exports. No WordPress dependency.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Import;

/**
 * Supported reports:
 * - gsc:         Search Console Performance export (Queries.csv, Pages.csv, Dates.csv,
 *                Countries.csv or Devices.csv): dimension + Clicks, Impressions, CTR, Position.
 * - ga4_landing: GA4 Landing page report: Landing page + Sessions (+ optional engagement
 *                and key-event columns).
 * - ga4_organic: GA4 Organic Search figures: a Traffic acquisition table with the
 *                "Session default channel group" column (only the Organic Search rows are
 *                kept), or a Landing page / Date table the user confirms was filtered to
 *                Organic Search in GA4.
 *
 * Errors block an import; warnings do not. Metrics that a file does not contain stay
 * null: nothing is estimated or derived except CTR from clicks and impressions.
 */
class Csv {

	const TYPES    = array( 'gsc', 'ga4_landing', 'ga4_organic' );
	const MAX_ROWS = 50000;
	const ORGANIC  = 'organic search';

	/**
	 * Header aliases (lower-case) => canonical column.
	 *
	 * @var array<string, string>
	 */
	const GSC_DIMENSIONS = array(
		'top queries' => 'query',
		'query'       => 'query',
		'queries'     => 'query',
		'top pages'   => 'page',
		'page'        => 'page',
		'pages'       => 'page',
		'date'        => 'date',
		'country'     => 'country',
		'countries'   => 'country',
		'device'      => 'device',
		'devices'     => 'device',
	);

	/**
	 * GSC metric headers.
	 *
	 * @var array<string, string>
	 */
	const GSC_METRICS = array(
		'clicks'           => 'clicks',
		'impressions'      => 'impressions',
		'ctr'              => 'ctr',
		'position'         => 'position',
		'average position' => 'position',
	);

	/**
	 * GA4 dimension headers.
	 *
	 * @var array<string, string>
	 */
	const GA4_DIMENSIONS = array(
		'landing page'                     => 'landing_page',
		'landing page + query string'      => 'landing_page',
		'date'                             => 'date',
		'session default channel group'    => 'channel',
		'session primary channel group (default channel group)' => 'channel',
		'session default channel grouping' => 'channel',
		'default channel group'            => 'channel',
	);

	/**
	 * GA4 metric headers. Average engagement time *per active user* is a different
	 * metric from per session and is deliberately not mapped.
	 *
	 * @var array<string, string>
	 */
	const GA4_METRICS = array(
		'sessions'                            => 'sessions',
		'engaged sessions'                    => 'engaged_sessions',
		'engagement rate'                     => 'engagement_rate',
		'key events'                          => 'key_events',
		'average engagement time per session' => 'avg_engagement',
		'active users'                        => 'active_users',
	);

	/**
	 * Parse a CSV export.
	 *
	 * @param string               $content Raw file content.
	 * @param string               $type    gsc|ga4_landing|ga4_organic.
	 * @param array<string, mixed> $opts    start, end (Y-m-d, optional), organic_confirmed (bool).
	 * @return array{type:string, dimension:string, rows:array<int, array<string, mixed>>, columns:string[], errors:string[], warnings:string[], period:array{start:string, end:string}, file_period:array{start:string, end:string}, meta:array<string, string>, skipped:int, duplicates:int}
	 */
	public static function parse( $content, $type, array $opts = array() ) {
		$result = array(
			'type'        => (string) $type,
			'dimension'   => '',
			'rows'        => array(),
			'columns'     => array(),
			'errors'      => array(),
			'warnings'    => array(),
			'period'      => array(
				'start' => '',
				'end'   => '',
			),
			'file_period' => array(
				'start' => '',
				'end'   => '',
			),
			'meta'        => array(),
			'skipped'     => 0,
			'duplicates'  => 0,
		);
		if ( ! in_array( $type, self::TYPES, true ) ) {
			$result['errors'][] = 'Unknown report type.';
			return $result;
		}
		$content = (string) $content;
		if ( 0 === strpos( $content, "\xEF\xBB\xBF" ) ) {
			$content = substr( $content, 3 );
		}
		if ( '' === trim( $content ) ) {
			$result['errors'][] = 'The file is empty.';
			return $result;
		}
		if ( ! preg_match( '//u', $content ) ) {
			$result['errors'][] = 'The file is not valid UTF-8 text. Export it again as CSV from Google.';
			return $result;
		}

		$table = self::table( $content, $result['meta'] );
		if ( ! $table['header'] ) {
			$result['errors'][] = 'No header row was found.';
			return $result;
		}
		$fp = self::file_period( $result['meta'] );
		if ( null !== $fp ) {
			$result['file_period'] = $fp;
		}

		$map = self::map_header( $table['header'], $type );
		if ( $map['errors'] ) {
			$result['errors'] = $map['errors'];
			return $result;
		}
		$result['dimension'] = $map['dimension'];
		$result['columns']   = array_values( array_unique( array_values( $map['columns'] ) ) );

		if ( 'ga4_organic' === $type && ! in_array( 'channel', $map['columns'], true ) && empty( $opts['organic_confirmed'] ) ) {
			$result['errors'][] = 'This file has no "Session default channel group" column. Either export the Traffic acquisition report, or filter the report to "Organic Search" in GA4 and confirm that below.';
			return $result;
		}

		$start = isset( $opts['start'] ) ? self::valid_date( (string) $opts['start'] ) : '';
		$end   = isset( $opts['end'] ) ? self::valid_date( (string) $opts['end'] ) : '';
		if ( '' !== $start && '' !== $end && $start > $end ) {
			$result['errors'][] = 'The start date is after the end date.';
			return $result;
		}

		$seen  = array();
		$dates = array();
		foreach ( $table['rows'] as $line => $cells ) {
			if ( count( $result['rows'] ) >= self::MAX_ROWS ) {
				$result['errors'][] = sprintf( 'The file has more than %d rows. Split it into smaller exports.', self::MAX_ROWS );
				break;
			}
			$row = self::row( $cells, $map['columns'], $type, $line, $result['errors'] );
			if ( null === $row ) {
				continue;
			}
			if ( isset( $row['__skip'] ) ) {
				++$result['skipped'];
				continue;
			}
			if ( 'date' === $result['dimension'] ) {
				if ( ( '' !== $start && $row['key'] < $start ) || ( '' !== $end && $row['key'] > $end ) ) {
					++$result['skipped'];
					continue;
				}
				$dates[] = $row['key'];
			}
			$k = $row['key'];
			if ( isset( $seen[ $k ] ) ) {
				++$result['duplicates'];
				if ( $seen[ $k ] !== $row ) {
					$result['errors'][] = sprintf( 'Row %1$d: "%2$s" appears more than once with different values.', $line, self::short( $k ) );
				}
				continue;
			}
			$seen[ $k ]       = $row;
			$result['rows'][] = $row;
		}
		if ( $result['duplicates'] ) {
			$result['warnings'][] = sprintf( '%d duplicate row(s) in the file were ignored.', $result['duplicates'] );
		}
		if ( ! $result['rows'] && ! $result['errors'] ) {
			$result['errors'][] = 'ga4_organic' === $type && in_array( 'channel', $map['columns'], true )
				? 'The file has no "Organic Search" rows.'
				: 'The file has no data rows' . ( $result['skipped'] ? ' in the selected period.' : '.' );
		}

		// Reporting period: the file's own dates win over the form; they must agree.
		if ( $dates ) {
			$result['period'] = array(
				'start' => '' !== $start ? $start : min( $dates ),
				'end'   => '' !== $end ? $end : max( $dates ),
			);
		} elseif ( null !== $fp ) {
			if ( ( '' !== $start && $start !== $fp['start'] ) || ( '' !== $end && $end !== $fp['end'] ) ) {
				$result['errors'][] = sprintf( 'The file says it covers %1$s to %2$s, but %3$s to %4$s was selected. Leave the dates empty or select the same period.', $fp['start'], $fp['end'], '' !== $start ? $start : '…', '' !== $end ? $end : '…' );
			}
			$result['period'] = $fp;
		} elseif ( '' !== $start && '' !== $end ) {
			$result['period'] = array(
				'start' => $start,
				'end'   => $end,
			);
		} else {
			$result['errors'][] = 'Select the reporting period this export covers (Search Console exports do not include it).';
		}
		if ( 'gsc' === $type && 'date' !== $result['dimension'] && count( $result['rows'] ) >= 1000 ) {
			$result['warnings'][] = 'Search Console exports at most 1,000 rows per table, so totals are the sum of exported rows only.';
		}
		return $result;
	}

	/**
	 * Read the first table: comment lines (# key: value) become meta; the first non-comment
	 * line is the header; the table ends at the first blank line after data started.
	 *
	 * @param string                $content Content.
	 * @param array<string, string> $meta    Meta (by reference).
	 * @return array{header:string[], rows:array<int, string[]>}
	 */
	private static function table( $content, array &$meta ) {
		$delim = self::delimiter( self::first_data_line( $content ) );
		$fh    = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- in-memory stream.
		fwrite( $fh, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		rewind( $fh );
		$header = array();
		$rows   = array();
		$line   = 0;
		while ( false !== ( $cells = fgetcsv( $fh, 0, $delim, '"', '' ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			++$line;
			$cells = array_map(
				static function ( $c ) {
					return trim( (string) $c );
				},
				(array) $cells
			);
			$blank = '' === implode( '', $cells );
			if ( ! $header ) {
				if ( $blank ) {
					continue;
				}
				if ( 0 === strpos( $cells[0], '#' ) ) {
					$text = trim( ltrim( implode( $delim, $cells ), '#' ) );
					if ( preg_match( '/^([^:]+):\s*(.+)$/', $text, $m ) ) {
						$meta[ strtolower( trim( $m[1] ) ) ] = trim( $m[2] );
					}
					continue;
				}
				$header = $cells;
				continue;
			}
			if ( $blank ) {
				if ( $rows ) {
					break;
				}
				continue;
			}
			if ( 0 === strpos( $cells[0], '#' ) ) {
				break;
			}
			$rows[ $line ] = $cells;
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return array(
			'header' => $header,
			'rows'   => $rows,
		);
	}

	/**
	 * First line that is neither blank nor a comment.
	 *
	 * @param string $content Content.
	 * @return string
	 */
	private static function first_data_line( $content ) {
		foreach ( preg_split( '/\r\n|\r|\n/', $content ) as $l ) {
			$t = trim( (string) $l );
			if ( '' !== $t && '#' !== $t[0] ) {
				return $t;
			}
		}
		return '';
	}

	/**
	 * Guess the delimiter from the header line.
	 *
	 * @param string $line Header line.
	 * @return string
	 */
	public static function delimiter( $line ) {
		$best  = ',';
		$count = 0;
		foreach ( array( ',', ';', "\t" ) as $d ) {
			$n = substr_count( (string) $line, $d );
			if ( $n > $count ) {
				$best  = $d;
				$count = $n;
			}
		}
		return $best;
	}

	/**
	 * Map header cells to canonical columns and validate required ones.
	 *
	 * @param string[] $header Header.
	 * @param string   $type   Type.
	 * @return array{columns:array<int, string>, dimension:string, errors:string[]}
	 */
	public static function map_header( array $header, $type ) {
		$is_gsc  = 'gsc' === $type;
		$dims    = $is_gsc ? self::GSC_DIMENSIONS : self::GA4_DIMENSIONS;
		$metrics = $is_gsc ? self::GSC_METRICS : self::GA4_METRICS;
		$columns = array();
		$errors  = array();
		$found   = array();
		foreach ( $header as $i => $h ) {
			$k = strtolower( preg_replace( '/\s+/', ' ', trim( (string) $h ) ) );
			if ( isset( $dims[ $k ] ) ) {
				$columns[ $i ] = $dims[ $k ];
			} elseif ( isset( $metrics[ $k ] ) ) {
				$columns[ $i ] = $metrics[ $k ];
			} else {
				continue;
			}
			if ( isset( $found[ $columns[ $i ] ] ) ) {
				$errors[] = sprintf( 'Column "%s" appears more than once.', trim( (string) $h ) );
			}
			$found[ $columns[ $i ] ] = true;
		}
		// Detect the wrong report type early: GA4 headers in a GSC import and vice versa.
		$other = $is_gsc ? array_merge( self::GA4_METRICS, array( 'landing page' => 1 ) ) : array_merge( self::GSC_METRICS, array( 'top queries' => 1 ) );
		foreach ( $header as $h ) {
			$k = strtolower( trim( (string) $h ) );
			if ( isset( $other[ $k ] ) && ! isset( $metrics[ $k ] ) && ! isset( $dims[ $k ] ) ) {
				$errors[] = $is_gsc ? 'This looks like a GA4 export. Choose a GA4 report type.' : 'This looks like a Search Console export. Choose "Search Console performance".';
				break;
			}
		}
		$dim_cols  = array_values( array_intersect( $columns, array_values( $dims ) ) );
		$dimension = '';
		if ( $is_gsc ) {
			if ( 1 !== count( $dim_cols ) ) {
				$errors[] = 'Expected exactly one dimension column (Top queries, Top pages, Date, Country or Device).';
			} else {
				$dimension = $dim_cols[0];
			}
			foreach ( array( 'clicks', 'impressions', 'position' ) as $req ) {
				if ( empty( $found[ $req ] ) ) {
					$errors[] = sprintf( 'Missing required column "%s".', ucfirst( $req ) );
				}
			}
		} else {
			$non_channel = array_values( array_diff( $dim_cols, array( 'channel' ) ) );
			if ( 'ga4_landing' === $type ) {
				if ( array( 'landing_page' ) !== $non_channel ) {
					$errors[] = 'Expected a "Landing page" column (and no other dimension).';
				}
				$dimension = 'landing_page';
			} elseif ( count( $non_channel ) > 1 ) {
				$errors[] = 'Use at most one of "Landing page" or "Date" next to the channel column.';
			} elseif ( ! $non_channel && ! in_array( 'channel', $dim_cols, true ) ) {
				$errors[] = 'Expected a "Session default channel group", "Landing page" or "Date" column.';
			} else {
				$dimension = $non_channel ? $non_channel[0] : 'channel';
			}
			if ( empty( $found['sessions'] ) ) {
				$errors[] = 'Missing required column "Sessions".';
			}
		}
		return array(
			'columns'   => $columns,
			'dimension' => $dimension,
			'errors'    => array_values( array_unique( $errors ) ),
		);
	}

	/**
	 * Validate and convert one data row.
	 *
	 * @param string[]           $cells   Cells.
	 * @param array<int, string> $columns Column map.
	 * @param string             $type    Type.
	 * @param int                $line    Line number (for messages).
	 * @param string[]           $errors  Errors (by reference).
	 * @return array<string, mixed>|null Null when invalid; ['__skip' => true] for rows to ignore.
	 */
	private static function row( array $cells, array $columns, $type, $line, array &$errors ) {
		$raw = array();
		foreach ( $columns as $i => $col ) {
			$raw[ $col ] = isset( $cells[ $i ] ) ? (string) $cells[ $i ] : '';
		}
		if ( isset( $raw['channel'] ) ) {
			if ( self::ORGANIC !== strtolower( $raw['channel'] ) ) {
				return array( '__skip' => true );
			}
		}
		$first = strtolower( isset( $cells[0] ) ? (string) $cells[0] : '' );
		if ( in_array( $first, array( 'grand total', 'total', 'totals' ), true ) ) {
			return array( '__skip' => true );
		}
		$out = array();
		$bad = array();
		if ( 'gsc' === $type ) {
			foreach ( array( 'query', 'page', 'date', 'country', 'device' ) as $d ) {
				if ( isset( $raw[ $d ] ) ) {
					$out['key'] = 'date' === $d ? self::valid_date( $raw[ $d ] ) : $raw[ $d ];
					if ( '' === $out['key'] ) {
						$bad[] = 'date' === $d ? 'date "' . self::short( $raw[ $d ] ) . '"' : $d;
					}
				}
			}
			$clicks = self::number( $raw['clicks'] );
			$impr   = self::number( $raw['impressions'] );
			$pos    = self::number( $raw['position'] );
			if ( null === $clicks || $clicks < 0 || floor( $clicks ) !== $clicks ) {
				$bad[] = 'Clicks';
			}
			if ( null === $impr || $impr < 0 || floor( $impr ) !== $impr ) {
				$bad[] = 'Impressions';
			}
			if ( null === $pos || $pos < 0 ) {
				$bad[] = 'Position';
			}
			if ( null !== $clicks && null !== $impr && $clicks > $impr ) {
				$bad[] = 'Clicks (more than impressions)';
			}
			if ( isset( $raw['ctr'] ) && '' !== $raw['ctr'] ) {
				$ctr = self::ratio( $raw['ctr'] );
				if ( null === $ctr || $ctr > 1 ) {
					$bad[] = 'CTR';
				}
			}
			if ( $bad ) {
				$errors[] = sprintf( 'Row %1$d: invalid %2$s.', $line, implode( ', ', array_unique( $bad ) ) );
				return null;
			}
			$out['clicks']      = (int) $clicks;
			$out['impressions'] = (int) $impr;
			$out['ctr']         = $impr > 0 ? $clicks / $impr : 0.0;
			$out['position']    = (float) $pos;
			return $out;
		}

		if ( isset( $raw['landing_page'] ) ) {
			$out['key'] = $raw['landing_page'];
			if ( '' === $out['key'] ) {
				$bad[] = 'landing page';
			}
		} elseif ( isset( $raw['date'] ) ) {
			$out['key'] = self::valid_date( $raw['date'] );
			if ( '' === $out['key'] ) {
				$bad[] = 'date "' . self::short( $raw['date'] ) . '"';
			}
		} else {
			$out['key'] = 'Organic Search';
		}
		$sessions = self::number( $raw['sessions'] );
		if ( null === $sessions || $sessions < 0 || floor( $sessions ) !== $sessions ) {
			$bad[] = 'Sessions';
		}
		$out['sessions'] = (int) $sessions;
		$ints            = array( 'engaged_sessions', 'active_users' );
		foreach ( array( 'engaged_sessions', 'engagement_rate', 'key_events', 'avg_engagement', 'active_users' ) as $m ) {
			if ( ! isset( $raw[ $m ] ) || '' === $raw[ $m ] ) {
				$out[ $m ] = null;
				continue;
			}
			$v = 'engagement_rate' === $m ? self::ratio( $raw[ $m ] ) : self::number( $raw[ $m ] );
			if ( 'avg_engagement' === $m && null === $v ) {
				$v = self::duration( $raw[ $m ] );
			}
			if ( null === $v || $v < 0 || ( 'engagement_rate' === $m && $v > 1 ) || ( in_array( $m, $ints, true ) && floor( $v ) !== $v ) ) {
				$bad[]     = $m;
				$out[ $m ] = null;
				continue;
			}
			$out[ $m ] = in_array( $m, $ints, true ) ? (int) $v : (float) $v;
		}
		if ( null !== $out['engaged_sessions'] && null !== $sessions && $out['engaged_sessions'] > $sessions ) {
			$bad[] = 'engaged_sessions (more than sessions)';
		}
		if ( $bad ) {
			$errors[] = sprintf( 'Row %1$d: invalid %2$s.', $line, implode( ', ', array_unique( $bad ) ) );
			return null;
		}
		return $out;
	}

	/**
	 * Parse a number: "1,234", "1 234", "1234.5", "1.234,5", "3,5" (decimal comma).
	 *
	 * @param string $s Value.
	 * @return float|null
	 */
	public static function number( $s ) {
		$s = trim( str_replace( array( "\xC2\xA0", ' ' ), '', (string) $s ) );
		if ( '' === $s ) {
			return null;
		}
		if ( preg_match( '/^-?\d{1,3}(,\d{3})+(\.\d+)?$/', $s ) ) {
			$s = str_replace( ',', '', $s );
		} elseif ( preg_match( '/^-?[1-9]\d{0,2}(\.\d{3}){2,}(,\d+)?$/', $s ) || preg_match( '/^-?[1-9]\d{0,2}(\.\d{3})+,\d+$/', $s ) ) {
			// Dot grouping only when unambiguous: "1.234.567" or "1.234,5". A lone "1.234" is a decimal.
			$s = str_replace( array( '.', ',' ), array( '', '.' ), $s );
		} elseif ( preg_match( '/^-?\d+,\d+$/', $s ) ) {
			$s = str_replace( ',', '.', $s );
		}
		return is_numeric( $s ) ? (float) $s : null;
	}

	/**
	 * Parse a ratio: "3.5%" => 0.035; "0.035" => 0.035.
	 *
	 * @param string $s Value.
	 * @return float|null
	 */
	public static function ratio( $s ) {
		$s = trim( (string) $s );
		if ( '' !== $s && '%' === substr( $s, -1 ) ) {
			$n = self::number( substr( $s, 0, -1 ) );
			return null === $n || $n < 0 ? null : $n / 100;
		}
		$n = self::number( $s );
		return null === $n || $n < 0 ? null : $n;
	}

	/**
	 * Parse a duration "1m 05s", "00:01:05" or "65" into seconds.
	 *
	 * @param string $s Value.
	 * @return float|null
	 */
	public static function duration( $s ) {
		$s = trim( (string) $s );
		if ( preg_match( '/^(?:(\d+):)?(\d{1,2}):(\d{2})$/', $s, $m ) ) {
			return (float) ( (int) $m[1] * 3600 + (int) $m[2] * 60 + (int) $m[3] );
		}
		if ( preg_match( '/^(?:(\d+)h\s*)?(?:(\d+)m\s*)?(?:(\d+(?:\.\d+)?)s)?$/', $s, $m ) && '' !== $s ) {
			return (int) ( isset( $m[1] ) ? $m[1] : 0 ) * 3600 + (int) ( isset( $m[2] ) ? $m[2] : 0 ) * 60 + (float) ( isset( $m[3] ) ? $m[3] : 0 );
		}
		return self::number( $s );
	}

	/**
	 * Normalise a date (Y-m-d or GA4's Ymd) or return ''.
	 *
	 * @param string $s Value.
	 * @return string
	 */
	public static function valid_date( $s ) {
		$s = trim( (string) $s );
		if ( preg_match( '/^(\d{4})(\d{2})(\d{2})$/', $s, $m ) || preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m ) ) {
			if ( checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
				return $m[1] . '-' . $m[2] . '-' . $m[3];
			}
		}
		return '';
	}

	/**
	 * Period stated in GA4 export comments ("# Start date: 20241101").
	 *
	 * @param array<string, string> $meta Meta.
	 * @return array{start:string, end:string}|null
	 */
	public static function file_period( array $meta ) {
		$start = isset( $meta['start date'] ) ? self::valid_date( $meta['start date'] ) : '';
		$end   = isset( $meta['end date'] ) ? self::valid_date( $meta['end date'] ) : '';
		return '' !== $start && '' !== $end && $start <= $end ? array(
			'start' => $start,
			'end'   => $end,
		) : null;
	}

	/**
	 * Shorten a value for messages.
	 *
	 * @param string $s Value.
	 * @return string
	 */
	private static function short( $s ) {
		$s = (string) $s;
		return strlen( $s ) > 60 ? substr( $s, 0, 57 ) . '…' : $s;
	}
}
