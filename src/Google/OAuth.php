<?php
/**
 * Pure OAuth 2.0 helpers for Google (authorization code + PKCE). No WordPress dependency.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Google;

/**
 * Builds the authorization URL and token request bodies; validates token responses.
 */
class OAuth {

	const AUTH_URL   = 'https://accounts.google.com/o/oauth2/v2/auth';
	const TOKEN_URL  = 'https://oauth2.googleapis.com/token';
	const REVOKE_URL = 'https://oauth2.googleapis.com/revoke';
	const SCOPE      = 'https://www.googleapis.com/auth/webmasters.readonly';
	const GA4_SCOPE  = 'https://www.googleapis.com/auth/analytics.readonly';

	/**
	 * Base64url without padding.
	 *
	 * @param string $bytes Bytes.
	 * @return string
	 */
	public static function b64url( $bytes ) {
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- RFC 7636 encoding.
	}

	/**
	 * PKCE verifier + S256 challenge (RFC 7636).
	 *
	 * @return array{verifier:string, challenge:string}
	 */
	public static function pkce() {
		$verifier = self::b64url( random_bytes( 48 ) );
		return array(
			'verifier'  => $verifier,
			'challenge' => self::challenge( $verifier ),
		);
	}

	/**
	 * S256 challenge for a verifier.
	 *
	 * @param string $verifier Verifier.
	 * @return string
	 */
	public static function challenge( $verifier ) {
		return self::b64url( hash( 'sha256', (string) $verifier, true ) );
	}

	/**
	 * Random state token.
	 *
	 * @return string
	 */
	public static function state() {
		return self::b64url( random_bytes( 24 ) );
	}

	/**
	 * Authorization URL (one read-only scope, offline access for a refresh token).
	 *
	 * @param string $client_id    Client id.
	 * @param string $redirect_uri Redirect URI registered in Google Cloud.
	 * @param string $state        State.
	 * @param string $challenge    PKCE challenge.
	 * @param string $scope        Scope (default: Search Console read-only).
	 * @return string
	 */
	public static function auth_url( $client_id, $redirect_uri, $state, $challenge, $scope = self::SCOPE ) {
		return self::AUTH_URL . '?' . http_build_query(
			array(
				'client_id'              => $client_id,
				'redirect_uri'           => $redirect_uri,
				'response_type'          => 'code',
				'scope'                  => $scope,
				'access_type'            => 'offline',
				'prompt'                 => 'consent',
				'include_granted_scopes' => 'false',
				'state'                  => $state,
				'code_challenge'         => $challenge,
				'code_challenge_method'  => 'S256',
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);
	}

	/**
	 * Token request body for the authorization code.
	 *
	 * @param string $client_id     Client id.
	 * @param string $client_secret Client secret.
	 * @param string $redirect_uri  Redirect URI.
	 * @param string $code          Code.
	 * @param string $verifier      PKCE verifier.
	 * @return array<string, string>
	 */
	public static function code_body( $client_id, $client_secret, $redirect_uri, $code, $verifier ) {
		return array(
			'grant_type'    => 'authorization_code',
			'code'          => $code,
			'client_id'     => $client_id,
			'client_secret' => $client_secret,
			'redirect_uri'  => $redirect_uri,
			'code_verifier' => $verifier,
		);
	}

	/**
	 * Token request body for a refresh.
	 *
	 * @param string $client_id     Client id.
	 * @param string $client_secret Client secret.
	 * @param string $refresh_token Refresh token.
	 * @return array<string, string>
	 */
	public static function refresh_body( $client_id, $client_secret, $refresh_token ) {
		return array(
			'grant_type'    => 'refresh_token',
			'refresh_token' => $refresh_token,
			'client_id'     => $client_id,
			'client_secret' => $client_secret,
		);
	}

	/**
	 * Validate a decoded token response.
	 *
	 * @param mixed  $data            Decoded JSON.
	 * @param bool   $require_refresh Whether a refresh token must be present.
	 * @param string $required_scope  Scope that must have been granted.
	 * @return array{access_token:string, expires_in:int, refresh_token:string, scope:string}|string Error code on failure.
	 */
	public static function parse_token( $data, $require_refresh, $required_scope = self::SCOPE ) {
		if ( ! is_array( $data ) ) {
			return 'invalid_response';
		}
		if ( isset( $data['error'] ) ) {
			return (string) $data['error'];
		}
		if ( empty( $data['access_token'] ) || ! is_string( $data['access_token'] ) ) {
			return 'missing_access_token';
		}
		$scope = isset( $data['scope'] ) ? (string) $data['scope'] : $required_scope;
		if ( ! in_array( $required_scope, explode( ' ', $scope ), true ) ) {
			return 'scope_not_granted';
		}
		$refresh = isset( $data['refresh_token'] ) ? (string) $data['refresh_token'] : '';
		if ( $require_refresh && '' === $refresh ) {
			return 'missing_refresh_token';
		}
		return array(
			'access_token'  => $data['access_token'],
			'expires_in'    => isset( $data['expires_in'] ) ? max( 60, (int) $data['expires_in'] ) : 3600,
			'refresh_token' => $refresh,
			'scope'         => $scope,
		);
	}

	/**
	 * Pick the property that best matches the site URL: exact URL-prefix property first,
	 * then the domain property, then the http/https or www variant.
	 *
	 * @param string[] $properties Verified property ids (e.g. https://example.com/ or sc-domain:example.com).
	 * @param string   $home       Site home URL.
	 * @return string Empty when nothing matches.
	 */
	public static function match_property( array $properties, $home ) {
		$home  = rtrim( (string) $home, '/' ) . '/';
		$host  = strtolower( (string) parse_url( $home, PHP_URL_HOST ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- pure class.
		$bare  = preg_replace( '/^www\./', '', $host );
		$found = array(
			'exact'  => '',
			'domain' => '',
			'near'   => '',
		);
		foreach ( $properties as $p ) {
			$p = (string) $p;
			if ( strtolower( $p ) === strtolower( $home ) ) {
				$found['exact'] = $p;
			} elseif ( 0 === strpos( $p, 'sc-domain:' ) && strtolower( substr( $p, 10 ) ) === $bare ) {
				$found['domain'] = $p;
			} elseif ( '' === $found['near'] ) {
				$ph = strtolower( (string) parse_url( $p, PHP_URL_HOST ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- pure class.
				if ( '' !== $ph && preg_replace( '/^www\./', '', $ph ) === $bare ) {
					$found['near'] = $p;
				}
			}
		}
		foreach ( $found as $p ) {
			if ( '' !== $p ) {
				return $p;
			}
		}
		return '';
	}
}
