<?php
/**
 * The site owner's Google Cloud OAuth client, shared by Search Console and GA4.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Google;

use Advercio\SEO\Core\Logger;
use Advercio\SEO\Security\Crypto;

defined( 'ABSPATH' ) || exit;

/**
 * Client ID and secret come from wp-config.php constants or the non-autoloaded option
 * advercio_seo_google (secret encrypted). The secret is only ever read server-side.
 */
class Client {

	const OPTION = 'advercio_seo_google';

	/**
	 * Stored data.
	 *
	 * @return array<string, mixed>
	 */
	private static function data() {
		$data = get_option( self::OPTION, array() );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Whether the credentials come from wp-config.php constants.
	 *
	 * @return bool
	 */
	public static function uses_constants() {
		return defined( 'ADVERCIO_SEO_GOOGLE_CLIENT_ID' ) && defined( 'ADVERCIO_SEO_GOOGLE_CLIENT_SECRET' );
	}

	/**
	 * Client ID.
	 *
	 * @return string
	 */
	public static function id() {
		if ( self::uses_constants() ) {
			return (string) constant( 'ADVERCIO_SEO_GOOGLE_CLIENT_ID' );
		}
		$data = self::data();
		return isset( $data['client_id'] ) ? (string) $data['client_id'] : '';
	}

	/**
	 * Client secret, decrypted. Server-side use only: never print, log or send it to the browser.
	 *
	 * @return string
	 */
	public static function secret() {
		if ( self::uses_constants() ) {
			return (string) constant( 'ADVERCIO_SEO_GOOGLE_CLIENT_SECRET' );
		}
		$data = self::data();
		if ( empty( $data['client_secret'] ) ) {
			return '';
		}
		$plain = Crypto::decrypt( (string) $data['client_secret'] );
		return null === $plain ? '' : $plain;
	}

	/**
	 * Is a client configured?
	 *
	 * @return bool
	 */
	public static function is_configured() {
		return '' !== self::id() && '' !== self::secret();
	}

	/**
	 * Save credentials. An empty secret keeps the stored one. Changing the client ID
	 * disconnects every Google service, because their tokens belong to the old client.
	 *
	 * @param string $client_id     Client ID.
	 * @param string $client_secret Client secret.
	 * @return true|\WP_Error
	 */
	public static function save( $client_id, $client_secret ) {
		$client_id = trim( (string) $client_id );
		if ( '' === $client_id || ! preg_match( '/^[A-Za-z0-9._\-]+\.apps\.googleusercontent\.com$/', $client_id ) ) {
			return new \WP_Error( 'advercio_seo_google_client', __( 'The client ID should end in .apps.googleusercontent.com.', 'advercio-seo' ) );
		}
		$data   = self::data();
		$secret = trim( (string) $client_secret );
		if ( '' !== $secret ) {
			$data['client_secret'] = Crypto::encrypt( $secret );
		} elseif ( '' === self::secret() ) {
			return new \WP_Error( 'advercio_seo_google_client', __( 'Enter the client secret.', 'advercio-seo' ) );
		}
		if ( self::id() !== $client_id ) {
			foreach ( Grant::all() as $grant ) {
				if ( $grant->is_connected() ) {
					$grant->disconnect( false );
				}
			}
		}
		$data['client_id'] = $client_id;
		update_option( self::OPTION, $data, false );
		Logger::log( 'audit', 'google', 'Google OAuth client saved' );
		return true;
	}

	/**
	 * Remove the stored client (disconnecting every service first, with revocation).
	 *
	 * @return void
	 */
	public static function forget() {
		foreach ( Grant::all() as $grant ) {
			$grant->disconnect();
		}
		delete_option( self::OPTION );
		Logger::log( 'audit', 'google', 'Google OAuth client removed' );
	}

	/**
	 * Redirect URI to register in Google Cloud (one for every service).
	 *
	 * @return string
	 */
	public static function redirect_uri() {
		/**
		 * Filter the OAuth redirect URI (must match the one registered in Google Cloud).
		 *
		 * @param string $uri URI.
		 */
		return (string) apply_filters( 'advercio_seo_google_redirect_uri', admin_url( 'admin-post.php?action=advercio_seo_google_callback' ) );
	}
}
