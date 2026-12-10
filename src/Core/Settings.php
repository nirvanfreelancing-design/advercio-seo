<?php
/**
 * Settings storage with schema-driven sanitisation.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Single-option settings store. Every key has a declared type and default.
 */
class Settings {

	const OPTION = 'advercio_seo_settings';

	/**
	 * Cached values.
	 *
	 * @var array<string, mixed>|null
	 */
	private $values = null;

	/**
	 * Settings schema: key => [type, default].
	 *
	 * Types: bool, text, textarea, url, int, choice:<a|b>, list (array of slugs).
	 *
	 * @return array<string, array{0:string,1:mixed}>
	 */
	public static function schema() {
		return array(
			// General / titles.
			'title_separator'          => array( 'choice:-|–|—|·|•|||/|»', '–' ),
			'title_format_singular'    => array( 'text', '%title% %sep% %sitename%' ),
			'title_format_archive'     => array( 'text', '%term% %sep% %sitename%' ),
			'home_title'               => array( 'text', '' ),
			'home_description'         => array( 'textarea', '' ),
			'auto_description'         => array( 'bool', true ),

			// Identity.
			'site_represents'          => array( 'choice:organization|person', 'organization' ),
			'organization_name'        => array( 'text', '' ),
			'organization_logo'        => array( 'url', '' ),
			'person_name'              => array( 'text', '' ),
			'social_profiles'          => array( 'textarea', '' ),

			// Social.
			'opengraph_enabled'        => array( 'bool', true ),
			'twitter_enabled'          => array( 'bool', true ),
			'default_og_image'         => array( 'url', '' ),
			'twitter_site'             => array( 'text', '' ),
			'facebook_app_id'          => array( 'text', '' ),

			// Indexing.
			'noindex_search'           => array( 'bool', true ),
			'noindex_author_archives'  => array( 'bool', false ),
			'noindex_date_archives'    => array( 'bool', true ),
			'noindex_paginated'        => array( 'bool', false ),
			'noindex_attachments'      => array( 'bool', true ),
			'max_image_preview_large'  => array( 'bool', true ),

			// Schema.
			'schema_enabled'           => array( 'bool', true ),
			'schema_article_type'      => array( 'choice:Article|NewsArticle|BlogPosting', 'Article' ),

			// Sitemaps.
			'sitemap_enabled'          => array( 'bool', true ),
			'sitemap_post_types'       => array( 'list', array( 'post', 'page' ) ),
			'sitemap_taxonomies'       => array( 'list', array( 'category' ) ),
			'sitemap_images'           => array( 'bool', true ),
			'sitemap_max_entries'      => array( 'int', 1000 ),
			'video_seo'                => array( 'bool', false ),

			// Newsroom.
			'news_enabled'             => array( 'bool', false ),
			'news_publication_name'    => array( 'text', '' ),
			'news_language'            => array( 'text', '' ),
			'news_post_types'          => array( 'list', array( 'post' ) ),
			'news_schema_post_types'   => array( 'list', array( 'post' ) ),

			// Robots.txt.
			'robots_txt_custom'        => array( 'textarea', '' ),

			// Breadcrumbs.
			'breadcrumbs_enabled'      => array( 'bool', true ),
			'breadcrumbs_separator'    => array( 'text', '›' ),
			'breadcrumbs_home_label'   => array( 'text', '' ),

			// Redirects / monitoring.
			'redirects_enabled'        => array( 'bool', true ),
			'log_404'                  => array( 'bool', true ),
			'log_404_retention_days'   => array( 'int', 30 ),
			'audit_enabled'            => array( 'bool', true ),
			'link_check_enabled'       => array( 'bool', false ),
			'availability_enabled'     => array( 'bool', true ),
			'monitor_urls'             => array( 'textarea', '' ),
			'gsc_backfill_days'        => array( 'choice:28|90|180|480', '90' ),

			// AI assistant (off until a site manager configures it and records consent).
			'ai_enabled'               => array( 'bool', false ),
			'ai_provider'              => array( 'text', 'anthropic' ),
			'ai_model'                 => array( 'text', '' ),
			'ai_daily_limit'           => array( 'int', 100 ),
			'ai_user_daily_limit'      => array( 'int', 20 ),

			// Compatibility.
			'force_output'             => array( 'bool', false ),
			'delete_data_on_uninstall' => array( 'bool', false ),
		);
	}

	/**
	 * Defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		$out = array();
		foreach ( self::schema() as $key => $def ) {
			$out[ $key ] = $def[1];
		}
		return $out;
	}

	/**
	 * All values merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public function all() {
		if ( null === $this->values ) {
			$stored       = get_option( self::OPTION, array() );
			$this->values = array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
		}
		return $this->values;
	}

	/**
	 * Read one value.
	 *
	 * @param string $key     Key.
	 * @param mixed  $fallback Fallback when key unknown.
	 * @return mixed
	 */
	public function get( $key, $fallback = null ) {
		$all = $this->all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	/**
	 * Persist a set of raw values (sanitised against the schema).
	 *
	 * @param array<string, mixed> $raw Raw input.
	 * @return array<string, mixed> Saved values.
	 */
	public function update( array $raw ) {
		$clean = self::sanitize( $raw, $this->all() );
		update_option( self::OPTION, $clean, true );
		$this->values = null;
		return $this->all();
	}

	/**
	 * Clear cache (e.g. after external update_option).
	 *
	 * @return void
	 */
	public function flush() {
		$this->values = null;
	}

	/**
	 * Sanitise raw input. Keys absent from $raw keep $current values, except
	 * booleans which a checkbox form omits when unchecked; pass "__present" list
	 * to treat missing booleans as false.
	 *
	 * @param array<string, mixed> $raw     Raw input.
	 * @param array<string, mixed> $current Current values.
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $raw, array $current ) {
		$schema  = self::schema();
		$present = isset( $raw['__present'] ) ? array_map( 'strval', (array) $raw['__present'] ) : null;
		$out     = array_merge( self::defaults(), $current );

		foreach ( $schema as $key => $def ) {
			$type = $def[0];
			if ( ! array_key_exists( $key, $raw ) ) {
				if ( null !== $present && in_array( $key, $present, true ) ) {
					if ( 'bool' === $type ) {
						$out[ $key ] = false;
					} elseif ( 'list' === $type ) {
						$out[ $key ] = array();
					}
				}
				continue;
			}
			$out[ $key ] = self::sanitize_value( $type, $raw[ $key ], $def[1] );
		}
		return $out;
	}

	/**
	 * Sanitise one value.
	 *
	 * @param string $type    Type.
	 * @param mixed  $value   Raw.
	 * @param mixed  $fallback Default.
	 * @return mixed
	 */
	public static function sanitize_value( $type, $value, $fallback ) {
		if ( 0 === strpos( $type, 'choice:' ) ) {
			$choices = explode( '|', substr( $type, 7 ) );
			$value   = is_scalar( $value ) ? (string) $value : '';
			return in_array( $value, $choices, true ) ? $value : $fallback;
		}
		switch ( $type ) {
			case 'bool':
				return (bool) $value && 'false' !== $value; // '0' is already falsy.
			case 'int':
				return max( 0, (int) $value );
			case 'url':
				return is_scalar( $value ) ? esc_url_raw( trim( (string) $value ) ) : '';
			case 'textarea':
				return is_scalar( $value ) ? sanitize_textarea_field( (string) $value ) : '';
			case 'list':
				return array_values( array_filter( array_map( 'sanitize_key', (array) $value ) ) );
			case 'text':
			default:
				return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
		}
	}
}
