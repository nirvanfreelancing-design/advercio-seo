<?php
/**
 * Manually imported Search Console and GA4 datasets.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Import;

use Advercio\SEO\Core\Installer;
use Advercio\SEO\Core\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Every import is one dataset with its source (report type), dimension, reporting period,
 * file name and SHA-256 of the file. Search Console rows and GA4 rows live in separate
 * tables with separate metric columns, so the two are never mixed, and reports always
 * read one dataset at a time (overlapping datasets are never summed). Metrics a file did
 * not contain are stored as NULL and shown as unavailable.
 */
class Datasets {

	const PREVIEW_TTL = 1800;

	/**
	 * Human labels per source.
	 *
	 * @return array<string, string>
	 */
	public static function sources() {
		return array(
			'gsc'         => __( 'Search Console performance', 'advercio-seo' ),
			'ga4_landing' => __( 'GA4 landing pages', 'advercio-seo' ),
			'ga4_organic' => __( 'GA4 Organic Search', 'advercio-seo' ),
		);
	}

	/**
	 * Human labels per dimension.
	 *
	 * @return array<string, string>
	 */
	public static function dimensions() {
		return array(
			'query'        => __( 'Queries', 'advercio-seo' ),
			'page'         => __( 'Pages', 'advercio-seo' ),
			'date'         => __( 'Dates', 'advercio-seo' ),
			'country'      => __( 'Countries', 'advercio-seo' ),
			'device'       => __( 'Devices', 'advercio-seo' ),
			'landing_page' => __( 'Landing pages', 'advercio-seo' ),
			'channel'      => __( 'Channel total', 'advercio-seo' ),
		);
	}

	/**
	 * Is the source a Search Console one?
	 *
	 * @param string $source Source.
	 * @return bool
	 */
	public static function is_gsc( $source ) {
		return 'gsc' === $source;
	}

	/**
	 * Store a parsed file for preview; returns a token.
	 *
	 * @param array<string, mixed> $parsed    Csv::parse() result.
	 * @param string               $file_name Original file name.
	 * @param string               $hash      SHA-256 of the file.
	 * @return string
	 */
	public static function stash( array $parsed, $file_name, $hash ) {
		$token = wp_generate_password( 20, false );
		set_transient(
			self::preview_key( $token ),
			array(
				'parsed'    => $parsed,
				'file_name' => sanitize_file_name( (string) $file_name ),
				'hash'      => (string) $hash,
				'user'      => get_current_user_id(),
			),
			self::PREVIEW_TTL
		);
		return $token;
	}

	/**
	 * Load a preview (only for the user who uploaded it).
	 *
	 * @param string $token Token.
	 * @return array<string, mixed>|null
	 */
	public static function preview( $token ) {
		$token = preg_replace( '/[^A-Za-z0-9]/', '', (string) $token );
		if ( '' === $token ) {
			return null;
		}
		$data = get_transient( self::preview_key( $token ) );
		if ( ! is_array( $data ) || (int) $data['user'] !== get_current_user_id() ) {
			return null;
		}
		return $data;
	}

	/**
	 * Discard a preview.
	 *
	 * @param string $token Token.
	 * @return void
	 */
	public static function discard( $token ) {
		delete_transient( self::preview_key( preg_replace( '/[^A-Za-z0-9]/', '', (string) $token ) ) );
	}

	/**
	 * Transient key.
	 *
	 * @param string $token Token.
	 * @return string
	 */
	private static function preview_key( $token ) {
		return 'advercio_seo_import_' . get_current_user_id() . '_' . $token;
	}

	/**
	 * Existing datasets that duplicate or overlap an import.
	 *
	 * @param string $source    Source.
	 * @param string $dimension Dimension.
	 * @param string $start     Period start.
	 * @param string $end       Period end.
	 * @param string $hash      File hash.
	 * @return array{same_file:array<int, array<string, mixed>>, overlapping:array<int, array<string, mixed>>}
	 */
	public static function conflicts( $source, $dimension, $start, $end, $hash ) {
		$out = array(
			'same_file'   => array(),
			'overlapping' => array(),
		);
		foreach ( self::all() as $set ) {
			if ( $set['file_hash'] === $hash ) {
				$out['same_file'][] = $set;
			} elseif ( $set['source'] === $source && $set['dimension'] === $dimension && $set['period_start'] <= $end && $set['period_end'] >= $start ) {
				$out['overlapping'][] = $set;
			}
		}
		return $out;
	}

	/**
	 * Import a preview.
	 *
	 * @param array<string, mixed> $preview Preview from preview().
	 * @param int[]                $replace Dataset ids to replace (delete) after a successful import.
	 * @return int|\WP_Error New dataset id.
	 */
	public static function import( array $preview, array $replace = array() ) {
		global $wpdb;
		$p = $preview['parsed'];
		if ( ! empty( $p['errors'] ) || empty( $p['rows'] ) ) {
			return new \WP_Error( 'advercio_seo_import_invalid', __( 'The file has errors. Fix them and upload it again.', 'advercio-seo' ) );
		}
		$conflicts = self::conflicts( $p['type'], $p['dimension'], $p['period']['start'], $p['period']['end'], $preview['hash'] );
		$replace   = array_map( 'intval', $replace );
		foreach ( $conflicts['same_file'] as $set ) {
			if ( ! in_array( (int) $set['id'], $replace, true ) ) {
				return new \WP_Error( 'advercio_seo_import_duplicate', __( 'This exact file was already imported. Replace the existing dataset or remove it first.', 'advercio-seo' ) );
			}
		}
		$t = Installer::tables();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			$t['import_sets'],
			array(
				'source'       => $p['type'],
				'dimension'    => $p['dimension'],
				'period_start' => $p['period']['start'],
				'period_end'   => $p['period']['end'],
				'file_name'    => substr( (string) $preview['file_name'], 0, 190 ),
				'file_hash'    => (string) $preview['hash'],
				'row_count'    => count( $p['rows'] ),
				'metric_columns' => implode( ',', (array) $p['columns'] ),
				'imported_by'  => get_current_user_id(),
				'imported_at'  => current_time( 'mysql', true ),
			)
		);
		$id = (int) $wpdb->insert_id;
		if ( ! $id ) {
			return new \WP_Error( 'advercio_seo_import_db', __( 'The dataset could not be saved.', 'advercio-seo' ) );
		}
		$tuples = array();
		foreach ( $p['rows'] as $r ) {
			$key = (string) $r['key'];
			if ( self::is_gsc( $p['type'] ) ) {
				$tuples[] = $wpdb->prepare( '(%d,%s,%s,%d,%d,%f)', $id, md5( $key ), $key, (int) $r['clicks'], (int) $r['impressions'], (float) $r['position'] );
			} else {
				$tuples[] = '(' . $wpdb->prepare( '%d,%s,%s,%d', $id, md5( $key ), $key, (int) $r['sessions'] ) . ',' . self::nullable( $r['engaged_sessions'], '%d' ) . ',' . self::nullable( $r['engagement_rate'], '%f' ) . ',' . self::nullable( $r['key_events'], '%f' ) . ',' . self::nullable( $r['avg_engagement'], '%f' ) . ',' . self::nullable( $r['active_users'], '%d' ) . ')';
			}
		}
		$table   = self::is_gsc( $p['type'] ) ? $t['import_gsc'] : $t['import_ga4'];
		$columns = self::is_gsc( $p['type'] ) ? '(set_id,key_hash,key_value,clicks,impressions,position)' : '(set_id,key_hash,key_value,sessions,engaged_sessions,engagement_rate,key_events,avg_engagement,active_users)';
		foreach ( array_chunk( $tuples, 500 ) as $chunk ) {
			$ok = $wpdb->query( "INSERT INTO {$table} {$columns} VALUES " . implode( ',', $chunk ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- tuples prepared above.
			if ( false === $ok ) {
				self::delete( $id, false );
				return new \WP_Error( 'advercio_seo_import_db', __( 'The rows could not be saved.', 'advercio-seo' ) );
			}
		}
		// phpcs:enable
		foreach ( $replace as $old ) {
			if ( $old !== $id && self::get( $old ) ) {
				self::delete( $old, false );
			}
		}
		Logger::log(
			'audit',
			'import',
			'Data imported manually',
			array(
				'dataset'  => $id,
				'source'   => $p['type'],
				'period'   => $p['period']['start'] . '..' . $p['period']['end'],
				'rows'     => count( $p['rows'] ),
				'replaced' => $replace,
			)
		);
		return $id;
	}

	/**
	 * SQL literal for a nullable number.
	 *
	 * @param int|float|null $value  Value.
	 * @param string         $format %d|%f.
	 * @return string
	 */
	private static function nullable( $value, $format ) {
		global $wpdb;
		return null === $value ? 'NULL' : $wpdb->prepare( $format, $value ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- format is a fixed placeholder.
	}

	/**
	 * All datasets, newest first.
	 *
	 * @param string $source Optional source filter.
	 * @return array<int, array<string, mixed>>
	 */
	public static function all( $source = '' ) {
		global $wpdb;
		$t     = Installer::table( 'import_sets' );
		$where = '' !== $source ? $wpdb->prepare( ' WHERE source = %s', $source ) : '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = (array) $wpdb->get_results( "SELECT * FROM {$t}{$where} ORDER BY period_end DESC, id DESC", ARRAY_A );
		return array_map( array( __CLASS__, 'shape' ), $rows );
	}

	/**
	 * One dataset.
	 *
	 * @param int $id Id.
	 * @return array<string, mixed>|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$t   = Installer::table( 'import_sets' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $row ? self::shape( $row ) : null;
	}

	/**
	 * Typed dataset row.
	 *
	 * @param array<string, mixed> $r Row.
	 * @return array<string, mixed>
	 */
	private static function shape( $r ) {
		return array(
			'id'           => (int) $r['id'],
			'source'       => (string) $r['source'],
			'dimension'    => (string) $r['dimension'],
			'period_start' => (string) $r['period_start'],
			'period_end'   => (string) $r['period_end'],
			'file_name'    => (string) $r['file_name'],
			'file_hash'    => (string) $r['file_hash'],
			'row_count'    => (int) $r['row_count'],
			'columns'      => '' !== (string) $r['metric_columns'] ? explode( ',', (string) $r['metric_columns'] ) : array(),
			'imported_by'  => (int) $r['imported_by'],
			'imported_at'  => (string) $r['imported_at'],
		);
	}

	/**
	 * Delete a dataset and its rows.
	 *
	 * @param int  $id  Id.
	 * @param bool $log Write an audit entry.
	 * @return bool
	 */
	public static function delete( $id, $log = true ) {
		global $wpdb;
		$set = self::get( $id );
		if ( ! $set ) {
			return false;
		}
		$t = Installer::tables();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( self::is_gsc( $set['source'] ) ? $t['import_gsc'] : $t['import_ga4'], array( 'set_id' => (int) $id ), array( '%d' ) );
		$wpdb->delete( $t['import_sets'], array( 'id' => (int) $id ), array( '%d' ) );
		// phpcs:enable
		if ( $log ) {
			Logger::log( 'audit', 'import', 'Imported dataset removed', array( 'dataset' => (int) $id ) );
		}
		return true;
	}

	/**
	 * Delete every imported dataset.
	 *
	 * @return void
	 */
	public static function delete_all() {
		global $wpdb;
		foreach ( array( 'import_gsc', 'import_ga4', 'import_sets' ) as $key ) {
			$wpdb->query( 'DELETE FROM ' . Installer::table( $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		}
		Logger::log( 'audit', 'import', 'All imported datasets removed' );
	}

	/**
	 * Rows of a dataset.
	 *
	 * @param int    $id    Id.
	 * @param int    $limit Limit (0 = all).
	 * @param string $key   Only this key ('' = all).
	 * @return array<int, array<string, mixed>>
	 */
	public static function rows( $id, $limit = 50, $key = '' ) {
		global $wpdb;
		$set = self::get( $id );
		if ( ! $set ) {
			return array();
		}
		$gsc   = self::is_gsc( $set['source'] );
		$table = Installer::table( $gsc ? 'import_gsc' : 'import_ga4' );
		$order = 'date' === $set['dimension'] ? 'key_value ASC' : ( $gsc ? 'clicks DESC, impressions DESC' : 'sessions DESC' );
		$where = $wpdb->prepare( 'set_id = %d', (int) $id ) . ( '' !== $key ? $wpdb->prepare( ' AND key_hash = %s', md5( $key ) ) : '' );
		$lim   = $limit > 0 ? $wpdb->prepare( ' LIMIT %d', (int) $limit ) : '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- parts prepared above.
		$rows = (array) $wpdb->get_results( "SELECT * FROM {$table} WHERE {$where} ORDER BY {$order}{$lim}", ARRAY_A );
		return array_map(
			static function ( $r ) use ( $gsc ) {
				if ( $gsc ) {
					$impr = (int) $r['impressions'];
					return array(
						'key'         => (string) $r['key_value'],
						'clicks'      => (int) $r['clicks'],
						'impressions' => $impr,
						'ctr'         => $impr > 0 ? (int) $r['clicks'] / $impr : 0.0,
						'position'    => (float) $r['position'],
					);
				}
				return array(
					'key'              => (string) $r['key_value'],
					'sessions'         => (int) $r['sessions'],
					'engaged_sessions' => null === $r['engaged_sessions'] ? null : (int) $r['engaged_sessions'],
					'engagement_rate'  => null === $r['engagement_rate'] ? null : (float) $r['engagement_rate'],
					'key_events'       => null === $r['key_events'] ? null : (float) $r['key_events'],
					'avg_engagement'   => null === $r['avg_engagement'] ? null : (float) $r['avg_engagement'],
					'active_users'     => null === $r['active_users'] ? null : (int) $r['active_users'],
				);
			},
			$rows
		);
	}

	/**
	 * Totals of a dataset. Search Console: clicks and impressions summed, CTR derived,
	 * position weighted by impressions. GA4: sums; engagement rate is engaged ÷ sessions
	 * when engaged sessions are known, else the session-weighted mean of the file's rates;
	 * a metric missing from any row is null.
	 *
	 * @param int $id Id.
	 * @return array<string, mixed>
	 */
	public static function totals( $id ) {
		$set  = self::get( $id );
		$rows = $set ? self::rows( $id, 0 ) : array();
		if ( $set && self::is_gsc( $set['source'] ) ) {
			return \Advercio\SEO\SiteKit\Parse::gsc_totals( $rows );
		}
		return self::ga4_totals( $rows );
	}

	/**
	 * Aggregate GA4 rows.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows.
	 * @return array<string, mixed>
	 */
	public static function ga4_totals( array $rows ) {
		$t = array(
			'sessions'         => 0,
			'engaged_sessions' => 0,
			'key_events'       => 0.0,
			'active_users'     => null,
			'engagement_rate'  => null,
			'avg_engagement'   => null,
		);
		$known = array(
			'engaged_sessions' => true,
			'key_events'       => true,
			'engagement_rate'  => true,
			'avg_engagement'   => true,
		);
		$rate_w = 0.0;
		$dur_w  = 0.0;
		foreach ( $rows as $r ) {
			$t['sessions'] += (int) $r['sessions'];
			foreach ( array( 'engaged_sessions', 'key_events', 'engagement_rate', 'avg_engagement' ) as $m ) {
				if ( null === $r[ $m ] ) {
					$known[ $m ] = false;
				}
			}
			$t['engaged_sessions'] += (int) $r['engaged_sessions'];
			$t['key_events']       += (float) $r['key_events'];
			$rate_w                += (float) $r['engagement_rate'] * (int) $r['sessions'];
			$dur_w                 += (float) $r['avg_engagement'] * (int) $r['sessions'];
		}
		if ( ! $rows || ! $known['engaged_sessions'] ) {
			$t['engaged_sessions'] = null;
		}
		if ( ! $rows || ! $known['key_events'] ) {
			$t['key_events'] = null;
		}
		if ( $t['sessions'] > 0 && null !== $t['engaged_sessions'] ) {
			$t['engagement_rate'] = $t['engaged_sessions'] / $t['sessions'];
		} elseif ( $t['sessions'] > 0 && $known['engagement_rate'] ) {
			$t['engagement_rate'] = $rate_w / $t['sessions'];
		}
		if ( $t['sessions'] > 0 && $known['avg_engagement'] ) {
			$t['avg_engagement'] = $dur_w / $t['sessions'];
		}
		return $t;
	}

	/**
	 * Latest page-level dataset row for a URL (GSC: full URL; GA4: landing-page path).
	 *
	 * @param string $source gsc|ga4_landing|ga4_organic.
	 * @param string $url    Page URL.
	 * @return array{set:array<string, mixed>, row:array<string, mixed>}|null
	 */
	public static function for_url( $source, $url ) {
		$gsc  = self::is_gsc( $source );
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$keys = $gsc ? array_unique( array( $url, untrailingslashit( $url ), trailingslashit( $url ), set_url_scheme( $url, 'https' ), set_url_scheme( $url, 'http' ) ) ) : array_unique( array( $path, untrailingslashit( $path ), trailingslashit( $path ) ) );
		foreach ( self::all( $source ) as $set ) {
			if ( ( $gsc && 'page' !== $set['dimension'] ) || ( ! $gsc && 'landing_page' !== $set['dimension'] ) ) {
				continue;
			}
			foreach ( $keys as $k ) {
				if ( '' === $k ) {
					continue;
				}
				$rows = self::rows( $set['id'], 1, $k );
				if ( $rows ) {
					return array(
						'set' => $set,
						'row' => $rows[0],
					);
				}
			}
		}
		return null;
	}
}
