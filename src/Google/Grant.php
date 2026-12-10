<?php
/**
 * One read-only Google authorization (a refresh token for one scope).
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Google;

use Advercio\SEO\Core\Logger;
use Advercio\SEO\Security\Crypto;

defined( 'ABSPATH' ) || exit;

/**
 * Search Console and GA4 each hold their own grant, so either can be connected or
 * revoked on its own. Data lives in a non-autoloaded option; the refresh token is
 * encrypted and the access token is cached encrypted in a transient. The authorization
 * request uses PKCE and a random state that is single-use, bound to the user and
 * expires after 10 minutes.
 */
class Grant {

	const PENDING_TTL = 600;

	/**
	 * Service id (gsc|ga4).
	 *
	 * @var string
	 */
	public $id;

	/**
	 * Option name.
	 *
	 * @var string
	 */
	private $option;

	/**
	 * Read-only scope.
	 *
	 * @var string
	 */
	private $scope;

	/**
	 * Human label (for messages).
	 *
	 * @var string
	 */
	private $label;

	/**
	 * Constructor.
	 *
	 * @param string $id     Service id.
	 * @param string $option Option name.
	 * @param string $scope  Scope.
	 * @param string $label  Label.
	 */
	public function __construct( $id, $option, $scope, $label ) {
		$this->id     = (string) $id;
		$this->option = (string) $option;
		$this->scope  = (string) $scope;
		$this->label  = (string) $label;
	}

	/**
	 * Every grant the plugin knows.
	 *
	 * @return Grant[]
	 */
	public static function all() {
		return array( \Advercio\SEO\Gsc\Connection::grant(), \Advercio\SEO\Ga4\Connection::grant() );
	}

	/**
	 * Option holding this grant's data.
	 *
	 * @return string
	 */
	public function option_name() {
		return $this->option;
	}

	/**
	 * Transient holding the cached access token.
	 *
	 * @return string
	 */
	public function access_cache() {
		return 'advercio_seo_' . $this->id . '_access';
	}

	/**
	 * Transient key for a pending authorization.
	 *
	 * @param string $state State.
	 * @return string
	 */
	private function pending_key( $state ) {
		return 'advercio_seo_' . $this->id . '_pending_' . hash( 'sha256', (string) $state );
	}

	/**
	 * Stored data.
	 *
	 * @return array<string, mixed>
	 */
	public function data() {
		$data = get_option( $this->option, array() );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Merge and save (null deletes a key).
	 *
	 * @param array<string, mixed> $changes Changes.
	 * @return void
	 */
	public function save( array $changes ) {
		$data = $this->data();
		foreach ( $changes as $k => $v ) {
			if ( null === $v ) {
				unset( $data[ $k ] );
			} else {
				$data[ $k ] = $v;
			}
		}
		update_option( $this->option, $data, false );
	}

	/**
	 * Start authorization for the current user. Returns Google's consent URL.
	 *
	 * @return string|\WP_Error
	 */
	public function begin() {
		if ( ! Client::is_enabled() ) {
			return new \WP_Error( 'advercio_seo_google_client', __( 'The direct Google connection is not available yet. Use Site Kit or CSV import.', 'advercio-seo' ) );
		}
		$state = OAuth::state();
		$pkce  = OAuth::pkce();
		set_transient(
			$this->pending_key( $state ),
			array(
				'user'     => get_current_user_id(),
				'verifier' => Crypto::encrypt( $pkce['verifier'] ),
			),
			self::PENDING_TTL
		);
		return OAuth::auth_url( Client::id(), Client::redirect_uri(), $state, $pkce['challenge'], $this->scope );
	}

	/**
	 * Whether this grant started the authorization with this state.
	 *
	 * @param string $state State.
	 * @return bool
	 */
	public function has_pending( $state ) {
		return '' !== (string) $state && false !== get_transient( $this->pending_key( $state ) );
	}

	/**
	 * Finish authorization: check the state, exchange the code, store the refresh token.
	 * An empty code only consumes the state (for example after the user cancelled).
	 *
	 * @param string $state State.
	 * @param string $code  Code.
	 * @return true|\WP_Error
	 */
	public function complete( $state, $code ) {
		$key     = $this->pending_key( $state );
		$pending = get_transient( $key );
		delete_transient( $key ); // Single use.
		if ( ! is_array( $pending ) || (int) $pending['user'] !== get_current_user_id() || '' === (string) $state ) {
			return new \WP_Error( 'advercio_seo_google_state', __( 'The connection request expired or did not start from this account. Please try again.', 'advercio-seo' ) );
		}
		$verifier = Crypto::decrypt( (string) $pending['verifier'] );
		if ( null === $verifier || '' === (string) $code ) {
			return new \WP_Error( 'advercio_seo_google_state', __( 'The connection request was incomplete. Please try again.', 'advercio-seo' ) );
		}
		$token = $this->token_request( OAuth::code_body( Client::id(), Client::secret(), Client::redirect_uri(), (string) $code, $verifier ), true );
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$this->save(
			array(
				'refresh_token' => Crypto::encrypt( $token['refresh_token'] ),
				'scope'         => $token['scope'],
				'status'        => 'connected',
				'connected_at'  => time(),
				'connected_by'  => get_current_user_id(),
				'last_error'    => null,
			)
		);
		$this->cache_access( $token['access_token'], $token['expires_in'] );
		Logger::log( 'audit', $this->id, $this->label . ' connected' );
		return true;
	}

	/**
	 * Is there a usable refresh token?
	 *
	 * @return bool
	 */
	public function is_connected() {
		$data = $this->data();
		return ! empty( $data['refresh_token'] ) && isset( $data['status'] ) && 'connected' === $data['status'];
	}

	/**
	 * Does the user need to sign in again (revoked, or the site keys changed)?
	 *
	 * @return bool
	 */
	public function needs_reauth() {
		$data = $this->data();
		return isset( $data['status'] ) && 'reauth' === $data['status'];
	}

	/**
	 * Last error message.
	 *
	 * @return string
	 */
	public function last_error() {
		$data = $this->data();
		return isset( $data['last_error'] ) ? (string) $data['last_error'] : '';
	}

	/**
	 * Record an error (never contains tokens).
	 *
	 * @param string $message Message.
	 * @return void
	 */
	public function set_error( $message ) {
		$this->save( array( 'last_error' => '' === (string) $message ? null : (string) $message ) );
	}

	/**
	 * Cache an access token.
	 *
	 * @param string $token   Token.
	 * @param int    $expires Seconds.
	 * @return void
	 */
	private function cache_access( $token, $expires ) {
		set_transient( $this->access_cache(), Crypto::encrypt( $token ), max( 60, (int) $expires - 120 ) );
	}

	/**
	 * A valid access token, refreshing when needed.
	 *
	 * @param bool $force Ignore the cache.
	 * @return string|\WP_Error
	 */
	public function access_token( $force = false ) {
		if ( ! $this->is_connected() ) {
			/* translators: %s service name */
			return new \WP_Error( 'advercio_seo_' . $this->id . '_not_connected', sprintf( __( '%s is not connected.', 'advercio-seo' ), $this->label ) );
		}
		if ( ! $force ) {
			$cached = get_transient( $this->access_cache() );
			$plain  = is_string( $cached ) ? Crypto::decrypt( $cached ) : null;
			if ( null !== $plain && '' !== $plain ) {
				return $plain;
			}
		}
		$data    = $this->data();
		$refresh = Crypto::decrypt( (string) $data['refresh_token'] );
		if ( null === $refresh ) {
			$this->save( array( 'status' => 'reauth' ) );
			$this->set_error( __( 'Stored credentials can no longer be decrypted (the site keys changed). Please reconnect.', 'advercio-seo' ) );
			return new \WP_Error( 'advercio_seo_' . $this->id . '_reauth', $this->last_error() );
		}
		$token = $this->token_request( OAuth::refresh_body( Client::id(), Client::secret(), $refresh ), false );
		if ( is_wp_error( $token ) ) {
			if ( in_array( $token->get_error_code(), array( 'invalid_grant', 'unauthorized_client', 'invalid_client' ), true ) ) {
				$this->save( array( 'status' => 'reauth' ) );
			}
			$this->set_error( $token->get_error_message() );
			return $token;
		}
		if ( '' !== $token['refresh_token'] ) {
			$this->save( array( 'refresh_token' => Crypto::encrypt( $token['refresh_token'] ) ) );
		}
		$this->cache_access( $token['access_token'], $token['expires_in'] );
		return $token['access_token'];
	}

	/**
	 * POST to the token endpoint.
	 *
	 * @param array<string, string> $body            Body.
	 * @param bool                  $require_refresh Require a refresh token.
	 * @return array{access_token:string, expires_in:int, refresh_token:string, scope:string}|\WP_Error
	 */
	private function token_request( array $body, $require_refresh ) {
		$res = wp_remote_post(
			OAuth::TOKEN_URL,
			array(
				'timeout' => 20,
				'body'    => $body,
			)
		);
		if ( is_wp_error( $res ) ) {
			return new \WP_Error( 'advercio_seo_' . $this->id . '_http', __( 'Could not reach Google:', 'advercio-seo' ) . ' ' . $res->get_error_message() );
		}
		$parsed = OAuth::parse_token( json_decode( (string) wp_remote_retrieve_body( $res ), true ), $require_refresh, $this->scope );
		if ( is_string( $parsed ) ) {
			$messages = array(
				'invalid_grant'         => __( 'Google rejected the authorization (it may have been revoked or expired). Please connect again.', 'advercio-seo' ),
				'invalid_client'        => __( 'Google rejected the OAuth client ID or secret.', 'advercio-seo' ),
				'redirect_uri_mismatch' => __( 'The redirect URI is not registered for this OAuth client in Google Cloud.', 'advercio-seo' ),
				/* translators: %s service name */
				'scope_not_granted'     => sprintf( __( 'Read access to %s was not granted. Tick the permission on Google’s consent screen.', 'advercio-seo' ), $this->label ),
				'missing_refresh_token' => __( 'Google did not return a refresh token. Remove the app’s access in your Google account settings and connect again.', 'advercio-seo' ),
			);
			/* translators: %s error code */
			$fallback = sprintf( __( 'Google returned an error (%s).', 'advercio-seo' ), $parsed );
			return new \WP_Error( $parsed, isset( $messages[ $parsed ] ) ? $messages[ $parsed ] : $fallback );
		}
		return $parsed;
	}

	/**
	 * Disconnect: revoke at Google (best effort) and delete the tokens. Keeps the
	 * selected property so reconnecting continues the same history.
	 *
	 * @param bool $revoke Call Google's revoke endpoint.
	 * @return void
	 */
	public function disconnect( $revoke = true ) {
		$data = $this->data();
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
		delete_transient( $this->access_cache() );
		$this->save(
			array(
				'refresh_token' => null,
				'status'        => null,
				'scope'         => null,
				'connected_at'  => null,
				'connected_by'  => null,
				'last_error'    => null,
			)
		);
		Logger::log( 'audit', $this->id, $this->label . ' disconnected' );
	}
}
