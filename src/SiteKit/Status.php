<?php
/**
 * Pure evaluation of the Site Kit connection state for one Google service. No WordPress dependency.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\SiteKit;

/**
 * Turns facts gathered from WordPress and from Site Kit's REST routes into one state.
 * A property is never assumed to be connected because Site Kit is installed: the state
 * is only CONNECTED when Site Kit itself reports the module as connected.
 */
class Status {

	const MISSING          = 'plugin_missing';
	const INACTIVE         = 'plugin_inactive';
	const UNSUPPORTED      = 'unsupported';
	const NO_ACCESS        = 'no_access';
	const SETUP_INCOMPLETE = 'setup_incomplete';
	const MODULE_INACTIVE  = 'module_inactive';
	const NOT_CONNECTED    = 'not_connected';
	const NEEDS_REAUTH     = 'needs_reauth';
	const ERROR            = 'error';
	const CONNECTED        = 'connected';

	/**
	 * Site Kit module slugs.
	 */
	const SLUGS = array(
		'gsc' => 'search-console',
		'ga4' => 'analytics-4',
	);

	/**
	 * Evaluate.
	 *
	 * Facts:
	 * - installed (bool), active (bool), version (string)
	 * - modules: list from core/modules/data/list, or an error string (forbidden|no_route|error)
	 * - connection: core/site/data/connection, or null when the user may not read it
	 * - auth: core/user/data/authentication, or null
	 * - settings: modules/{slug}/data/settings, or null
	 *
	 * @param string               $service gsc|ga4.
	 * @param array<string, mixed> $facts   Facts.
	 * @return array{state:string, property:string, authenticated:bool|null, shareable:bool, can_fetch:bool, version:string}
	 */
	public static function evaluate( $service, array $facts ) {
		$out = array(
			'state'         => self::ERROR,
			'property'      => '',
			'authenticated' => null,
			'shareable'     => false,
			'can_fetch'     => false,
			'version'       => isset( $facts['version'] ) ? (string) $facts['version'] : '',
		);
		if ( empty( $facts['installed'] ) && empty( $facts['active'] ) ) {
			$out['state'] = self::MISSING;
			return $out;
		}
		if ( empty( $facts['active'] ) ) {
			$out['state'] = self::INACTIVE;
			return $out;
		}
		$connection = isset( $facts['connection'] ) && is_array( $facts['connection'] ) ? $facts['connection'] : null;
		if ( null !== $connection && ( empty( $connection['connected'] ) || empty( $connection['setupCompleted'] ) ) ) {
			$out['state'] = self::SETUP_INCOMPLETE;
			return $out;
		}
		$modules = isset( $facts['modules'] ) ? $facts['modules'] : 'error';
		if ( ! is_array( $modules ) ) {
			$map          = array(
				'forbidden' => self::NO_ACCESS,
				'no_route'  => self::UNSUPPORTED,
			);
			$out['state'] = isset( $map[ $modules ] ) ? $map[ $modules ] : self::ERROR;
			return $out;
		}
		$slug   = isset( self::SLUGS[ $service ] ) ? self::SLUGS[ $service ] : '';
		$module = null;
		foreach ( $modules as $m ) {
			if ( is_array( $m ) && isset( $m['slug'] ) && $slug === $m['slug'] ) {
				$module = $m;
				break;
			}
		}
		if ( null === $module ) {
			$out['state'] = self::UNSUPPORTED;
			return $out;
		}
		$out['shareable'] = ! empty( $module['shareable'] );
		$auth             = isset( $facts['auth'] ) && is_array( $facts['auth'] ) ? $facts['auth'] : null;
		if ( null !== $auth && array_key_exists( 'authenticated', $auth ) ) {
			$out['authenticated'] = (bool) $auth['authenticated'];
		}
		$settings = isset( $facts['settings'] ) && is_array( $facts['settings'] ) ? $facts['settings'] : array();
		if ( isset( $settings['propertyID'] ) && is_scalar( $settings['propertyID'] ) ) {
			$out['property'] = (string) $settings['propertyID'];
		}
		if ( empty( $module['active'] ) ) {
			$out['state'] = self::MODULE_INACTIVE;
			return $out;
		}
		if ( empty( $module['connected'] ) ) {
			$out['state'] = self::NOT_CONNECTED;
			return $out;
		}
		if ( true === $out['authenticated'] && ! empty( $auth['needsReauthentication'] ) ) {
			$out['state'] = self::NEEDS_REAUTH;
			return $out;
		}
		$out['state']     = self::CONNECTED;
		$out['can_fetch'] = true;
		return $out;
	}

	/**
	 * Map a Site Kit / REST error to a data-availability code.
	 *
	 * @param string $code   Error code.
	 * @param int    $status HTTP status.
	 * @return string forbidden|no_route|not_connected|reauth|error
	 */
	public static function error_kind( $code, $status ) {
		$code = (string) $code;
		if ( 'rest_no_route' === $code || ( 404 === (int) $status && 0 === strpos( $code, 'rest_' ) ) ) {
			return 'no_route';
		}
		if ( in_array( $code, array( 'module_not_connected', 'missing_required_setting', 'module_not_active' ), true ) ) {
			return 'not_connected';
		}
		if ( in_array( $code, array( 'unauthenticated', 'invalid_grant', 'oauth_token_expired', 'access_token_not_received' ), true ) ) {
			return 'reauth';
		}
		if ( 'rest_forbidden' === $code || 401 === (int) $status || 403 === (int) $status ) {
			return 'forbidden';
		}
		return 'error';
	}
}
