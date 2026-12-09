<?php
/**
 * Base module.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Shared constructor and defaults.
 */
abstract class AbstractModule implements Module {

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	protected $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Active by default.
	 *
	 * @return bool
	 */
	public function is_active() {
		return true;
	}
}
