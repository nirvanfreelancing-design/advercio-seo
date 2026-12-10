<?php
/**
 * GA4 Admin and Data API client (read-only).
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Ga4;

use Advercio\SEO\Google\Http;

defined( 'ABSPATH' ) || exit;

/**
 * Lists the properties the account can read and runs reports.
 */
class Api {

	const ADMIN = 'https://analyticsadmin.googleapis.com/v1beta/';
	const DATA  = 'https://analyticsdata.googleapis.com/v1beta/';

	/**
	 * Properties the connected account can read (up to 1,000).
	 *
	 * @return array<int, array{id:string, name:string, account:string}>|\WP_Error
	 */
	public static function properties() {
		$out   = array();
		$token = '';
		for ( $page = 0; $page < 5; $page++ ) {
			$url  = self::ADMIN . 'accountSummaries?pageSize=200' . ( '' !== $token ? '&pageToken=' . rawurlencode( $token ) : '' );
			$data = Http::json( Connection::grant(), 'GET', $url, null, __( 'Google Analytics Admin API', 'advercio-seo' ) );
			if ( is_wp_error( $data ) ) {
				return $data;
			}
			$out   = array_merge( $out, Report::properties( $data ) );
			$token = isset( $data['nextPageToken'] ) ? (string) $data['nextPageToken'] : '';
			if ( '' === $token ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Run a report (runReport).
	 *
	 * @param string               $property properties/123.
	 * @param array<string, mixed> $body     Request body.
	 * @return array<int, array{keys:string[], sessions:int, engaged_sessions:int, engagement_seconds:int, key_events:int}>|\WP_Error
	 */
	public static function run_report( $property, array $body ) {
		if ( ! preg_match( '#^properties/\d+$#', (string) $property ) ) {
			return new \WP_Error( 'advercio_seo_ga4_property', __( 'Invalid GA4 property.', 'advercio-seo' ) );
		}
		$data = Http::json( Connection::grant(), 'POST', self::DATA . $property . ':runReport', $body, __( 'Google Analytics Data API', 'advercio-seo' ) );
		return is_wp_error( $data ) ? $data : Report::rows( $data );
	}
}
