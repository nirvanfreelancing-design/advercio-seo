<?php
/**
 * Redirect persistence.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Redirects;

use Advercio\SEO\Core\Installer;
use Advercio\SEO\Core\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * CRUD for redirect rules. Pattern rules (prefix/regex) are cached; exact rules use an indexed lookup.
 */
class Repository {

	const CACHE_KEY = 'advercio_seo_pattern_redirects';

	/**
	 * Table.
	 *
	 * @return string
	 */
	private static function table() {
		return Installer::table( 'redirects' );
	}

	/**
	 * Candidate rules for a request: exact matches on the normalised path plus all pattern rules.
	 *
	 * @param string $path Request path.
	 * @return array<int, array<string, mixed>>
	 */
	public static function candidates( $path ) {
		global $wpdb;
		$table = self::table();
		$norm  = Matcher::normalize_path( $path );
		$alts  = array_unique( array( $norm, $norm . '/', ltrim( $norm, '/' ), Matcher::encode_path( $norm ) ) );
		$place = implode( ',', array_fill( 0, count( $alts ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
		$exact = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE enabled = 1 AND match_type = 'exact' AND ( source IN ($place) OR source LIKE %s )", array_merge( $alts, array( $wpdb->esc_like( $norm ) . '?%' ) ) ), ARRAY_A );
		return array_merge( $exact, self::pattern_rules() );
	}

	/**
	 * Cached enabled prefix/regex rules.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function pattern_rules() {
		$cached = get_transient( self::CACHE_KEY );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = (array) $wpdb->get_results( "SELECT * FROM {$table} WHERE enabled = 1 AND match_type IN ('prefix','regex') ORDER BY id ASC LIMIT 2000", ARRAY_A );
		set_transient( self::CACHE_KEY, $rows, DAY_IN_SECONDS );
		return $rows;
	}

	/**
	 * Clear caches.
	 *
	 * @return void
	 */
	public static function flush() {
		delete_transient( self::CACHE_KEY );
	}

	/**
	 * All rules (admin listing).
	 *
	 * @param array{search?:string,per_page?:int,page?:int} $args Args.
	 * @return array{items:array<int,array<string,mixed>>,total:int}
	 */
	public static function query( array $args = array() ) {
		global $wpdb;
		$table    = self::table();
		$per_page = isset( $args['per_page'] ) ? max( 1, (int) $args['per_page'] ) : 50;
		$page     = isset( $args['page'] ) ? max( 1, (int) $args['page'] ) : 1;
		$where    = '1=1';
		$params   = array();
		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';
			$where    = '( source LIKE %s OR target LIKE %s )';
			$params[] = $like;
			$params[] = $like;
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.PreparedSQL.NotPrepared -- $where is built from literals + placeholders.
		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where}";
		if ( $params ) {
			$count_sql = $wpdb->prepare( $count_sql, $params );
		}
		$total = (int) $wpdb->get_var( $count_sql );
		$items = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $params, array( $per_page, ( $page - 1 ) * $per_page ) ) ), ARRAY_A );
		// phpcs:enable
		return array(
			'items' => $items,
			'total' => $total,
		);
	}

	/**
	 * All rules for analysis/export.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function all() {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (array) $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id ASC LIMIT 20000", ARRAY_A );
	}

	/**
	 * Get one.
	 *
	 * @param int $id Id.
	 * @return array<string, mixed>|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
		return $row ? $row : null;
	}

	/**
	 * Normalise input into a storable rule.
	 *
	 * @param array<string, mixed> $data Raw.
	 * @return array<string, mixed>
	 */
	public static function prepare( array $data ) {
		$type   = isset( $data['match_type'] ) ? sanitize_key( (string) $data['match_type'] ) : 'exact';
		$source = isset( $data['source'] ) ? trim( wp_unslash( (string) $data['source'] ) ) : '';
		if ( 'regex' !== $type ) {
			$home = (string) wp_parse_url( home_url(), PHP_URL_HOST );
			if ( preg_match( '#^https?://#i', $source ) && strcasecmp( (string) wp_parse_url( $source, PHP_URL_HOST ), $home ) === 0 ) {
				$path   = (string) wp_parse_url( $source, PHP_URL_PATH );
				$query  = (string) wp_parse_url( $source, PHP_URL_QUERY );
				$source = ( '' !== $path ? $path : '/' ) . ( '' !== $query ? '?' . $query : '' );
			}
			$source = sanitize_text_field( $source );
			$source = '/' . ltrim( $source, '/' );
		} else {
			$source = substr( wp_strip_all_tags( $source ), 0, 255 );
		}
		$target = isset( $data['target'] ) ? trim( wp_unslash( (string) $data['target'] ) ) : '';
		$target = '' === $target ? '' : ( 0 === strpos( $target, '/' ) ? sanitize_text_field( $target ) : esc_url_raw( $target, array( 'http', 'https' ) ) );
		return array(
			'source'      => substr( $source, 0, 255 ),
			'match_type'  => $type,
			'target'      => $target,
			'status_code' => isset( $data['status_code'] ) ? (int) $data['status_code'] : 301,
			'query_mode'  => isset( $data['query_mode'] ) && in_array( $data['query_mode'], Matcher::QUERY_MODES, true ) ? (string) $data['query_mode'] : 'ignore',
			'enabled'     => isset( $data['enabled'] ) ? ( $data['enabled'] ? 1 : 0 ) : 1,
			'note'        => isset( $data['note'] ) ? substr( sanitize_text_field( wp_unslash( (string) $data['note'] ) ), 0, 255 ) : '',
		);
	}

	/**
	 * Create or update.
	 *
	 * @param array<string, mixed> $data Raw data.
	 * @param int                  $id   Id for update.
	 * @return int|\WP_Error Id.
	 */
	public static function save( array $data, $id = 0 ) {
		global $wpdb;
		$rule   = self::prepare( $data );
		$errors = Matcher::validate( $rule );
		if ( $errors ) {
			return new \WP_Error( 'advercio_seo_invalid_redirect', implode( ' ', $errors ) );
		}
		$now                = current_time( 'mysql', true );
		$rule['updated_at'] = $now;
		if ( $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->update( self::table(), $rule, array( 'id' => (int) $id ) );
		} else {
			// Avoid duplicate exact sources.
			if ( 'exact' === $rule['match_type'] ) {
				$table = self::table();
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$dupe = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE match_type = 'exact' AND source = %s", $rule['source'] ) );
				if ( $dupe ) {
					return new \WP_Error( 'advercio_seo_duplicate_redirect', __( 'A redirect for this source already exists.', 'advercio-seo' ) );
				}
			}
			$rule['created_at'] = $now;
			$rule['created_by'] = get_current_user_id();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->insert( self::table(), $rule );
			$id = (int) $wpdb->insert_id;
		}
		self::flush();
		Logger::log(
			'audit',
			'redirects',
			'Redirect saved',
			array(
				'id' => (int) $id,
				'source' => $rule['source'],
				'target' => $rule['target'],
				'status' => $rule['status_code'],
			)
		);
		return (int) $id;
	}

	/**
	 * Delete.
	 *
	 * @param int $id Id.
	 * @return void
	 */
	public static function delete( $id ) {
		global $wpdb;
		$rule = self::get( $id );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( self::table(), array( 'id' => (int) $id ), array( '%d' ) );
		self::flush();
		if ( $rule ) {
			Logger::log(
				'audit',
				'redirects',
				'Redirect deleted',
				array(
					'id' => (int) $id,
					'source' => $rule['source'],
					'target' => $rule['target'],
				)
			);
		}
	}

	/**
	 * Toggle enabled.
	 *
	 * @param int  $id      Id.
	 * @param bool $enabled Enabled.
	 * @return void
	 */
	public static function set_enabled( $id, $enabled ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update(
			self::table(),
			array(
				'enabled' => $enabled ? 1 : 0,
				'updated_at' => current_time( 'mysql', true ),
			),
			array( 'id' => (int) $id )
		);
		self::flush();
	}

	/**
	 * Record a hit.
	 *
	 * @param int $id Id.
	 * @return void
	 */
	public static function hit( $id ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET hits = hits + 1, last_hit = %s WHERE id = %d", current_time( 'mysql', true ), $id ) );
	}

	/**
	 * Export CSV.
	 *
	 * @return string
	 */
	public static function export_csv() {
		$fh = fopen( 'php://temp', 'w+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fputcsv( $fh, array( 'source', 'target', 'status_code', 'match_type', 'query_mode', 'enabled', 'note' ) );
		foreach ( self::all() as $r ) {
			fputcsv( $fh, array( self::csv_safe( $r['source'] ), self::csv_safe( $r['target'] ), $r['status_code'], $r['match_type'], $r['query_mode'], $r['enabled'], self::csv_safe( $r['note'] ) ) );
		}
		rewind( $fh );
		$csv = (string) stream_get_contents( $fh );
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return $csv;
	}

	/**
	 * Neutralise spreadsheet formula injection.
	 *
	 * @param string $v Value.
	 * @return string
	 */
	public static function csv_safe( $v ) {
		$v = (string) $v;
		return ( '' !== $v && in_array( $v[0], array( '=', '+', '-', '@' ), true ) ) ? "'" . $v : $v;
	}

	/**
	 * Import CSV (header row required). Returns counts.
	 *
	 * @param string $csv CSV text.
	 * @return array{imported:int,skipped:int,errors:string[]}
	 */
	public static function import_csv( $csv ) {
		$lines    = preg_split( '/\r\n|\r|\n/', trim( (string) $csv ) );
		$header   = array_map( 'trim', str_getcsv( (string) array_shift( $lines ) ) );
		$imported = 0;
		$skipped  = 0;
		$errors   = array();
		foreach ( array_slice( $lines, 0, 5000 ) as $n => $line ) {
			if ( '' === trim( (string) $line ) ) {
				continue;
			}
			$cols = str_getcsv( (string) $line );
			if ( count( $cols ) !== count( $header ) ) {
				++$skipped;
				continue;
			}
			$row = array_combine( $header, $cols );
			foreach ( array( 'source', 'target', 'note' ) as $k ) {
				if ( isset( $row[ $k ] ) && 0 === strpos( (string) $row[ $k ], "'" ) ) {
					$row[ $k ] = substr( (string) $row[ $k ], 1 );
				}
			}
			$result = self::save( (array) $row );
			if ( is_wp_error( $result ) ) {
				++$skipped;
				if ( count( $errors ) < 20 ) {
					$errors[] = sprintf( 'Line %d: %s', $n + 2, $result->get_error_message() );
				}
			} else {
				++$imported;
			}
		}
		return array(
			'imported' => $imported,
			'skipped'  => $skipped,
			'errors'   => $errors,
		);
	}
}
