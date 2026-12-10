<?php
/**
 * Author profile fields used in Person schema (jobTitle, sameAs, knowsAbout).
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Meta;

defined( 'ABSPATH' ) || exit;

/**
 * Stores and reads author profile fields as user meta. Values are entered by the author
 * (or an editor who may edit that user) and are never inferred.
 */
class AuthorProfile {

	const MAX_PROFILES = 10;
	const MAX_TOPICS   = 10;

	/**
	 * Field definitions: field => label.
	 *
	 * @return array<string, string>
	 */
	public static function fields() {
		return array(
			'job_title'   => __( 'Job title', 'advercio-seo' ),
			'same_as'     => __( 'Profile links', 'advercio-seo' ),
			'knows_about' => __( 'Areas of expertise', 'advercio-seo' ),
		);
	}

	/**
	 * Sanitise one field.
	 *
	 * @param string $field Field.
	 * @param mixed  $value Raw value.
	 * @return string
	 */
	public static function sanitize( $field, $value ) {
		$value = (string) $value;
		switch ( $field ) {
			case 'job_title':
				return mb_substr( sanitize_text_field( $value ), 0, 100, 'UTF-8' );
			case 'same_as':
				$urls = array();
				foreach ( preg_split( '/\r\n|\r|\n/', $value ) as $line ) {
					$url = esc_url_raw( trim( $line ), array( 'http', 'https' ) );
					if ( '' !== $url ) {
						$urls[ $url ] = true;
					}
				}
				return implode( "\n", array_slice( array_keys( $urls ), 0, self::MAX_PROFILES ) );
			case 'knows_about':
				return implode( ', ', self::split_topics( sanitize_text_field( $value ) ) );
		}
		return '';
	}

	/**
	 * Comma-separated topics to a clean list.
	 *
	 * @param string $value Value.
	 * @return string[]
	 */
	private static function split_topics( $value ) {
		$out = array();
		foreach ( explode( ',', (string) $value ) as $topic ) {
			$topic = trim( preg_replace( '/\s+/u', ' ', $topic ) );
			$key   = mb_strtolower( $topic, 'UTF-8' );
			if ( '' !== $topic && ! isset( $out[ $key ] ) ) {
				$out[ $key ] = mb_substr( $topic, 0, 60, 'UTF-8' );
			}
		}
		return array_slice( array_values( $out ), 0, self::MAX_TOPICS );
	}

	/**
	 * Read a raw field.
	 *
	 * @param int    $user_id User id.
	 * @param string $field   Field.
	 * @return string
	 */
	public static function get( $user_id, $field ) {
		return (string) get_user_meta( (int) $user_id, Meta::PREFIX . $field, true );
	}

	/**
	 * Save a field (empty deletes it).
	 *
	 * @param int    $user_id User id.
	 * @param string $field   Field.
	 * @param mixed  $value   Raw value.
	 * @return void
	 */
	public static function save( $user_id, $field, $value ) {
		if ( ! array_key_exists( $field, self::fields() ) ) {
			return;
		}
		$clean = self::sanitize( $field, $value );
		if ( '' === $clean ) {
			delete_user_meta( (int) $user_id, Meta::PREFIX . $field );
		} else {
			update_user_meta( (int) $user_id, Meta::PREFIX . $field, $clean );
		}
	}

	/**
	 * Schema properties for a user: jobTitle, sameAs (profile links plus the website field),
	 * knowsAbout and description (biographical info).
	 *
	 * @param \WP_User $user User.
	 * @return array<string, mixed>
	 */
	public static function schema_properties( $user ) {
		$out   = array();
		$title = self::get( $user->ID, 'job_title' );
		if ( '' !== $title ) {
			$out['jobTitle'] = $title;
		}
		$same = array();
		if ( $user->user_url ) {
			$same[] = esc_url_raw( $user->user_url );
		}
		foreach ( preg_split( '/\n/', self::get( $user->ID, 'same_as' ) ) as $url ) {
			if ( '' !== $url ) {
				$same[] = esc_url_raw( $url );
			}
		}
		$same = array_values( array_unique( array_filter( $same ) ) );
		if ( $same ) {
			$out['sameAs'] = $same;
		}
		$topics = self::split_topics( self::get( $user->ID, 'knows_about' ) );
		if ( $topics ) {
			$out['knowsAbout'] = $topics;
		}
		$bio = trim( wp_strip_all_tags( (string) get_user_meta( $user->ID, 'description', true ) ) );
		if ( '' !== $bio ) {
			$out['description'] = mb_substr( $bio, 0, 300, 'UTF-8' );
		}
		return $out;
	}
}
