<?php
/**
 * Scheduled jobs with locking.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Core;

use Advercio\SEO\Monitor\Auditor;
use Advercio\SEO\Monitor\Issues;
use Advercio\SEO\Monitor\NotFoundMonitor;

defined( 'ABSPATH' ) || exit;

/**
 * Registers WP-Cron events. Heavy work never runs on frontend requests.
 */
class Cron extends AbstractModule {

	const DAILY = 'advercio_seo_daily';
	const AUDIT = 'advercio_seo_audit';
	const LINKS = 'advercio_seo_links';
	const GSC   = 'advercio_seo_gsc_sync';
	const GA4   = 'advercio_seo_ga4_sync';
	const AVAIL = 'advercio_seo_availability';

	/**
	 * Module id.
	 *
	 * @return string
	 */
	public function id() {
		return 'cron';
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( self::DAILY, array( $this, 'run_daily' ) );
		add_action( self::AUDIT, array( $this, 'run_audit' ) );
	}

	/**
	 * Schedule events.
	 *
	 * @return void
	 */
	public static function schedule_all() {
		if ( ! wp_next_scheduled( self::DAILY ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::DAILY );
		}
		if ( ! wp_next_scheduled( self::AUDIT ) ) {
			wp_schedule_event( time() + 2 * HOUR_IN_SECONDS, 'daily', self::AUDIT );
		}
		if ( ! wp_next_scheduled( self::LINKS ) ) {
			wp_schedule_event( time() + 10 * MINUTE_IN_SECONDS, 'hourly', self::LINKS );
		}
		if ( ! wp_next_scheduled( self::GSC ) ) {
			wp_schedule_event( time() + 20 * MINUTE_IN_SECONDS, 'hourly', self::GSC );
		}
		if ( ! wp_next_scheduled( self::GA4 ) ) {
			wp_schedule_event( time() + 30 * MINUTE_IN_SECONDS, 'hourly', self::GA4 );
		}
		if ( ! wp_next_scheduled( self::AVAIL ) ) {
			wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'hourly', self::AVAIL );
		}
	}

	/**
	 * Unschedule events.
	 *
	 * @return void
	 */
	public static function unschedule_all() {
		wp_clear_scheduled_hook( self::DAILY );
		wp_clear_scheduled_hook( self::AUDIT );
		wp_clear_scheduled_hook( self::LINKS );
		wp_clear_scheduled_hook( self::GSC );
		wp_clear_scheduled_hook( self::GA4 );
		wp_clear_scheduled_hook( self::AVAIL );
	}

	/**
	 * Daily maintenance.
	 *
	 * @return void
	 */
	public function run_daily() {
		self::with_lock(
			'daily',
			function () {
				NotFoundMonitor::prune( (int) $this->settings->get( 'log_404_retention_days', 30 ) );
				Logger::prune( 90 );
				Issues::prune_history( 365 );
			}
		);
	}

	/**
	 * Scheduled technical audit.
	 *
	 * @return void
	 */
	public function run_audit() {
		if ( ! $this->settings->get( 'audit_enabled' ) ) {
			return;
		}
		self::with_lock(
			'audit',
			function () {
				$result = ( new Auditor( $this->settings ) )->run();
				Logger::log( 'info', 'audit', 'Scheduled audit completed', $result );
			}
		);
	}

	/**
	 * Run a callback holding a lock so overlapping executions are skipped.
	 *
	 * @param string   $name     Lock name.
	 * @param callable $callback Callback.
	 * @param int      $ttl      Lock TTL seconds.
	 * @return bool Whether the callback ran.
	 */
	public static function with_lock( $name, callable $callback, $ttl = 900 ) {
		$key = 'advercio_seo_lock_' . sanitize_key( $name );
		if ( get_transient( $key ) ) {
			return false;
		}
		set_transient( $key, time(), $ttl );
		try {
			$callback();
		} catch ( \Throwable $e ) {
			Logger::log( 'error', 'cron', 'Job failed: ' . $name, array( 'error' => $e->getMessage() ) );
		} finally {
			delete_transient( $key );
		}
		return true;
	}
}
