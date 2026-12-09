<?php
/**
 * Registers SEO meta with WordPress (REST-enabled, permission-guarded).
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Meta;

use Advercio\SEO\Core\AbstractModule;
use Advercio\SEO\Core\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Meta registration.
 */
class MetaRegistry extends AbstractModule {

	/**
	 * Module id.
	 *
	 * @return string
	 */
	public function id() {
		return 'meta';
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'init', array( $this, 'register_meta' ), 20 );
	}

	/**
	 * Register post and term meta.
	 *
	 * @return void
	 */
	public function register_meta() {
		foreach ( Meta::post_types() as $post_type ) {
			foreach ( Meta::post_fields() as $field => $def ) {
				register_post_meta(
					$post_type,
					Meta::PREFIX . $field,
					array(
						'type'              => $def[0],
						'single'            => true,
						'show_in_rest'      => true,
						'default'           => 'boolean' === $def[0] ? false : '',
						'sanitize_callback' => static function ( $value ) use ( $def ) {
							return Meta::sanitize( $def[1], $value );
						},
						'auth_callback'     => static function ( $allowed, $meta_key, $object_id ) {
							return Capabilities::can_edit_post_seo( (int) $object_id );
						},
					)
				);
			}
		}

		foreach ( Meta::taxonomies() as $taxonomy ) {
			foreach ( Meta::term_fields() as $field => $def ) {
				register_term_meta(
					$taxonomy,
					Meta::PREFIX . $field,
					array(
						'type'              => $def[0],
						'single'            => true,
						'show_in_rest'      => true,
						'default'           => '',
						'sanitize_callback' => static function ( $value ) use ( $def ) {
							return Meta::sanitize( $def[1], $value );
						},
						'auth_callback'     => static function ( $allowed, $meta_key, $object_id ) {
							return current_user_can( Capabilities::EDIT_META ) && current_user_can( 'edit_term', (int) $object_id );
						},
					)
				);
			}
		}
	}
}
