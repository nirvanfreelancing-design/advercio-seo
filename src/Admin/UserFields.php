<?php
/**
 * Author profile fields on the user profile screen.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Admin;

use Advercio\SEO\Core\AbstractModule;
use Advercio\SEO\Meta\AuthorProfile;

defined( 'ABSPATH' ) || exit;

/**
 * Adds jobTitle / sameAs / knowsAbout fields for authors (used in Person schema).
 * Shown to users who can publish posts, saved only for users the current user may edit.
 */
class UserFields extends AbstractModule {

	/**
	 * Module id.
	 *
	 * @return string
	 */
	public function id() {
		return 'user_fields';
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'show_user_profile', array( $this, 'render' ) );
		add_action( 'edit_user_profile', array( $this, 'render' ) );
		add_action( 'personal_options_update', array( $this, 'save' ) );
		add_action( 'edit_user_profile_update', array( $this, 'save' ) );
	}

	/**
	 * Render the fields.
	 *
	 * @param \WP_User $user User being edited.
	 * @return void
	 */
	public function render( $user ) {
		if ( ! current_user_can( 'edit_user', $user->ID ) || ! user_can( $user, 'edit_posts' ) ) {
			return;
		}
		wp_nonce_field( 'advercio_seo_user_' . $user->ID, '_advercio_seo_user_nonce' );
		echo '<h2>' . esc_html__( 'Author profile (Advercio SEO)', 'advercio-seo' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Shown to search engines in the author (Person) structured data of articles. The Website field and Biographical Info above are used too.', 'advercio-seo' ) . '</p>';
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th><label for="advercio-seo-job-title">' . esc_html__( 'Job title', 'advercio-seo' ) . '</label></th><td><input type="text" class="regular-text" id="advercio-seo-job-title" name="advercio_seo_author[job_title]" maxlength="100" value="' . esc_attr( AuthorProfile::get( $user->ID, 'job_title' ) ) . '" /><p class="description">' . esc_html__( 'For example: Senior Political Correspondent.', 'advercio-seo' ) . '</p></td></tr>';
		echo '<tr><th><label for="advercio-seo-same-as">' . esc_html__( 'Profile links', 'advercio-seo' ) . '</label></th><td><textarea class="large-text" rows="4" id="advercio-seo-same-as" name="advercio_seo_author[same_as]">' . esc_textarea( AuthorProfile::get( $user->ID, 'same_as' ) ) . '</textarea><p class="description">' . esc_html( sprintf( /* translators: %d maximum number of links */ __( 'One URL per line (up to %d): official social profiles, Wikipedia, Muck Rack, and so on.', 'advercio-seo' ), AuthorProfile::MAX_PROFILES ) ) . '</p></td></tr>';
		echo '<tr><th><label for="advercio-seo-knows-about">' . esc_html__( 'Areas of expertise', 'advercio-seo' ) . '</label></th><td><input type="text" class="regular-text" id="advercio-seo-knows-about" name="advercio_seo_author[knows_about]" value="' . esc_attr( AuthorProfile::get( $user->ID, 'knows_about' ) ) . '" /><p class="description">' . esc_html( sprintf( /* translators: %d maximum number of topics */ __( 'Comma-separated topics (up to %d), for example: elections, Indian economy.', 'advercio-seo' ), AuthorProfile::MAX_TOPICS ) ) . '</p></td></tr>';
		echo '</tbody></table>';
	}

	/**
	 * Save the fields.
	 *
	 * @param int $user_id User id.
	 * @return void
	 */
	public function save( $user_id ) {
		$user_id = (int) $user_id;
		if ( ! isset( $_POST['_advercio_seo_user_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_advercio_seo_user_nonce'] ) ), 'advercio_seo_user_' . $user_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}
		$input = isset( $_POST['advercio_seo_author'] ) && is_array( $_POST['advercio_seo_author'] ) ? wp_unslash( $_POST['advercio_seo_author'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised per field in AuthorProfile::save().
		foreach ( array_keys( AuthorProfile::fields() ) as $field ) {
			if ( array_key_exists( $field, $input ) ) {
				AuthorProfile::save( $user_id, $field, $input[ $field ] );
			}
		}
	}
}
