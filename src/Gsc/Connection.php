<?php
/**
 * Search Console connection: OAuth client settings, encrypted tokens and property.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Gsc;

use Advercio\SEO\Core\Logger;
use Advercio\SEO\Security\Crypto;

defined( 'ABSPATH' ) || exit;

/**
 * Stores everything in the non-autoloaded option advercio_seo_gsc. The client secret
 * and refresh token are encrypted (Security\Crypto); the access token is cached
 * encrypted in a transient. Tokens are never printed, logged or sent to the browser.
 */
class Connection {

	const OPTION        = 'advercio_seo_gsc';
	const ACCESS_CACHE  = 'advercio_seo_gsc_access';
	const PENDING       = 'advercio_seo_gsc_pending_';
	const PENDING_TTL   = 600;

	/**
	 * Stored data.
	 *
	 * @return array<string, mixed>
	 */
	public static function data() {
		$data = get_option( self::OPTION, array() );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Merge and save.
	 *
	 * @param array<string, mixed> $changes Changes (null deletes a key).
	 * @return void
	 */
	private static function save( array $changes ) {
		$data = self::data();
		foreach ( $changes as $k => $v ) {
			if ( null === $v ) {
				unset( $data[ $k ] );
			} else {
				$data[ $k ] = $v;
			}
		}
		update_option( self::OPTION, $data, false );
	}

	/**
	 * Whether the client credentials come from wp-config constants.
	 *
	 * @return bool
	 */
	public static function uses_constants() {
		return defined( 'ADVERCIO_SEO_GSC_CLIENT_ID' ) && defined( 'ADVERCIO_SEO_GSC_CLIENT_SECRET' );
	}

	/**
	 * OAuth client id.
	 *
	 * @return string
	 */
	public static function client_id() {
		if ( self::uses_constants() ) {
			return (string) constant( 'ADVERCIO_SEO_GSC_CLIENT_ID' );
		}
		$data = self::data();
		return isset( $data['client_id'] ) ? (string) $data['client_id'] : '';
	}

	/**
	 * OAuth client secret (decrypted, server-side only).
	 *
	 * @return string
	 */
	private static function client_secret() {
		if ( self::uses_constants() ) {
			return (string) constant( 'ADVERCIO_SEO_GSC_CLIENT_SECRET' );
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
		return '' !== self::client_id() && '' !== self::client_secret();
	}

	/**
	 * Save client credentials. An empty secret keeps the stored one.
	 *
	 * @param string $client_id     Client id.
	 * @param string $client_secret Client secret.
	 * @return true|\WP_Error
	 */
	public static function save_client( $client_id, $client_secret ) {
		$client_id = trim( (string) $client_id );
		if ( '' === $client_id || ! preg_match( '/^[A-Za-z0-9._\-]+\.apps\.googleusercontent\.com$/', $client_id ) ) {
			return new \WP_Error( 'advercio_seo_gsc_client', __( 'The client ID should end in .apps.googleusercontent.com.', 'advercio-seo' ) );
		}
		$changes = array( 'client_id' => $client_id );
		$secret  = trim( (string) $client_secret );
		if ( '' !== $secret ) {
			$changes['client_secret'] = Crypto::encrypt( $secret );
		} elseif ( '' === self::client_secret() ) {
			return new \WP_Error( 'advercio_seo_gsc_client', __( 'Enter the client secret.', 'advercio-seo' ) );
		}
		if ( self::client_id() !== $client_id && self::is_connected() ) {
			self::disconnect( false );
		}
		self::save( $changes );
		Logger::log( 'audit', 'gsc', 'Search Console OAuth client saved' );
		return true;
	}

	/**
	 * Redirect URI to register in Google Cloud.
	 *
	 * @return string
	 */
	public static function redirect_uri() {
		/**
		 * Filter the OAuth redirect URI (must match the one registered in Google Cloud).
		 *
		 * @param string $uri URI.
		 */
		return (string) apply_filters( 'advercio_seo_gsc_redirect_uri', admin_url( 'admin-post.php?action=advercio_seo_gsc_callback' ) );
	}

	/**
	 * Start authorization for the current user. Returns the Google URL to redirect to.
	 *
	 * @return string|\WP_Error
	 */
	public static function begin() {
		if ( ! self::is_configured() ) {
			return new \WP_Error( 'advercio_seo_gsc_client', __( 'Add the OAuth client ID and secret first.', 'advercio-seo' ) );
		}
		$state = OAuth::state();
		$pkce  = OAuth::pkce();
		set_transient(
			self::PENDING . hash( 'sha256', $state ),
			array(
				'user'     => get_current_user_id(),
				'verifier' => Crypto::encrypt( $pkce['verifier'] ),
			),
			self::PENDING_TTL
		);
		return OAuth::auth_url( self::client_id(), self::redirect_uri(), $state, $pkce['challenge'] );
	}

	/**
	 * Finish authorization: check state, exchange the code, store the refresh token.
	 *
	 * @param string $state State from Google.
	 * @param string $code  Code from Google.
	 * @return true|\WP_Error
	 */
	public static function complete( $state, $code ) {
		$key     = self::PENDING . hash( 'sha256', (string) $state );
		$pending = get_transient( $key );
		delete_transient( $key ); // Single use.
		if ( ! is_array( $pending ) || (int) $pending['user'] !== get_current_user_id() || '' === (string) $state ) {
			return new \WP_Error( 'advercio_seo_gsc_state', __( 'The connection request expired or did not start from this account. Please try again.', 'advercio-seo' ) );
		}
		$verifier = Crypto::decrypt( (string) $pending['verifier'] );
		if ( null === $verifier || '' === (string) $code ) {
			return new \WP_Error( 'advercio_seo_gsc_state', __( 'The connection request was incomplete. Please try again.', 'advercio-seo' ) );
		}
		$token = self::token_request( OAuth::code_body( self::client_id(), self::client_secret(), self::redirect_uri(), (string) $code, $verifier ), true );
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		self::save(
			array(
				'refresh_token' => Crypto::encrypt( $token['refresh_token'] ),
				'scope'         => $token['scope'],
				'status'        => 'connected',
				'connected_at'  => time(),
				'connected_by'  => get_current_user_id(),
				'last_error'    => null,
			)
		);
		self::cache_access( $token['access_token'], $token['expires_in'] );
		Logger::log( 'audit', 'gsc', 'Search Console connected' );
		return true;
	}

	/**
	 * Is there a usable refresh token?
	 *
	 * @return bool
	 */
	public static function is_connected() {
		$data = self::data();
		return ! empty( $data['refresh_token'] ) && isset( $data['status'] ) && 'connected' === $data['status'];
	}

	/**
	 * Connection needs the user to sign in again (revoked or key changed).
	 *
	 * @return bool
	 */
	public static function needs_reauth() {
		$data = self::data();
		return isset( $data['status'] ) && 'reauth' === $data['status'];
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
	 * Set the property.
	 *
	 * @param string $property Property id.
	 * @return void
	 */
	public static function set_property( $property ) {
		$changed = self::property() !== (string) $property;
		self::save( array( 'property' => (string) $property ) );
		if ( $changed ) {
			delete_option( Sync::STATE );
			Logger::log( 'audit', 'gsc', 'Search Console property selected', array( 'property' => (string) $property ) );
		}
	}

	/**
	 * Short property hash used in the data tables.
	 *
	 * @param string|null $property Property (null = current).
	 * @return string
	 */
	public static function property_hash( $property = null ) {
		return md5( null === $property ? self::property() : (string) $property );
	}

	/**
	 * Last error message, if any.
	 *
	 * @return string
	 */
	public static function last_error() {
		$data = self::data();
		return isset( $data['last_error'] ) ? (string) $data['last_error'] : '';
	}

	/**
	 * Record an error.
	 *
	 * @param string $message Message (never contains tokens).
	 * @return void
	 */
	public static function set_error( $message ) {
		self::save( array( 'last_error' => (string) $message ) );
	}

	/**
	 * Cache an access token.
	 *
	 * @param string $token   Token.
	 * @param int    $expires Seconds.
	 * @return void
	 */
	private static function cache_access( $token, $expires ) {
		set_transient( self::ACCESS_CACHE, Crypto::encrypt( $token ), max( 60, (int) $expires - 120 ) );
	}

	/**
	 * A valid access token, refreshing when needed.
	 *
	 * @param bool $force Ignore the cache.
	 * @return string|\WP_Error
	 */
	public static function access_token( $force = false ) {
		if ( ! self::is_connected() ) {
			return new \WP_Error( 'advercio_seo_gsc_not_connected', __( 'Search Console is not connected.', 'advercio-seo' ) );
		}
		if ( ! $force ) {
			$cached = get_transient( self::ACCESS_CACHE );
			$plain  = is_string( $cached ) ? Crypto::decrypt( $cached ) : null;
			if ( null !== $plain && '' !== $plain ) {
				return $plain;
			}
		}
		$data    = self::data();
		$refresh = Crypto::decrypt( (string) $data['refresh_token'] );
		if ( null === $refresh ) {
			self::save( array( 'status' => 'reauth' ) );
			self::set_error( __( 'Stored credentials can no longer be decrypted (the site keys changed). Please reconnect.', 'advercio-seo' ) );
			return new \WP_Error( 'advercio_seo_gsc_reauth', self::last_error() );
		}
		$token = self::token_request( OAuth::refresh_body( self::client_id(), self::client_secret(), $refresh ), false );
		if ( is_wp_error( $token ) ) {
			if ( in_array( $token->get_error_code(), array( 'invalid_grant', 'unauthorized_client', 'invalid_client' ), true ) ) {
				self::save( array( 'status' => 'reauth' ) );
			}
			self::set_error( $token->get_error_message() );
			return $token;
		}
		if ( '' !== $token['refresh_token'] ) {
			self::save( array( 'refresh_token' => Crypto::encrypt( $token['refresh_token'] ) ) );
		}
		self::cache_access( $token['access_token'], $token['expires_in'] );
		return $token['access_token'];
	}

	/**
	 * POST to the token endpoint.
	 *
	 * @param array<string, string> $body            Body.
	 * @param bool                  $require_refresh Require a refresh token.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function token_request( array $body, $require_refresh ) {
		$res = wp_remote_post(
			OAuth::TOKEN_URL,
			array(
				'timeout' => 20,
				'body'    => $body,
			)
		);
		if ( is_wp_error( $res ) ) {
			return new \WP_Error( 'advercio_seo_gsc_http', __( 'Could not reach Google:', 'advercio-seo' ) . ' ' . $res->get_error_message() );
		}
		$parsed = OAuth::parse_token( json_decode( (string) wp_remote_retrieve_body( $res ), true ), $require_refresh );
		if ( is_string( $parsed ) ) {
			$messages = array(
				'invalid_grant'         => __( 'Google rejected the authorization (it may have been revoked or expired). Please connect again.', 'advercio-seo' ),
				'invalid_client'        => __( 'Google rejected the OAuth client ID or secret.', 'advercio-seo' ),
				'redirect_uri_mismatch' => __( 'The redirect URI is not registered for this OAuth client in Google Cloud.', 'advercio-seo' ),
				'scope_not_granted'     => __( 'Read access to Search Console was not granted. Tick the Search Console permission on Google’s consent screen.', 'advercio-seo' ),
				'missing_refresh_token' => __( 'Google did not return a refresh token. Remove the app’s access in your Google account settings and connect again.', 'advercio-seo' ),
			);
			/* translators: %s error code */
			$fallback = sprintf( __( 'Google returned an error (%s).', 'advercio-seo' ), $parsed );
			return new \WP_Error( $parsed, isset( $messages[ $parsed ] ) ? $messages[ $parsed ] : $fallback );
		}
		return $parsed;
	}

	/**
	 * Disconnect: revoke at Google (best effort) and delete tokens.
	 *
	 * @param bool $revoke Call Google's revoke endpoint.
	 * @return void
	 */
	public static function disconnect( $revoke = true ) {
		$data = self::data();
		if ( $revoke && ! empty( $data['refresh_token'] ) ) {
			$refresh = Crypto::decrypt( (string) $data['refresh_token'] );
			if ( null !== $refresh ) {
				wp_remote_post(
					OAuth::REVOKE_URL,
					array(
						'timeout' => 10,
						'body'    => array( 'token' => $refresh ),
					)
				);
			}
		}
		delete_transient( self::ACCESS_CACHE );
		self::save(
			array(
				'refresh_token' => null,
				'status'        => null,
				'scope'         => null,
				'connected_at'  => null,
				'connected_by'  => null,
				'last_error'    => null,
			)
		);
		Logger::log( 'audit', 'gsc', 'Search Console disconnected' );
	}

	/**
	 * Remove the OAuth client too (and disconnect).
	 *
	 * @return void
	 */
	public static function forget_client() {
		self::disconnect();
		self::save(
			array(
				'client_id'     => null,
				'client_secret' => null,
			)
		);
	}
}
