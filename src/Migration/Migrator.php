<?php
/**
 * Migration engine: preview, batched import with a change journal, verification and rollback.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Migration;

use Advercio\SEO\Core\Installer;
use Advercio\SEO\Core\Logger;
use Advercio\SEO\Meta\Meta;
use Advercio\SEO\Redirects\Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Safety rules:
 * - The source plugin's data is only read, never changed or deleted.
 * - Existing Advercio values are kept unless "overwrite" is chosen explicitly.
 * - Every write is journalled (old + new value) so a run can be verified and rolled back.
 * - Rollback skips values edited after the migration, so later edits are never lost.
 */
class Migrator {

	const RUNS_OPTION = 'advercio_seo_migration_runs';

	/**
	 * Available sources.
	 *
	 * @return array<string, Source>
	 */
	public static function sources() {
		$sources = array(
			'yoast'    => new YoastSource(),
			'rankmath' => new RankMathSource(),
		);
		/**
		 * Filter migration sources.
		 *
		 * @param array<string, Source> $sources Sources keyed by id.
		 */
		$sources = (array) apply_filters( 'advercio_seo_migration_sources', $sources );
		return array_filter(
			$sources,
			static function ( $s ) {
				return $s instanceof Source;
			}
		);
	}

	/**
	 * Get a source by id.
	 *
	 * @param string $id Id.
	 * @return Source|null
	 */
	public static function source( $id ) {
		$sources = self::sources();
		return isset( $sources[ $id ] ) ? $sources[ $id ] : null;
	}

	/**
	 * Post ids that have any of the source's meta keys, after a cursor.
	 *
	 * @param Source $source Source.
	 * @param int    $after  Last processed id.
	 * @param int    $limit  Limit (0 = count only).
	 * @return int[]|int
	 */
	private static function candidate_posts( Source $source, $after = 0, $limit = 100 ) {
		global $wpdb;
		$keys  = $source->post_meta_keys();
		$place = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
		if ( 0 === $limit ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key IN ($place) AND meta_value <> ''", $keys ) );
		}
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ($place) AND meta_value <> '' AND post_id > %d ORDER BY post_id ASC LIMIT %d", array_merge( $keys, array( (int) $after, (int) $limit ) ) ) );
		// phpcs:enable
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Dry-run preview. Reads only.
	 *
	 * @param Source $source Source.
	 * @param int    $sample Sample size.
	 * @return array<string, mixed>
	 */
	public static function preview( Source $source, $sample = 10 ) {
		$fields   = array();
		$samples  = array();
		$conflict = 0;
		$after    = 0;
		$posts    = 0;
		$notes    = 0;
		// Walk every candidate in batches so counts are exact (reads only).
		do {
			$ids = self::candidate_posts( $source, $after, 200 );
			foreach ( $ids as $post_id ) {
				$after = $post_id;
				if ( ! get_post( $post_id ) ) {
					continue;
				}
				$res = $source->post_values( $post_id );
				if ( ! $res['values'] ) {
					continue;
				}
				++$posts;
				$notes += count( $res['notes'] );
				$has_conflict = false;
				foreach ( $res['values'] as $field => $value ) {
					if ( ! isset( $fields[ $field ] ) ) {
						$fields[ $field ] = array(
							'found'    => 0,
							'existing' => 0,
						);
					}
					++$fields[ $field ]['found'];
					if ( '' !== (string) Meta::post( $post_id, $field ) ) {
						++$fields[ $field ]['existing'];
						$has_conflict = true;
					}
				}
				if ( $has_conflict ) {
					++$conflict;
				}
				if ( count( $samples ) < $sample ) {
					$samples[] = array(
						'post_id' => $post_id,
						'title'   => get_the_title( $post_id ),
						'values'  => $res['values'],
						'notes'   => $res['notes'],
					);
				}
			}
			$fetched = count( $ids );
		} while ( 200 === $fetched );

		return array(
			'source'          => $source->id(),
			'posts'           => $posts,
			'posts_existing'  => $conflict,
			'fields'          => $fields,
			'terms'           => count( $source->term_values() ),
			'redirects'       => count( $source->redirects() ),
			'notes'           => $notes,
			'samples'         => $samples,
		);
	}

	/**
	 * All runs, newest first.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function runs() {
		$runs = get_option( self::RUNS_OPTION, array() );
		return is_array( $runs ) ? array_reverse( $runs, true ) : array();
	}

	/**
	 * One run.
	 *
	 * @param string $run_id Run id.
	 * @return array<string, mixed>|null
	 */
	public static function run( $run_id ) {
		$runs = get_option( self::RUNS_OPTION, array() );
		return is_array( $runs ) && isset( $runs[ $run_id ] ) ? $runs[ $run_id ] : null;
	}

	/**
	 * Save run state.
	 *
	 * @param string               $run_id Run id.
	 * @param array<string, mixed> $state  State.
	 * @return void
	 */
	private static function save_run( $run_id, array $state ) {
		$runs = get_option( self::RUNS_OPTION, array() );
		$runs = is_array( $runs ) ? $runs : array();
		$runs[ $run_id ] = $state;
		update_option( self::RUNS_OPTION, $runs, false );
	}

	/**
	 * Start a run.
	 *
	 * @param string               $source_id Source id.
	 * @param array<string, mixed> $options   overwrite, terms, redirects (bools).
	 * @return string|\WP_Error Run id.
	 */
	public static function start( $source_id, array $options = array() ) {
		$source = self::source( $source_id );
		if ( ! $source ) {
			return new \WP_Error( 'advercio_seo_migration_source', __( 'Unknown migration source.', 'advercio-seo' ) );
		}
		foreach ( self::runs() as $run ) {
			if ( 'running' === $run['status'] ) {
				return new \WP_Error( 'advercio_seo_migration_busy', __( 'Another migration is still running. Finish or roll it back first.', 'advercio-seo' ) );
			}
		}
		$run_id = gmdate( 'YmdHis' ) . '-' . strtolower( wp_generate_password( 6, false ) );
		self::save_run(
			$run_id,
			array(
				'source'     => $source_id,
				'status'     => 'running',
				'overwrite'  => ! empty( $options['overwrite'] ),
				'terms'      => ! isset( $options['terms'] ) || ! empty( $options['terms'] ),
				'redirects'  => ! isset( $options['redirects'] ) || ! empty( $options['redirects'] ),
				'cursor'     => 0,
				'stage'      => 'posts',
				'user_id'    => get_current_user_id(),
				'started_at' => current_time( 'mysql', true ),
				'finished_at' => '',
				'counts'     => array(
					'posts'            => 0,
					'written'          => 0,
					'skipped_existing' => 0,
					'unchanged'        => 0,
					'terms'            => 0,
					'redirects'        => 0,
					'redirects_failed' => 0,
					'notes'            => 0,
				),
			)
		);
		Logger::log(
			'audit',
			'migration',
			'Migration started',
			array(
				'run' => $run_id,
				'source' => $source_id,
				'options' => $options,
			)
		);
		return $run_id;
	}

	/**
	 * Process the next batch.
	 *
	 * @param string $run_id Run id.
	 * @param int    $batch  Posts per batch.
	 * @return array<string, mixed>|\WP_Error Run state.
	 */
	public static function step( $run_id, $batch = 100 ) {
		$state  = self::run( $run_id );
		$source = $state ? self::source( (string) $state['source'] ) : null;
		if ( ! $state || ! $source ) {
			return new \WP_Error( 'advercio_seo_migration_run', __( 'Unknown migration run.', 'advercio-seo' ) );
		}
		if ( 'running' !== $state['status'] ) {
			return $state;
		}
		$overwrite = (bool) $state['overwrite'];

		if ( 'posts' === $state['stage'] ) {
			$ids = self::candidate_posts( $source, (int) $state['cursor'], max( 1, (int) $batch ) );
			foreach ( $ids as $post_id ) {
				$state['cursor'] = $post_id;
				if ( ! get_post( $post_id ) ) {
					continue;
				}
				$res = $source->post_values( $post_id );
				if ( ! $res['values'] ) {
					continue;
				}
				++$state['counts']['posts'];
				$state['counts']['notes'] += count( $res['notes'] );
				foreach ( $res['values'] as $field => $value ) {
					$outcome = self::write( $run_id, 'post', $post_id, $field, $value, $overwrite );
					++$state['counts'][ $outcome ];
				}
			}
			if ( count( $ids ) < $batch ) {
				$state['stage']  = $state['terms'] ? 'terms' : ( $state['redirects'] ? 'redirects' : 'done' );
				$state['cursor'] = 0;
			}
		} elseif ( 'terms' === $state['stage'] ) {
			$fields = Meta::term_fields();
			foreach ( $source->term_values() as $term_id => $values ) {
				if ( ! get_term( $term_id ) ) {
					continue;
				}
				++$state['counts']['terms'];
				foreach ( $values as $field => $value ) {
					if ( isset( $fields[ $field ] ) ) {
						$outcome = self::write( $run_id, 'term', $term_id, $field, $value, $overwrite );
						++$state['counts'][ $outcome ];
					}
				}
			}
			$state['stage'] = $state['redirects'] ? 'redirects' : 'done';
		} elseif ( 'redirects' === $state['stage'] ) {
			foreach ( $source->redirects() as $rule ) {
				$rule['enabled'] = 1;
				$id              = Repository::save( $rule );
				if ( is_wp_error( $id ) ) {
					++$state['counts']['redirects_failed'];
					continue;
				}
				++$state['counts']['redirects'];
				$saved = Repository::get( (int) $id );
				self::journal( $run_id, 'redirect', (int) $id, 'redirect', null, $saved ? (string) $saved['source'] : (string) $rule['source'] );
			}
			$state['stage'] = 'done';
		}

		if ( 'done' === $state['stage'] ) {
			$state['status']      = 'completed';
			$state['finished_at'] = current_time( 'mysql', true );
			Logger::log(
				'audit',
				'migration',
				'Migration completed',
				array(
					'run' => $run_id,
					'counts' => $state['counts'],
				)
			);
		}
		self::save_run( $run_id, $state );
		return $state;
	}

	/**
	 * Run all batches until done (CLI / tests). Web requests should call step() repeatedly.
	 *
	 * @param string $run_id Run id.
	 * @param int    $batch  Batch size.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function run_all( $run_id, $batch = 100 ) {
		do {
			$state = self::step( $run_id, $batch );
		} while ( is_array( $state ) && 'running' === $state['status'] );
		return $state;
	}

	/**
	 * Write one field with journalling.
	 *
	 * @param string $run_id    Run.
	 * @param string $type      post|term.
	 * @param int    $object_id Id.
	 * @param string $field     Advercio field.
	 * @param string $value     Raw value.
	 * @param bool   $overwrite Overwrite existing values.
	 * @return string Counter key: written|skipped_existing|unchanged.
	 */
	private static function write( $run_id, $type, $object_id, $field, $value, $overwrite ) {
		$fields = 'post' === $type ? Meta::post_fields() : Meta::term_fields();
		if ( ! isset( $fields[ $field ] ) ) {
			return 'unchanged';
		}
		$value = (string) Meta::sanitize( $fields[ $field ][1], $value );
		if ( '' === $value ) {
			return 'unchanged';
		}
		$key     = Meta::PREFIX . $field;
		$exists  = 'post' === $type ? metadata_exists( 'post', $object_id, $key ) : metadata_exists( 'term', $object_id, $key );
		$current = 'post' === $type ? (string) get_post_meta( $object_id, $key, true ) : (string) get_term_meta( $object_id, $key, true );
		if ( $current === $value ) {
			return 'unchanged';
		}
		if ( '' !== $current && ! $overwrite ) {
			return 'skipped_existing';
		}
		self::journal( $run_id, $type, $object_id, $field, $exists ? $current : null, $value );
		if ( 'post' === $type ) {
			update_post_meta( $object_id, $key, wp_slash( $value ) );
		} else {
			update_term_meta( $object_id, $key, wp_slash( $value ) );
		}
		return 'written';
	}

	/**
	 * Insert a journal row.
	 *
	 * @param string      $run_id    Run.
	 * @param string      $type      Object type.
	 * @param int         $object_id Id.
	 * @param string      $field     Field.
	 * @param string|null $old_value Old value (null = did not exist).
	 * @param string|null $new_value New value.
	 * @return void
	 */
	private static function journal( $run_id, $type, $object_id, $field, $old_value, $new_value ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			Installer::table( 'migration' ),
			array(
				'run_id'      => $run_id,
				'object_type' => $type,
				'object_id'   => (int) $object_id,
				'field'       => $field,
				'old_value'   => $old_value,
				'new_value'   => $new_value,
				'created_at'  => current_time( 'mysql', true ),
			)
		);
	}

	/**
	 * Journal rows for a run.
	 *
	 * @param string $run_id Run.
	 * @return array<int, array<string, mixed>>
	 */
	public static function journal_rows( $run_id ) {
		global $wpdb;
		$table = Installer::table( 'migration' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE run_id = %s ORDER BY id ASC", $run_id ), ARRAY_A );
	}

	/**
	 * Current stored value for a journal row.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return string|null Null when the meta/redirect no longer exists.
	 */
	private static function current_value( array $row ) {
		$id = (int) $row['object_id'];
		if ( 'redirect' === $row['object_type'] ) {
			$rule = Repository::get( $id );
			return $rule ? (string) $rule['source'] : null;
		}
		$key = Meta::PREFIX . $row['field'];
		if ( ! metadata_exists( (string) $row['object_type'], $id, $key ) ) {
			return null;
		}
		return 'post' === $row['object_type'] ? (string) get_post_meta( $id, $key, true ) : (string) get_term_meta( $id, $key, true );
	}

	/**
	 * Verify a run: how many journalled writes are still in place.
	 *
	 * @param string $run_id Run.
	 * @return array{total:int, intact:int, changed:int}
	 */
	public static function verify( $run_id ) {
		$total  = 0;
		$intact = 0;
		foreach ( self::journal_rows( $run_id ) as $row ) {
			++$total;
			if ( self::current_value( $row ) === (string) $row['new_value'] ) {
				++$intact;
			}
		}
		return array(
			'total'   => $total,
			'intact'  => $intact,
			'changed' => $total - $intact,
		);
	}

	/**
	 * Roll back a run. Values edited after the migration are left alone.
	 *
	 * @param string $run_id Run.
	 * @return array{restored:int, skipped:int}|\WP_Error
	 */
	public static function rollback( $run_id ) {
		$state = self::run( $run_id );
		if ( ! $state ) {
			return new \WP_Error( 'advercio_seo_migration_run', __( 'Unknown migration run.', 'advercio-seo' ) );
		}
		if ( 'rolled_back' === $state['status'] ) {
			return new \WP_Error( 'advercio_seo_migration_rolled_back', __( 'This migration was already rolled back.', 'advercio-seo' ) );
		}
		$restored = 0;
		$skipped  = 0;
		foreach ( array_reverse( self::journal_rows( $run_id ) ) as $row ) {
			if ( self::current_value( $row ) !== (string) $row['new_value'] ) {
				++$skipped;
				continue;
			}
			$id  = (int) $row['object_id'];
			$key = Meta::PREFIX . $row['field'];
			if ( 'redirect' === $row['object_type'] ) {
				Repository::delete( $id );
			} elseif ( null === $row['old_value'] ) {
				delete_metadata( (string) $row['object_type'], $id, $key );
			} else {
				update_metadata( (string) $row['object_type'], $id, $key, wp_slash( (string) $row['old_value'] ) );
			}
			++$restored;
		}
		$state['status']         = 'rolled_back';
		$state['rolled_back_at'] = current_time( 'mysql', true );
		self::save_run( $run_id, $state );
		Logger::log(
			'audit',
			'migration',
			'Migration rolled back',
			array(
				'run'      => $run_id,
				'restored' => $restored,
				'skipped'  => $skipped,
			)
		);
		return array(
			'restored' => $restored,
			'skipped'  => $skipped,
		);
	}

	/**
	 * Full JSON backup of Advercio SEO data (post meta, term meta, redirects, settings).
	 *
	 * @return array<string, mixed>
	 */
	public static function backup() {
		global $wpdb;
		$like = $wpdb->esc_like( Meta::PREFIX ) . '%';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$post_meta = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_key LIKE %s ORDER BY post_id", $like ), ARRAY_A );
		$term_meta = $wpdb->get_results( $wpdb->prepare( "SELECT term_id, meta_key, meta_value FROM {$wpdb->termmeta} WHERE meta_key LIKE %s ORDER BY term_id", $like ), ARRAY_A );
		// phpcs:enable
		return array(
			'plugin'     => 'advercio-seo',
			'version'    => ADVERCIO_SEO_VERSION,
			'created_at' => gmdate( 'c' ),
			'site'       => home_url( '/' ),
			'settings'   => get_option( 'advercio_seo_settings', array() ),
			'post_meta'  => $post_meta,
			'term_meta'  => $term_meta,
			'redirects'  => Repository::all(),
		);
	}
}
