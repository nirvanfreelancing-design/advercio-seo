<?php
/**
 * Module contract.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Every feature module implements this interface and is registered in Plugin::modules().
 */
interface Module {

	/**
	 * Unique module identifier.
	 *
	 * @return string
	 */
	public function id();

	/**
	 * Whether the module should load in the current request.
	 *
	 * @return bool
	 */
	public function is_active();

	/**
	 * Attach hooks.
	 *
	 * @return void
	 */
	public function register();
}
