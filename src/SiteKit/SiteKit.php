<?php
/**
 * Read-only bridge to Google Site Kit.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\SiteKit;

defined( 'ABSPATH' ) || exit;

/**
 * Site Kit (https://wordpress.org/plugins/google-site-kit/) documents no PHP or data API
 * for other plugins; its only documented third-party integration is Sign in with Google.
 * Its dashboard reads Google data through REST routes registered under
 * google-site-kit/v1. This class calls those same routes internally with
 * rest_do_request(), as the signed-in WordPress user, so Site Kit applies its own
 * permission checks, authentication and dashboard-sharing rules to every request.
 *
 * Constraints (verified against Site Kit 1.194.0 source):
 * - The routes are not a documented public contract and may change. Missing routes are
 *   reported as "unsupported" and the UI falls back to CSV import.
 * - Advercio never reads Site Kit options, database rows or OAuth tokens, and never
 *   creates a second Google connection.
 * - Data is fetched on demand for the current user and cached per user, so a user only
 *   ever sees figures Site Kit allowed that user to see. There is no background sync:
 *   WP-Cron has no signed-in user.
 * - Shared (view-only) Site Kit users may only request allow-listed GA4 metrics and
 *   dimensions; every metric used here is on that list.
 */
class SiteKit {

	const PLUGIN_FILE = 'google-site-kit/google-site-kit.php';
	const NS          = '/google-site-kit/v1/';
	const CACHE_TTL   = HOUR_IN_SECONDS;
	const CACHE_INDEX = 'advercio_seo_sitekit_keys_';

	/**
	 * Per-request status cache.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static $status = array();

	/**
	 * Per-request facts cache, keyed by user id.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private static $facts = array();

	/**
	 * Installed / active / version, from WordPress itself (documented APIs only).
	 *
	 * @return array{installed:bool, active:bool, version:string}
	 */
	public static function environment() {
		$active  = defined( 'GOOGLESITEKIT_VERSION' );
		$env     = array(
			'installed' => $active || ( defined( 'WP_PLUGIN_DIR' ) && file_exists( WP_PLUGIN_DIR . '/' . self::PLUGIN_FILE ) ),
			'active'    => $active,
			'version'   => $active ? (string) constant( 'GOOGLESITEKIT_VERSION' ) : '',
		);
		/**
		 * Filter what Advercio knows about the Site Kit plugin (tests, unusual installs).
		 *
		 * @param array{installed:bool, active:bool, version:string} $env Environment.
		 */
		$env = (array) apply_filters( 'advercio_seo_sitekit_environment', $env );
		return array(
			'installed' => ! empty( $env['installed'] ),
			'active'    => ! empty( $env['active'] ),
			'version'   => isset( $env['version'] ) ? (string) $env['version'] : '',
		);
	}

	/**
	 * GET a Site Kit route as the current user.
	 *
	 * @param string               $route  Route below google-site-kit/v1/.
	 * @param array<string, mixed> $params Query parameters.
	 * @return array<mixed>|\WP_Error Decoded data; errors carry data ['status' => int, 'kind' => string].
	 */
	public static function get( $route, array $params = array() ) {
		if ( ! self::environment()['active'] ) {
			return new \WP_Error( 'advercio_seo_sitekit_inactive', __( 'Site Kit is not active.', 'advercio-seo' ), array( 'kind' => 'inactive' ) );
		}
		$request = new \WP_REST_Request( 'GET', self::NS . ltrim( (string) $route, '/' ) );
		$request->set_query_params( $params );
		$response = rest_do_request( $request );
		if ( $response->is_error() ) {
			$error  = $response->as_error();
			$data   = $error->get_error_data();
			$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : (int) $response->get_status();
			return new \WP_Error(
				(string) $error->get_error_code(),
				(string) $error->get_error_message(),
				array(
					'status' => $status,
					'kind'   => Status::error_kind( (string) $error->get_error_code(), $status ),
				)
			);
		}
		// Encode and decode exactly as the REST server does for Site Kit's own JavaScript.
		$decoded = json_decode( (string) wp_json_encode( $response->get_data() ), true );
		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * Facts for Status::evaluate(), gathered once per request and user.
	 *
	 * @return array<string, mixed>
	 */
	public static function facts() {
		$user = get_current_user_id();
		if ( isset( self::$facts[ $user ] ) ) {
			return self::$facts[ $user ];
		}
		$facts = self::environment();
		if ( $facts['active'] ) {
			$modules          = self::get( 'core/modules/data/list' );
			$facts['modules'] = is_wp_error( $modules ) ? self::kind( $modules ) : $modules;
			$connection       = self::get( 'core/site/data/connection' );
			// Only Site Kit admins may read this route; null means "not visible to this user".
			$facts['connection'] = is_wp_error( $connection ) ? null : $connection;
			$auth                = self::get( 'core/user/data/authentication' );
			$facts['auth']       = is_wp_error( $auth ) ? null : $auth;
			foreach ( Status::SLUGS as $service => $slug ) {
				$settings                      = self::get( 'modules/' . $slug . '/data/settings' );
				$facts[ 'settings_' . $service ] = is_wp_error( $settings ) ? null : $settings;
			}
		}
		self::$facts[ $user ] = $facts;
		return $facts;
	}

	/**
	 * Connection state for a service.
	 *
	 * @param string $service gsc|ga4.
	 * @return array{state:string, property:string, authenticated:bool|null, shareable:bool, can_fetch:bool, version:string}
	 */
	public static function status( $service ) {
		$key = get_current_user_id() . ':' . $service;
		if ( ! isset( self::$status[ $key ] ) ) {
			$facts                = self::facts();
			$facts['settings']    = isset( $facts[ 'settings_' . $service ] ) ? $facts[ 'settings_' . $service ] : null;
			self::$status[ $key ] = Status::evaluate( $service, $facts );
		}
		return self::$status[ $key ];
	}

	/**
	 * Is live data available for a service (Site Kit reports it connected)?
	 *
	 * @param string $service gsc|ga4.
	 * @return bool
	 */
	public static function ready( $service ) {
		return self::status( $service )['can_fetch'];
	}

	/**
	 * Forget per-request caches (tests, after a refresh).
	 *
	 * @return void
	 */
	public static function flush() {
		self::$status = array();
		self::$facts  = array();
	}

	/**
	 * Error kind of a WP_Error from get().
	 *
	 * @param \WP_Error $error Error.
	 * @return string
	 */
	public static function kind( \WP_Error $error ) {
		$data = $error->get_error_data();
		return is_array( $data ) && isset( $data['kind'] ) ? (string) $data['kind'] : 'error';
	}

	/**
	 * Cached GET for data routes (per user; only successful responses are cached).
	 *
	 * @param string               $route  Route.
	 * @param array<string, mixed> $params Params.
	 * @return array<mixed>|\WP_Error
	 */
	private static function cached( $route, array $params ) {
		$user = get_current_user_id();
		$key  = 'advercio_seo_sk_' . md5( $user . '|' . $route . '|' . wp_json_encode( $params ) );
		$hit  = get_transient( $key );
		if ( is_array( $hit ) ) {
			return $hit;
		}
		$data = self::get( $route, $params );
		if ( ! is_wp_error( $data ) ) {
			/**
			 * Seconds to cache Site Kit data per user.
			 *
			 * @param int $ttl TTL.
			 */
			set_transient( $key, $data, (int) apply_filters( 'advercio_seo_sitekit_cache_ttl', self::CACHE_TTL ) );
			$index   = get_transient( self::CACHE_INDEX . $user );
			$index   = is_array( $index ) ? $index : array();
			$index[] = $key;
			set_transient( self::CACHE_INDEX . $user, array_slice( array_unique( $index ), -200 ), DAY_IN_SECONDS );
		}
		return $data;
	}

	/**
	 * Delete the current user's cached Site Kit data.
	 *
	 * @return void
	 */
	public static function clear_cache() {
		$user  = get_current_user_id();
		$index = get_transient( self::CACHE_INDEX . $user );
		foreach ( is_array( $index ) ? $index : array() as $key ) {
			delete_transient( (string) $key );
		}
		delete_transient( self::CACHE_INDEX . $user );
		self::flush();
	}

	/**
	 * Search Console totals for a period (optionally one URL).
	 *
	 * @param string $start Y-m-d.
	 * @param string $end   Y-m-d.
	 * @param string $url   Page URL ('' = site).
	 * @return array{clicks:int, impressions:int, ctr:float, position:float}|\WP_Error
	 */
	public static function gsc_totals( $start, $end, $url = '' ) {
		$data = self::cached( 'modules/search-console/data/searchanalytics', Parse::gsc_params( $start, $end, array(), 1, $url ) );
		return is_wp_error( $data ) ? $data : Parse::gsc_totals( Parse::gsc_rows( $data ) );
	}

	/**
	 * Search Console rows by one dimension.
	 *
	 * @param string $dimension page|query|date.
	 * @param string $start     Y-m-d.
	 * @param string $end       Y-m-d.
	 * @param int    $limit     Row limit.
	 * @param string $url       Page URL ('' = site).
	 * @return array<int, array{keys:string[], clicks:int, impressions:int, ctr:float, position:float}>|\WP_Error
	 */
	public static function gsc_rows( $dimension, $start, $end, $limit = 10, $url = '' ) {
		$dimension = in_array( $dimension, array( 'page', 'query', 'date' ), true ) ? $dimension : 'page';
		$data      = self::cached( 'modules/search-console/data/searchanalytics', Parse::gsc_params( $start, $end, array( $dimension ), $limit, $url ) );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$rows = Parse::gsc_rows( $data );
		if ( 'date' !== $dimension ) {
			usort(
				$rows,
				static function ( $a, $b ) {
					$c = $b['clicks'] <=> $a['clicks'];
					return 0 !== $c ? $c : $b['impressions'] <=> $a['impressions'];
				}
			);
		}
		return $rows;
	}

	/**
	 * GA4 report through Site Kit. When Site Kit rejects the keyEvents metric (older Site
	 * Kit versions), retries without it and reports key events as unavailable.
	 *
	 * @param string   $start      Y-m-d.
	 * @param string   $end        Y-m-d.
	 * @param string[] $dimensions Dimensions.
	 * @param int      $limit      Limit.
	 * @param string   $landing    Landing page path filter.
	 * @return array<int, array{keys:string[], metrics:array<string, float>}>|\WP_Error
	 */
	private static function ga4_report( $start, $end, array $dimensions, $limit, $landing ) {
		$metrics = Parse::GA4_METRICS;
		$data    = self::cached( 'modules/analytics-4/data/report', Parse::ga4_params( $start, $end, $metrics, $dimensions, $limit, $landing ) );
		if ( is_wp_error( $data ) && 'invalid_analytics_4_report_metrics' === $data->get_error_code() ) {
			$metrics = array_values( array_diff( $metrics, array( 'keyEvents' ) ) );
			$data    = self::cached( 'modules/analytics-4/data/report', Parse::ga4_params( $start, $end, $metrics, $dimensions, $limit, $landing ) );
		}
		return is_wp_error( $data ) ? $data : Parse::ga4_rows( $data );
	}

	/**
	 * GA4 Organic Search totals for a period (optionally sessions that started on one path).
	 *
	 * @param string $start   Y-m-d.
	 * @param string $end     Y-m-d.
	 * @param string $landing Landing page path ('' = site).
	 * @return array{sessions:int, engaged_sessions:int|null, engagement_rate:float|null, key_events:float|null, avg_session_duration:float|null}|\WP_Error
	 */
	public static function ga4_totals( $start, $end, $landing = '' ) {
		$rows = self::ga4_report( $start, $end, array(), 0, $landing );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		return Parse::ga4_metrics( $rows ? $rows[0] : null );
	}

	/**
	 * GA4 Organic Search landing pages.
	 *
	 * @param string $start Y-m-d.
	 * @param string $end   Y-m-d.
	 * @param int    $limit Limit.
	 * @return array<int, array<string, mixed>>|\WP_Error Rows: key plus ga4_metrics() fields.
	 */
	public static function ga4_pages( $start, $end, $limit = 10 ) {
		$rows = self::ga4_report( $start, $end, array( 'landingPage' ), $limit, '' );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$out = array();
		foreach ( $rows as $r ) {
			$out[] = array_merge( array( 'key' => isset( $r['keys'][0] ) ? $r['keys'][0] : '' ), Parse::ga4_metrics( $r ) );
		}
		return $out;
	}

	/**
	 * Reporting window ending yesterday (site time zone is irrelevant: Google reports by
	 * the property's own time zone).
	 *
	 * @param int      $days Days.
	 * @param int|null $now  Timestamp.
	 * @return array{start:string, end:string, prev_start:string, prev_end:string}
	 */
	public static function window( $days, $now = null ) {
		$now = null === $now ? time() : (int) $now;
		return \Advercio\SEO\Gsc\Metrics::ranges( gmdate( 'Y-m-d', $now - DAY_IN_SECONDS ), $days );
	}
}
