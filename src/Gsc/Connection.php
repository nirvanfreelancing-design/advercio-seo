<?php
/**
 * Search Console connection: the shared Google grant plus the selected property.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Gsc;

use Advercio\SEO\Core\Logger;
use Advercio\SEO\Google\Grant;
use Advercio\SEO\Google\OAuth;

defined( 'ABSPATH' ) || exit;

/**
 * Static facade over a Google\Grant for the read-only Search Console scope. Tokens are
 * stored encrypted in the non-autoloaded option advercio_seo_gsc together with the
 * selected property.
 */
class Connection {

	const OPTION       = 'advercio_seo_gsc';
	const ACCESS_CACHE = 'advercio_seo_gsc_access';

	/**
	 * The grant.
	 *
	 * @return Grant
	 */
	public static function grant() {
		return new Grant( 'gsc', self::OPTION, OAuth::SCOPE, __( 'Search Console', 'advercio-seo' ) );
	}

	/**
	 * Stored data.
	 *
	 * @return array<string, mixed>
	 */
	public static function data() {
		return self::grant()->data();
	}

	/**
	 * Start authorization; returns Google's consent URL.
	 *
	 * @return string|\WP_Error
	 */
	public static function begin() {
		return self::grant()->begin();
	}

	/**
	 * Finish authorization.
	 *
	 * @param string $state State.
	 * @param string $code  Code.
	 * @return true|\WP_Error
	 */
	public static function complete( $state, $code ) {
		return self::grant()->complete( $state, $code );
	}

	/**
	 * Connected?
	 *
	 * @return bool
	 */
	public static function is_connected() {
		return self::grant()->is_connected();
	}

	/**
	 * Needs the user to connect again?
	 *
	 * @return bool
	 */
	public static function needs_reauth() {
		return self::grant()->needs_reauth();
	}

	/**
	 * Access token.
	 *
	 * @param bool $force Ignore the cache.
	 * @return string|\WP_Error
	 */
	public static function access_token( $force = false ) {
		return self::grant()->access_token( $force );
	}

	/**
	 * Last error.
	 *
	 * @return string
	 */
	public static function last_error() {
		return self::grant()->last_error();
	}

	/**
	 * Record an error.
	 *
	 * @param string $message Message.
	 * @return void
	 */
	public static function set_error( $message ) {
		self::grant()->set_error( $message );
	}

	/**
	 * Disconnect (revoke at Google by default).
	 *
	 * @param bool $revoke Revoke.
	 * @return void
	 */
	public static function disconnect( $revoke = true ) {
		self::grant()->disconnect( $revoke );
	}

	/**
	 * Selected property id.
	 *
	 * @return string
	 */
	public static function property() {
		$data = self::data();
		return isset( $data['property'] ) ? (string) $data['property'] : '';
	}

	/**
	 * Set the property (a new property starts a new sync history).
	 *
	 * @param string $property Property id.
	 * @return void
	 */
	public static function set_property( $property ) {
		$changed = self::property() !== (string) $property;
		self::grant()->save( array( 'property' => (string) $property ) );
		if ( $changed ) {
			delete_option( Sync::STATE );
			Logger::log( 'audit', 'gsc', 'Search Console property selected', array( 'property' => (string) $property ) );
		}
	}

	/**
	 * Property hash used in the data tables.
	 *
	 * @param string|null $property Property (null = current).
	 * @return string
	 */
	public static function property_hash( $property = null ) {
		return md5( null === $property ? self::property() : (string) $property );
	}
}
