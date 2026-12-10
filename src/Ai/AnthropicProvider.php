<?php
/**
 * Anthropic (Claude) provider over the Messages API.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Ai;

defined( 'ABSPATH' ) || exit;

/**
 * Raw HTTP through the WordPress HTTP API: the plugin has no runtime Composer dependencies
 * and supports PHP 7.4, so the official PHP SDK is not bundled.
 */
class AnthropicProvider implements Provider {

	const ENDPOINT    = 'https://api.anthropic.com/v1/messages';
	const API_VERSION = '2026-10-21';

	/**
	 * Id.
	 *
	 * @return string
	 */
	public function id() {
		return 'anthropic';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label() {
		return 'Anthropic Claude';
	}

	/**
	 * Destination.
	 *
	 * @return string
	 */
	public function destination() {
		return 'Anthropic (api.anthropic.com)';
	}

	/**
	 * Default model.
	 *
	 * @return string
	 */
	public function default_model() {
		return 'claude-opus-5-5';
	}

	/**
	 * Request body. Thinking is left at the model default; low effort keeps short
	 * suggestions fast. Server-side fallbacks answer a policy decline with another model.
	 *
	 * @param string $model  Model.
	 * @param string $system System.
	 * @param string $prompt Prompt.
	 * @param int    $max    Max tokens.
	 * @return array<string, mixed>
	 */
	public static function body( $model, $system, $prompt, $max ) {
		return array(
			'model'         => $model,
			'max_tokens'    => (int) $max,
			'system'        => $system,
			'messages'      => array(
				array(
					'role'    => 'user',
					'content' => $prompt,
				),
			),
			'output_config' => array( 'effort' => 'low' ),
			'fallbacks'     => 'default',
		);
	}

	/**
	 * Parse a Messages API response. Pure.
	 *
	 * @param int    $code HTTP status.
	 * @param string $raw  Body.
	 * @return array{text:string, model:string, input_tokens:int, output_tokens:int}|\WP_Error
	 */
	public static function parse( $code, $raw ) {
		$data = json_decode( (string) $raw, true );
		if ( 200 !== (int) $code ) {
			$type    = is_array( $data ) && isset( $data['error']['type'] ) ? (string) $data['error']['type'] : 'http_' . (int) $code;
			$message = is_array( $data ) && isset( $data['error']['message'] ) ? (string) $data['error']['message'] : '';
			$friendly = array(
				'authentication_error' => __( 'The API key was rejected. Check it on the AI Assistant screen.', 'advercio-seo' ),
				'permission_error'     => __( 'This API key is not allowed to use that model.', 'advercio-seo' ),
				'not_found_error'      => __( 'The model was not found. Check the model name on the AI Assistant screen.', 'advercio-seo' ),
				'rate_limit_error'     => __( 'The provider is rate limiting requests. Try again in a minute.', 'advercio-seo' ),
				'overloaded_error'     => __( 'The provider is overloaded. Try again shortly.', 'advercio-seo' ),
				'billing_error'        => __( 'The provider account has a billing problem.', 'advercio-seo' ),
			);
			$text = isset( $friendly[ $type ] ) ? $friendly[ $type ] : sprintf( /* translators: 1: error type, 2: message */ __( 'The AI request failed (%1$s). %2$s', 'advercio-seo' ), $type, $message );
			return new \WP_Error( 'advercio_ai_' . $type, $text, array( 'status' => (int) $code ) );
		}
		if ( ! is_array( $data ) || ! isset( $data['content'] ) || ! is_array( $data['content'] ) ) {
			return new \WP_Error( 'advercio_ai_bad_response', __( 'The AI provider returned an unreadable response.', 'advercio-seo' ) );
		}
		if ( isset( $data['stop_reason'] ) && 'refusal' === $data['stop_reason'] ) {
			return new \WP_Error( 'advercio_ai_refusal', __( 'The AI model declined this request.', 'advercio-seo' ) );
		}
		$text = '';
		foreach ( $data['content'] as $block ) {
			if ( isset( $block['type'], $block['text'] ) && 'text' === $block['type'] ) {
				$text .= (string) $block['text'];
			}
		}
		return array(
			'text'          => $text,
			'model'         => isset( $data['model'] ) ? (string) $data['model'] : '',
			'input_tokens'  => isset( $data['usage']['input_tokens'] ) ? (int) $data['usage']['input_tokens'] : 0,
			'output_tokens' => isset( $data['usage']['output_tokens'] ) ? (int) $data['usage']['output_tokens'] : 0,
		);
	}

	/**
	 * Generate.
	 *
	 * @param string $api_key API key.
	 * @param string $model   Model.
	 * @param string $system  System.
	 * @param string $prompt  Prompt.
	 * @param int    $max     Max tokens.
	 * @return array{text:string, model:string, input_tokens:int, output_tokens:int}|\WP_Error
	 */
	public function generate( $api_key, $model, $system, $prompt, $max ) {
		$res = wp_remote_post(
			self::ENDPOINT,
			array(
				'timeout' => 60,
				'headers' => array(
					'content-type'      => 'application/json',
					'x-api-key'         => $api_key,
					'anthropic-version' => self::API_VERSION,
					'anthropic-beta'    => 'server-side-fallback-2026-07-01',
				),
				'body'    => wp_json_encode( self::body( $model, $system, $prompt, $max ) ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return new \WP_Error( 'advercio_ai_network', __( 'Could not reach the AI provider.', 'advercio-seo' ) );
		}
		return self::parse( (int) wp_remote_retrieve_response_code( $res ), (string) wp_remote_retrieve_body( $res ) );
	}
}
