<?php
/**
 * GA4 connection: its own Google grant (read-only Analytics scope) and the selected property.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Ga4;

use Advercio\SEO\Core\Logger;
use Advercio\SEO\Google\Grant;
use Advercio\SEO\Google\OAuth;

defined( 'ABSPATH' ) || exit;

/**
 * Uses the same Google OAuth client as Search Console but a separate authorization, so
 * GA4 can be connected or revoked on its own. Stored in the non-autoloaded option
 * advercio_seo_ga4.
 */
class Connection {

	const OPTION       = 'advercio_seo_ga4';
	const ACCESS_CACHE = 'advercio_seo_ga4_access';

	/**
	 * The grant.
	 *
	 * @return Grant
	 */
	public static function grant() {
		return new Grant( 'ga4', self::OPTION, OAuth::GA4_SCOPE, __( 'Google Analytics 4', 'advercio-seo' ) );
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
	 * Connected with a property selected?
	 *
	 * @return bool
	 */
	public static function is_ready() {
		return self::is_connected() && '' !== self::property();
	}

	/**
	 * Selected property (properties/123).
	 *
	 * @return string
	 */
	public static function property() {
		$data = self::grant()->data();
		return isset( $data['property'] ) ? (string) $data['property'] : '';
	}

	/**
	 * Display name of the selected property.
	 *
	 * @return string
	 */
	public static function property_name() {
		$data = self::grant()->data();
		return isset( $data['property_name'] ) ? (string) $data['property_name'] : self::property();
	}

	/**
	 * Select a property (a new property starts a new sync history).
	 *
	 * @param string $property Property id.
	 * @param string $name     Display name.
	 * @return void
	 */
	public static function set_property( $property, $name = '' ) {
		$changed = self::property() !== (string) $property;
		self::grant()->save(
			array(
				'property'      => (string) $property,
				'property_name' => '' !== (string) $name ? (string) $name : (string) $property,
			)
		);
		if ( $changed ) {
			delete_option( Sync::STATE );
			Logger::log( 'audit', 'ga4', 'GA4 property selected', array( 'property' => (string) $property ) );
		}
	}

	/**
	 * Property hash used in the data tables.
	 *
	 * @return string
	 */
	public static function property_hash() {
		return md5( 'ga4:' . self::property() );
	}
}
