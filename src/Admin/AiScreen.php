<?php
/**
 * AI Assistant screen.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Admin;

use Advercio\SEO\Ai\Assistant;
use Advercio\SEO\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Configuration, consent and usage. Handlers live in Admin.
 */
class AiScreen {

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Render.
	 *
	 * @return void
	 */
	public function render() {
		$s         = $this->settings;
		$assistant = new Assistant( $s );
		$provider  = $assistant->provider();
		$consent   = $assistant->consent();
		$blocker   = $assistant->blocker();
		Ui::header( __( 'AI Assistant', 'advercio-seo' ), __( 'Optional title, description and keyword suggestions in the editor. Every suggestion is labelled AI-generated and is only used if an editor picks it and saves the post.', 'advercio-seo' ) );

		echo '<div class="advercio-grid advercio-grid--stats">';
		Ui::stat( __( 'Status', 'advercio-seo' ), '' === $blocker ? __( 'Ready', 'advercio-seo' ) : __( 'Not ready', 'advercio-seo' ), '' === $blocker ? 'good' : 'warn' );
		$usage = Assistant::usage();
		Ui::stat( __( 'Requests today (site)', 'advercio-seo' ), sprintf( '%d / %d', $usage['site'], (int) $s->get( 'ai_daily_limit' ) ) );
		Ui::stat( __( 'Tokens today (in / out)', 'advercio-seo' ), sprintf( '%s / %s', number_format_i18n( $usage['input_tokens'] ), number_format_i18n( $usage['output_tokens'] ) ) );
		echo '</div>';
		if ( '' !== $blocker ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html( $blocker ) . '</p></div>';
		}

		// 1. Provider and key.
		Ui::card( __( '1. Provider and API key', 'advercio-seo' ), 'user' );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="advercio_seo_ai_key" />';
		wp_nonce_field( 'advercio_seo_ai_key' );
		echo '<p><label for="advercio-ai-provider">' . esc_html__( 'Provider', 'advercio-seo' ) . '</label><br><select id="advercio-ai-provider" name="ai_provider">';
		foreach ( Assistant::provider_classes() as $id => $class ) {
			$label = class_exists( $class ) ? ( new $class() )->label() : $id;
			echo '<option value="' . esc_attr( $id ) . '" ' . selected( (string) $s->get( 'ai_provider' ), $id, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p>';
		$masked = Assistant::masked_key();
		echo '<p><label for="advercio-ai-key">' . esc_html__( 'API key', 'advercio-seo' ) . '</label><br><input type="password" class="regular-text" id="advercio-ai-key" name="ai_key" autocomplete="off" placeholder="' . esc_attr( '' !== $masked ? $masked : __( 'Paste the key from your provider account', 'advercio-seo' ) ) . '" /></p>';
		echo '<p class="description">' . esc_html__( 'Stored encrypted in the database. Leave empty to keep the current key. It is never shown again or sent anywhere except the provider.', 'advercio-seo' ) . '</p>';
		echo '<p><label for="advercio-ai-model">' . esc_html__( 'Model', 'advercio-seo' ) . '</label><br><input type="text" class="regular-text" id="advercio-ai-model" name="ai_model" value="' . esc_attr( (string) $s->get( 'ai_model' ) ) . '" placeholder="' . esc_attr( $provider ? $provider->default_model() : '' ) . '" /></p>';
		echo '<p><button type="submit" class="button button-primary" name="do" value="save">' . esc_html__( 'Save', 'advercio-seo' ) . '</button>';
		if ( '' !== $masked ) {
			echo ' <button type="submit" class="button" name="do" value="delete">' . esc_html__( 'Delete stored key', 'advercio-seo' ) . '</button>';
		}
		echo '</p></form>';
		Ui::card_end();

		// 2. Consent.
		Ui::card( __( '2. Consent to send content', 'advercio-seo' ), 'user' );
		$destination = $provider ? $provider->destination() : __( 'the selected provider', 'advercio-seo' );
		/* translators: %s provider and host */
		echo '<p>' . esc_html( sprintf( __( 'When an editor clicks "Suggest", the post title and up to 6,000 characters of its text are sent to %s. Nothing is sent automatically, in the background, or for posts nobody asked about. The provider\'s own terms and data retention apply.', 'advercio-seo' ), $destination ) ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="advercio_seo_ai_consent" />';
		wp_nonce_field( 'advercio_seo_ai_consent' );
		if ( $consent ) {
			$user = get_userdata( $consent['user'] );
			/* translators: 1: user name, 2: date */
			echo '<p><strong>' . esc_html( sprintf( __( 'Consent recorded by %1$s on %2$s.', 'advercio-seo' ), $user ? $user->display_name : '?', wp_date( get_option( 'date_format' ), $consent['time'] ) ) ) . '</strong></p>';
			echo '<button type="submit" class="button" name="do" value="withdraw">' . esc_html__( 'Withdraw consent', 'advercio-seo' ) . '</button>';
		} else {
			/* translators: %s provider */
			echo '<p><label><input type="checkbox" name="agree" value="1" required /> ' . esc_html( sprintf( __( 'I agree that post titles and text may be sent to %s when an editor asks for a suggestion.', 'advercio-seo' ), $destination ) ) . '</label></p>';
			echo '<button type="submit" class="button button-primary" name="do" value="give">' . esc_html__( 'Record consent', 'advercio-seo' ) . '</button>';
		}
		echo '</form>';
		Ui::card_end();

		// 3. Switch and limits.
		Ui::settings_form( 'ai', array( 'ai_enabled', 'ai_daily_limit', 'ai_user_daily_limit' ) );
		Ui::card( __( '3. Switch on and set limits', 'advercio-seo' ), 'user' );
		Ui::field( $s, 'ai_enabled', __( 'Show AI suggestions in the editor', 'advercio-seo' ) );
		Ui::field( $s, 'ai_daily_limit', __( 'Requests per day for the whole site', 'advercio-seo' ) );
		Ui::field( $s, 'ai_user_daily_limit', __( 'Requests per day per user', 'advercio-seo' ) );
		Ui::card_end();
		Ui::settings_form_end();

		Ui::card( __( 'Not included', 'advercio-seo' ), 'unavailable' );
		echo '<p>' . esc_html__( 'Search volume, keyword difficulty and trends need a licensed keyword data provider. They are not generated by AI and are never estimated.', 'advercio-seo' ) . '</p>';
		Ui::card_end();
		Ui::footer();
	}
}
