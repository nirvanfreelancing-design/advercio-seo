<?php
/**
 * Post and term SEO meta accessors.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Meta;

defined( 'ABSPATH' ) || exit;

/**
 * Central definition of meta keys. All keys are stored with the "_advercio_seo_" prefix.
 */
class Meta {

	const PREFIX = '_advercio_seo_';

	/**
	 * Post meta fields: field => [type, sanitizer].
	 *
	 * @return array<string, array{0:string,1:string}>
	 */
	public static function post_fields() {
		return array(
			'title'               => array( 'string', 'text' ),
			'description'         => array( 'string', 'textarea' ),
			'focus_keyword'       => array( 'string', 'text' ),
			'related_keywords'    => array( 'string', 'text' ),
			'canonical'           => array( 'string', 'url' ),
			'robots_index'        => array( 'string', 'tristate' ),
			'robots_follow'       => array( 'string', 'tristate' ),
			'og_title'            => array( 'string', 'text' ),
			'og_description'      => array( 'string', 'textarea' ),
			'og_image'            => array( 'string', 'url' ),
			'twitter_title'       => array( 'string', 'text' ),
			'twitter_description' => array( 'string', 'textarea' ),
			'schema_type'         => array( 'string', 'schema' ),
			'breadcrumb_title'    => array( 'string', 'text' ),
			'news_exclude'        => array( 'boolean', 'bool' ),
			'correction_note'     => array( 'string', 'textarea' ),
		);
	}

	/**
	 * Term meta fields.
	 *
	 * @return array<string, array{0:string,1:string}>
	 */
	public static function term_fields() {
		return array(
			'title'        => array( 'string', 'text' ),
			'description'  => array( 'string', 'textarea' ),
			'canonical'    => array( 'string', 'url' ),
			'robots_index' => array( 'string', 'tristate' ),
		);
	}

	/**
	 * Read post field.
	 *
	 * @param int    $post_id Post id.
	 * @param string $field   Field.
	 * @return mixed
	 */
	public static function post( $post_id, $field ) {
		return get_post_meta( (int) $post_id, self::PREFIX . $field, true );
	}

	/**
	 * Read term field.
	 *
	 * @param int    $term_id Term id.
	 * @param string $field   Field.
	 * @return mixed
	 */
	public static function term( $term_id, $field ) {
		return get_term_meta( (int) $term_id, self::PREFIX . $field, true );
	}

	/**
	 * Sanitise by named rule.
	 *
	 * @param string $rule  Rule.
	 * @param mixed  $value Value.
	 * @return mixed
	 */
	public static function sanitize( $rule, $value ) {
		switch ( $rule ) {
			case 'url':
				return esc_url_raw( trim( (string) $value ) );
			case 'textarea':
				return sanitize_textarea_field( (string) $value );
			case 'tristate':
				// Empty string inherits the default; otherwise index, noindex, follow or nofollow.
				$value = (string) $value;
				return in_array( $value, array( '', 'index', 'noindex', 'follow', 'nofollow' ), true ) ? $value : '';
			case 'schema':
				$value = (string) $value;
				return in_array( $value, array( '', 'Article', 'NewsArticle', 'BlogPosting', 'WebPage', 'none' ), true ) ? $value : '';
			case 'bool':
				return (bool) $value;
			case 'text':
			default:
				return sanitize_text_field( (string) $value );
		}
	}

	/**
	 * Public post types that get SEO controls.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		$types = get_post_types( array( 'public' => true ), 'names' );
		unset( $types['attachment'] );
		/**
		 * Filter post types that receive SEO controls.
		 *
		 * @param string[] $types Post types.
		 */
		return array_values( (array) apply_filters( 'advercio_seo_post_types', array_values( $types ) ) );
	}

	/**
	 * Public taxonomies that get SEO controls.
	 *
	 * @return string[]
	 */
	public static function taxonomies() {
		$tax = get_taxonomies( array( 'public' => true ), 'names' );
		unset( $tax['post_format'] );
		/**
		 * Filter taxonomies that receive SEO controls.
		 *
		 * @param string[] $tax Taxonomies.
		 */
		return array_values( (array) apply_filters( 'advercio_seo_taxonomies', array_values( $tax ) ) );
	}
}
