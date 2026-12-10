<?php
/**
 * Direct Google OAuth client (future Advercio-managed connection). Disabled by default.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Google;

use Advercio\SEO\Core\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Advercio SEO no longer asks site owners to create a Google Cloud project or paste an
 * OAuth client into the settings screen. Google data comes from Site Kit or CSV imports.
 *
 * The direct OAuth code (Grant, OAuth, Http, the Gsc/Ga4 sync classes) is kept as a
 * self-contained module for a future centrally managed Advercio OAuth application. It
 * stays switched off until all of these hold:
 *
 * - ADVERCIO_SEO_DIRECT_OAUTH is defined as true (or the advercio_seo_direct_oauth_enabled
 *   filter returns true), and
 * - a client is configured server-side: ADVERCIO_SEO_GOOGLE_CLIENT_ID and
 *   ADVERCIO_SEO_GOOGLE_CLIENT_SECRET in wp-config.php, or the
 *   advercio_seo_direct_oauth_client filter.
 *
 * The secret is only read server-side and never printed, logged or sent to the browser.
 * Tokens are encrypted and stay on this site; nothing is sent to Advercio.
 */
class Client {

	/**
	 * Option used by v0.2.0 for a client pasted into the settings screen. Only read to
	 * detect and delete that legacy configuration.
	 */
	const OPTION = 'advercio_seo_google';

	/**
	 * Configured client.
	 *
	 * @return array{id:string, secret:string}
	 */
	private static function config() {
		$client = array(
			'id'     => defined( 'ADVERCIO_SEO_GOOGLE_CLIENT_ID' ) ? (string) constant( 'ADVERCIO_SEO_GOOGLE_CLIENT_ID' ) : '',
			'secret' => defined( 'ADVERCIO_SEO_GOOGLE_CLIENT_SECRET' ) ? (string) constant( 'ADVERCIO_SEO_GOOGLE_CLIENT_SECRET' ) : '',
		);
		/**
		 * Provide the OAuth client for the direct Google connection (server-side only).
		 *
		 * @param array{id:string, secret:string} $client Client.
		 */
		$client = (array) apply_filters( 'advercio_seo_direct_oauth_client', $client );
		return array(
			'id'     => isset( $client['id'] ) ? (string) $client['id'] : '',
			'secret' => isset( $client['secret'] ) ? (string) $client['secret'] : '',
		);
	}

	/**
	 * Is the direct Google connection switched on and configured?
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		$on = defined( 'ADVERCIO_SEO_DIRECT_OAUTH' ) && true === constant( 'ADVERCIO_SEO_DIRECT_OAUTH' );
		/**
		 * Switch the direct Google OAuth connection on. Off by default until Advercio's
		 * own OAuth application is production-ready.
		 *
		 * @param bool $on Enabled.
		 */
		return (bool) apply_filters( 'advercio_seo_direct_oauth_enabled', $on ) && self::is_configured();
	}

	/**
	 * Client ID.
	 *
	 * @return string
	 */
	public static function id() {
		return self::config()['id'];
	}

	/**
	 * Client secret. Server-side use only: never print, log or send it to the browser.
	 *
	 * @return string
	 */
	public static function secret() {
		return self::config()['secret'];
	}

	/**
	 * Is a client configured?
	 *
	 * @return bool
	 */
	public static function is_configured() {
		$c = self::config();
		return '' !== $c['id'] && '' !== $c['secret'];
	}

	/**
	 * Does this site still hold a v0.2.0 direct connection (client option, tokens or synced data)?
	 *
	 * @return bool
	 */
	public static function has_legacy() {
		if ( false !== get_option( self::OPTION, false ) ) {
			return true;
		}
		foreach ( Grant::all() as $grant ) {
			if ( $grant->data() ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Remove the legacy configuration: revoke and delete every grant's tokens, then the
	 * stored client option. Revocation needs only the token, not the client.
	 *
	 * @return void
	 */
	public static function forget() {
		foreach ( Grant::all() as $grant ) {
			$grant->disconnect();
			delete_option( $grant->option_name() );
		}
		delete_option( self::OPTION );
		Logger::log( 'audit', 'google', 'Direct Google connection removed' );
	}

	/**
	 * Redirect URI for the direct connection.
	 *
	 * @return string
	 */
	public static function redirect_uri() {
		/**
		 * Filter the OAuth redirect URI (must match the one registered for the client).
		 *
		 * @param string $uri URI.
		 */
		return (string) apply_filters( 'advercio_seo_google_redirect_uri', admin_url( 'admin-post.php?action=advercio_seo_google_callback' ) );
	}
}
