<?php
/**
 * SEO fields on taxonomy term screens.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Admin;

use Advercio\SEO\Core\AbstractModule;
use Advercio\SEO\Core\Capabilities;
use Advercio\SEO\Meta\Meta;

defined( 'ABSPATH' ) || exit;

/**
 * Term edit form fields.
 */
class TermFields extends AbstractModule {

	/**
	 * Module id.
	 *
	 * @return string
	 */
	public function id() {
		return 'term_fields';
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'init', array( $this, 'hook_taxonomies' ), 30 );
	}

	/**
	 * Attach per-taxonomy hooks.
	 *
	 * @return void
	 */
	public function hook_taxonomies() {
		foreach ( Meta::taxonomies() as $tax ) {
			add_action( $tax . '_edit_form_fields', array( $this, 'render' ), 20 );
			add_action( 'edited_' . $tax, array( $this, 'save' ) );
		}
	}

	/**
	 * Render fields.
	 *
	 * @param \WP_Term $term Term.
	 * @return void
	 */
	public function render( $term ) {
		if ( ! current_user_can( Capabilities::EDIT_META ) ) {
			return;
		}
		wp_nonce_field( 'advercio_seo_term', '_advercio_seo_term_nonce' );
		$fields = array(
			'title'       => __( 'SEO title', 'advercio-seo' ),
			'description' => __( 'Meta description', 'advercio-seo' ),
			'canonical'   => __( 'Canonical URL', 'advercio-seo' ),
		);
		echo '<tr class="form-field"><th colspan="2"><h2>' . esc_html__( 'Advercio SEO', 'advercio-seo' ) . '</h2></th></tr>';
		foreach ( $fields as $f => $label ) {
			$val = (string) Meta::term( $term->term_id, $f );
			echo '<tr class="form-field"><th scope="row"><label for="advercio-term-' . esc_attr( $f ) . '">' . esc_html( $label ) . '</label></th><td>';
			if ( 'description' === $f ) {
				echo '<textarea id="advercio-term-' . esc_attr( $f ) . '" name="advercio_seo_term[' . esc_attr( $f ) . ']" rows="3" data-limit="160">' . esc_textarea( $val ) . '</textarea>';
			} else {
				echo '<input type="text" id="advercio-term-' . esc_attr( $f ) . '" name="advercio_seo_term[' . esc_attr( $f ) . ']" value="' . esc_attr( $val ) . '" />';
			}
			echo '</td></tr>';
		}
		$ri = (string) Meta::term( $term->term_id, 'robots_index' );
		echo '<tr class="form-field"><th scope="row"><label for="advercio-term-robots">' . esc_html__( 'Indexing', 'advercio-seo' ) . '</label></th><td><select id="advercio-term-robots" name="advercio_seo_term[robots_index]">';
		foreach ( array(
			'' => __( 'Default (index)', 'advercio-seo' ),
			'index' => 'index',
			'noindex' => 'noindex',
		) as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '" ' . selected( $ri, $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select></td></tr>';
	}

	/**
	 * Save.
	 *
	 * @param int $term_id Term id.
	 * @return void
	 */
	public function save( $term_id ) {
		if ( ! isset( $_POST['_advercio_seo_term_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_advercio_seo_term_nonce'] ) ), 'advercio_seo_term' ) ) {
			return;
		}
		if ( ! current_user_can( Capabilities::EDIT_META ) || ! current_user_can( 'edit_term', $term_id ) ) {
			return;
		}
		$input = isset( $_POST['advercio_seo_term'] ) && is_array( $_POST['advercio_seo_term'] ) ? wp_unslash( $_POST['advercio_seo_term'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised per field.
		foreach ( Meta::term_fields() as $field => $def ) {
			if ( ! array_key_exists( $field, $input ) ) {
				continue;
			}
			$value = Meta::sanitize( $def[1], $input[ $field ] );
			if ( '' === $value ) {
				delete_term_meta( $term_id, Meta::PREFIX . $field );
			} else {
				update_term_meta( $term_id, Meta::PREFIX . $field, $value );
			}
		}
	}
}
