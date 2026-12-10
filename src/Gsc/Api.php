<?php
/**
 * Search Console API client (read-only).
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Gsc;

defined( 'ABSPATH' ) || exit;

/**
 * Thin wrapper around the Search Console API v3 endpoints the plugin needs.
 */
class Api {

	const BASE = 'https://www.googleapis.com/webmasters/v3/';

	/**
	 * Authenticated JSON request. Retries once with a fresh token on 401.
	 *
	 * @param string                    $method GET|POST.
	 * @param string                    $path   Path below BASE.
	 * @param array<string, mixed>|null $body   JSON body.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function request( $method, $path, $body = null ) {
		foreach ( array( false, true ) as $force ) {
			$token = Connection::access_token( $force );
			if ( is_wp_error( $token ) ) {
				return $token;
			}
			$args = array(
				'method'  => $method,
				'timeout' => 30,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Accept'        => 'application/json',
				),
			);
			if ( null !== $body ) {
				$args['headers']['Content-Type'] = 'application/json';
				$args['body']                    = wp_json_encode( $body );
			}
			$res = wp_remote_request( self::BASE . $path, $args );
			if ( is_wp_error( $res ) ) {
				return new \WP_Error( 'advercio_seo_gsc_http', __( 'Could not reach Google:', 'advercio-seo' ) . ' ' . $res->get_error_message() );
			}
			$code = (int) wp_remote_retrieve_response_code( $res );
			if ( 401 === $code && ! $force ) {
				continue;
			}
			$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
			if ( $code >= 200 && $code < 300 ) {
				return is_array( $data ) ? $data : array();
			}
			$message = is_array( $data ) && isset( $data['error']['message'] ) ? (string) $data['error']['message'] : '';
			/* translators: 1: HTTP status 2: message */
			return new \WP_Error( 'advercio_seo_gsc_api_' . $code, sprintf( __( 'Search Console API error %1$d. %2$s', 'advercio-seo' ), $code, $message ), array( 'status' => $code ) );
		}
		return new \WP_Error( 'advercio_seo_gsc_auth', __( 'Google did not accept the access token.', 'advercio-seo' ) );
	}

	/**
	 * Properties this Google account can read.
	 *
	 * @return array<int, array{site_url:string, permission:string}>|\WP_Error
	 */
	public static function sites() {
		$data = self::request( 'GET', 'sites' );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$out = array();
		foreach ( isset( $data['siteEntry'] ) && is_array( $data['siteEntry'] ) ? $data['siteEntry'] : array() as $entry ) {
			$perm = isset( $entry['permissionLevel'] ) ? (string) $entry['permissionLevel'] : '';
			if ( empty( $entry['siteUrl'] ) || 'siteUnverifiedUser' === $perm ) {
				continue;
			}
			$out[] = array(
				'site_url'   => (string) $entry['siteUrl'],
				'permission' => $perm,
			);
		}
		return $out;
	}

	/**
	 * Search Analytics query.
	 *
	 * @param string               $property Property id.
	 * @param array<string, mixed> $query    Request body (startDate, endDate, dimensions, rowLimit, startRow...).
	 * @return array<int, array{keys:string[], clicks:int, impressions:int, position:float}>|\WP_Error
	 */
	public static function search_analytics( $property, array $query ) {
		$data = self::request( 'POST', 'sites/' . rawurlencode( $property ) . '/searchAnalytics/query', array_merge( array( 'type' => 'web' ), $query ) );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$rows = array();
		foreach ( isset( $data['rows'] ) && is_array( $data['rows'] ) ? $data['rows'] : array() as $r ) {
			$rows[] = array(
				'keys'        => isset( $r['keys'] ) ? array_map( 'strval', (array) $r['keys'] ) : array(),
				'clicks'      => isset( $r['clicks'] ) ? (int) $r['clicks'] : 0,
				'impressions' => isset( $r['impressions'] ) ? (int) $r['impressions'] : 0,
				'position'    => isset( $r['position'] ) ? (float) $r['position'] : 0.0,
			);
		}
		return $rows;
	}
}
