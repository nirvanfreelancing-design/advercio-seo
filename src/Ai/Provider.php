<?php
/**
 * AI provider contract.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Ai;

defined( 'ABSPATH' ) || exit;

/**
 * A text-generation provider. Implementations send only what they are given and return text.
 * Add providers with the advercio_seo_ai_providers filter (id => class name).
 */
interface Provider {

	/**
	 * Stable id (e.g. "anthropic").
	 *
	 * @return string
	 */
	public function id();

	/**
	 * Human-readable name.
	 *
	 * @return string
	 */
	public function label();

	/**
	 * Where data goes, for the consent screen (company and endpoint host).
	 *
	 * @return string
	 */
	public function destination();

	/**
	 * Default model id.
	 *
	 * @return string
	 */
	public function default_model();

	/**
	 * Generate text.
	 *
	 * @param string $api_key API key.
	 * @param string $model   Model id.
	 * @param string $system  System instructions.
	 * @param string $prompt  User prompt.
	 * @param int    $max     Maximum output tokens.
	 * @return array{text:string, model:string, input_tokens:int, output_tokens:int}|\WP_Error
	 */
	public function generate( $api_key, $model, $system, $prompt, $max );
}
