<?php
/**
 * Authenticated JSON requests to Google APIs.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Google;

defined( 'ABSPATH' ) || exit;

/**
 * Error codes: advercio_seo_{service}_http (network), advercio_seo_{service}_api_{status}
 * with data ['status' => status]. Retries once with a refreshed token on 401.
 */
class Http {

	/**
	 * Request.
	 *
	 * @param Grant                     $grant  Grant.
	 * @param string                    $method GET|POST.
	 * @param string                    $url    Full URL.
	 * @param array<string, mixed>|null $body   JSON body.
	 * @param string                    $label  API name for messages.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function json( Grant $grant, $method, $url, $body, $label ) {
		foreach ( array( false, true ) as $force ) {
			$token = $grant->access_token( $force );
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
			$res = wp_remote_request( $url, $args );
			if ( is_wp_error( $res ) ) {
				return new \WP_Error( 'advercio_seo_' . $grant->id . '_http', __( 'Could not reach Google:', 'advercio-seo' ) . ' ' . $res->get_error_message() );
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
			/* translators: 1: API name 2: HTTP status 3: message */
			return new \WP_Error( 'advercio_seo_' . $grant->id . '_api_' . $code, sprintf( __( '%1$s error %2$d. %3$s', 'advercio-seo' ), $label, $code, $message ), array( 'status' => $code ) );
		}
		return new \WP_Error( 'advercio_seo_' . $grant->id . '_auth', __( 'Google did not accept the access token.', 'advercio-seo' ) );
	}
}
