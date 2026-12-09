<?php
/**
 * WP-CLI commands: `wp advercio-seo <subcommand>`.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Cli;

use Advercio\SEO\Migration\Migrator;
use Advercio\SEO\Monitor\Auditor;
use Advercio\SEO\Plugin;
use Advercio\SEO\Sitemaps\Sitemaps;

defined( 'ABSPATH' ) || exit;

/**
 * Manage Advercio SEO from the command line.
 */
class Command {

	/**
	 * Preview or run a migration from another SEO plugin.
	 *
	 * ## OPTIONS
	 *
	 * <source>
	 * : Source plugin: yoast or rankmath.
	 *
	 * [--dry-run]
	 * : Only show what would be imported. Nothing is written.
	 *
	 * [--overwrite]
	 * : Replace values that already exist in Advercio SEO. Off by default.
	 *
	 * [--skip-terms]
	 * : Do not import category/tag SEO data.
	 *
	 * [--skip-redirects]
	 * : Do not import redirects.
	 *
	 * [--batch=<n>]
	 * : Posts per batch. Default 200.
	 *
	 * [--yes]
	 * : Skip the confirmation prompt.
	 *
	 * ## EXAMPLES
	 *
	 *     wp advercio-seo migrate yoast --dry-run
	 *     wp advercio-seo migrate rankmath
	 *
	 * @param string[]             $args       Positional.
	 * @param array<string, mixed> $assoc_args Flags.
	 * @return void
	 */
	public function migrate( $args, $assoc_args ) {
		$source = Migrator::source( (string) $args[0] );
		if ( ! $source ) {
			\WP_CLI::error( 'Unknown source. Use one of: ' . implode( ', ', array_keys( Migrator::sources() ) ) );
		}
		if ( ! empty( $assoc_args['dry-run'] ) ) {
			$p = Migrator::preview( $source, 5 );
			\WP_CLI::log( sprintf( 'Posts with %s data: %d (of which %d already have Advercio values)', $source->label(), $p['posts'], $p['posts_existing'] ) );
			\WP_CLI::log( sprintf( '%-22s %8s %10s', 'field', 'found', 'existing' ) );
			foreach ( $p['fields'] as $field => $c ) {
				\WP_CLI::log( sprintf( '%-22s %8d %10d', $field, $c['found'], $c['existing'] ) );
			}
			\WP_CLI::log( sprintf( 'Terms: %d, redirects: %d, conversion notes: %d', $p['terms'], $p['redirects'], $p['notes'] ) );
			\WP_CLI::success( 'Dry run complete. Nothing was written.' );
			return;
		}
		\WP_CLI::confirm( sprintf( 'Import %s data into Advercio SEO? %s data is not changed.', $source->label(), $source->label() ), $assoc_args );
		$run = Migrator::start(
			$source->id(),
			array(
				'overwrite' => ! empty( $assoc_args['overwrite'] ),
				'terms'     => empty( $assoc_args['skip-terms'] ),
				'redirects' => empty( $assoc_args['skip-redirects'] ),
			)
		);
		if ( is_wp_error( $run ) ) {
			\WP_CLI::error( $run->get_error_message() );
		}
		$state = Migrator::run_all( $run, isset( $assoc_args['batch'] ) ? max( 1, (int) $assoc_args['batch'] ) : 200 );
		if ( is_wp_error( $state ) ) {
			\WP_CLI::error( $state->get_error_message() );
		}
		foreach ( $state['counts'] as $k => $v ) {
			\WP_CLI::log( sprintf( '%-18s %d', $k, $v ) );
		}
		$verify = Migrator::verify( $run );
		\WP_CLI::success( sprintf( 'Run %s complete. Verified %d/%d journalled writes. Roll back with: wp advercio-seo rollback %s', $run, $verify['intact'], $verify['total'], $run ) );
	}

	/**
	 * Roll back a migration run. Values edited since the run are kept.
	 *
	 * ## OPTIONS
	 *
	 * <run-id>
	 * : Run id shown after migration.
	 *
	 * [--yes]
	 * : Skip the confirmation prompt.
	 *
	 * @param string[]             $args       Positional.
	 * @param array<string, mixed> $assoc_args Flags.
	 * @return void
	 */
	public function rollback( $args, $assoc_args ) {
		\WP_CLI::confirm( 'Roll back migration ' . $args[0] . '?', $assoc_args );
		$res = Migrator::rollback( (string) $args[0] );
		if ( is_wp_error( $res ) ) {
			\WP_CLI::error( $res->get_error_message() );
		}
		\WP_CLI::success( sprintf( 'Restored %d value(s); kept %d edited since the migration.', $res['restored'], $res['skipped'] ) );
	}

	/**
	 * Export a JSON backup of all Advercio SEO data.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Output file path.
	 *
	 * @param string[] $args Positional.
	 * @return void
	 */
	public function backup( $args ) {
		$json = wp_json_encode( Migrator::backup(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- CLI context.
		if ( false === file_put_contents( (string) $args[0], (string) $json ) ) {
			\WP_CLI::error( 'Could not write ' . $args[0] );
		}
		\WP_CLI::success( 'Backup written to ' . $args[0] );
	}

	/**
	 * Run the technical audit now.
	 *
	 * @return void
	 */
	public function audit() {
		$result = ( new Auditor( Plugin::instance()->settings() ) )->run();
		\WP_CLI::success( sprintf( 'Audit complete: %d open finding(s), %d resolved.', $result['issues'], $result['resolved'] ) );
	}

	/**
	 * Clear the sitemap cache.
	 *
	 * @subcommand flush-sitemaps
	 * @return void
	 */
	public function flush_sitemaps() {
		Sitemaps::invalidate();
		\WP_CLI::success( 'Sitemap cache cleared.' );
	}
}
