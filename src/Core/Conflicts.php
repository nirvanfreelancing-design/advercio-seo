<?php
/**
 * Detection of other SEO plugins to avoid duplicate output.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Detects active SEO plugins that print their own head metadata/schema.
 */
class Conflicts {

	/**
	 * Known SEO plugins: label => detection constant/class/function.
	 *
	 * @return array<string, array{type:string,name:string}>
	 */
	public static function known() {
		return array(
			'Yoast SEO'           => array(
				'type' => 'constant',
				'name' => 'WPSEO_VERSION',
			),
			'Rank Math'           => array(
				'type' => 'class',
				'name' => 'RankMath',
			),
			'All in One SEO'      => array(
				'type' => 'constant',
				'name' => 'AIOSEO_VERSION',
			),
			'SEOPress'            => array(
				'type' => 'constant',
				'name' => 'SEOPRESS_VERSION',
			),
			'The SEO Framework'   => array(
				'type' => 'constant',
				'name' => 'THE_SEO_FRAMEWORK_VERSION',
			),
			'Slim SEO'            => array(
				'type' => 'constant',
				'name' => 'SLIM_SEO_VER',
			),
			'Squirrly SEO'        => array(
				'type' => 'constant',
				'name' => 'SQ_VERSION',
			),
		);
	}

	/**
	 * Active conflicting plugins.
	 *
	 * @return string[]
	 */
	public static function active() {
		$found = array();
		foreach ( self::known() as $label => $probe ) {
			$hit = false;
			if ( 'constant' === $probe['type'] ) {
				$hit = defined( $probe['name'] );
			} elseif ( 'class' === $probe['type'] ) {
				$hit = class_exists( $probe['name'], false );
			}
			if ( $hit ) {
				$found[] = $label;
			}
		}
		/**
		 * Filter detected conflicting SEO plugins.
		 *
		 * @param string[] $found Labels.
		 */
		return (array) apply_filters( 'advercio_seo_conflicting_plugins', $found );
	}

	/**
	 * Whether Advercio SEO should print frontend head output / schema / sitemaps.
	 *
	 * @param Settings $settings Settings.
	 * @return bool
	 */
	public static function should_output( Settings $settings ) {
		$output = $settings->get( 'force_output' ) || empty( self::active() );
		/**
		 * Filter whether frontend SEO output is enabled.
		 *
		 * @param bool $output Output.
		 */
		return (bool) apply_filters( 'advercio_seo_frontend_output', $output );
	}
}
