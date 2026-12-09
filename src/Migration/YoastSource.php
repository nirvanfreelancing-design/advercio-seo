<?php
/**
 * Yoast SEO migration source.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Migration;

defined( 'ABSPATH' ) || exit;

/**
 * Reads Yoast SEO post meta (_yoast_wpseo_*), the wpseo_taxonomy_meta option and
 * Yoast Premium redirects. Read-only.
 */
class YoastSource implements Source {

	/**
	 * Id.
	 *
	 * @return string
	 */
	public function id() {
		return 'yoast';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label() {
		return 'Yoast SEO';
	}

	/**
	 * Direct (template or plain) field map: Yoast meta suffix => [Advercio field, is_template].
	 *
	 * @return array<string, array{0:string, 1:bool}>
	 */
	private function direct_map() {
		return array(
			'title'                 => array( 'title', true ),
			'metadesc'              => array( 'description', true ),
			'focuskw'               => array( 'focus_keyword', false ),
			'canonical'             => array( 'canonical', false ),
			'opengraph-title'       => array( 'og_title', true ),
			'opengraph-description' => array( 'og_description', true ),
			'opengraph-image'       => array( 'og_image', false ),
			'twitter-title'         => array( 'twitter_title', true ),
			'twitter-description'   => array( 'twitter_description', true ),
			'bctitle'               => array( 'breadcrumb_title', false ),
		);
	}

	/**
	 * Meta keys.
	 *
	 * @return string[]
	 */
	public function post_meta_keys() {
		$keys = array();
		foreach ( array_keys( $this->direct_map() ) as $suffix ) {
			$keys[] = '_yoast_wpseo_' . $suffix;
		}
		$keys[] = '_yoast_wpseo_meta-robots-noindex';
		$keys[] = '_yoast_wpseo_meta-robots-nofollow';
		$keys[] = '_yoast_wpseo_schema_article_type';
		return $keys;
	}

	/**
	 * Values for one post.
	 *
	 * @param int $post_id Post id.
	 * @return array{values: array<string, string>, notes: string[]}
	 */
	public function post_values( $post_id ) {
		$values = array();
		$notes  = array();
		foreach ( $this->direct_map() as $suffix => $def ) {
			$raw = (string) get_post_meta( (int) $post_id, '_yoast_wpseo_' . $suffix, true );
			if ( '' === trim( $raw ) ) {
				continue;
			}
			if ( $def[1] ) {
				$t = Transform::template( $raw, 'yoast' );
				if ( $t['dropped'] ) {
					/* translators: 1: field 2: variables */
					$notes[] = sprintf( __( '%1$s: unsupported variables removed (%2$s)', 'advercio-seo' ), $def[0], implode( ', ', $t['dropped'] ) );
				}
				$raw = $t['value'];
			}
			if ( '' !== $raw ) {
				$values[ $def[0] ] = $raw;
			}
		}
		$noindex = Transform::yoast_noindex( (string) get_post_meta( (int) $post_id, '_yoast_wpseo_meta-robots-noindex', true ) );
		if ( '' !== $noindex ) {
			$values['robots_index'] = $noindex;
		}
		if ( '1' === (string) get_post_meta( (int) $post_id, '_yoast_wpseo_meta-robots-nofollow', true ) ) {
			$values['robots_follow'] = 'nofollow';
		}
		$schema = Transform::schema_type( (string) get_post_meta( (int) $post_id, '_yoast_wpseo_schema_article_type', true ) );
		if ( '' !== $schema ) {
			$values['schema_type'] = $schema;
		}
		return array(
			'values' => $values,
			'notes'  => $notes,
		);
	}

	/**
	 * Term values from the wpseo_taxonomy_meta option.
	 *
	 * @return array<int, array<string, string>>
	 */
	public function term_values() {
		$option = get_option( 'wpseo_taxonomy_meta' );
		$out    = array();
		if ( ! is_array( $option ) ) {
			return $out;
		}
		foreach ( $option as $terms ) {
			if ( ! is_array( $terms ) ) {
				continue;
			}
			foreach ( $terms as $term_id => $meta ) {
				if ( ! is_array( $meta ) ) {
					continue;
				}
				$values = array();
				if ( ! empty( $meta['wpseo_title'] ) ) {
					$values['title'] = Transform::template( (string) $meta['wpseo_title'], 'yoast' )['value'];
				}
				if ( ! empty( $meta['wpseo_desc'] ) ) {
					$values['description'] = Transform::template( (string) $meta['wpseo_desc'], 'yoast' )['value'];
				}
				if ( ! empty( $meta['wpseo_canonical'] ) ) {
					$values['canonical'] = (string) $meta['wpseo_canonical'];
				}
				if ( ! empty( $meta['wpseo_noindex'] ) ) {
					$noindex = Transform::yoast_term_noindex( (string) $meta['wpseo_noindex'] );
					if ( '' !== $noindex ) {
						$values['robots_index'] = $noindex;
					}
				}
				$values = Transform::non_empty( $values );
				if ( $values ) {
					$out[ (int) $term_id ] = $values;
				}
			}
		}
		return $out;
	}

	/**
	 * Yoast Premium redirects (plain and regex).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function redirects() {
		$out = array();
		foreach ( array( 'wpseo-premium-redirects-base' ) as $option ) {
			$rows = get_option( $option );
			if ( ! is_array( $rows ) ) {
				continue;
			}
			foreach ( $rows as $row ) {
				if ( ! is_array( $row ) || empty( $row['origin'] ) ) {
					continue;
				}
				$regex = isset( $row['format'] ) && 'regex' === $row['format'];
				$out[] = array(
					'source'      => $regex ? (string) $row['origin'] : '/' . ltrim( (string) $row['origin'], '/' ),
					'target'      => isset( $row['url'] ) ? (string) $row['url'] : '',
					'status_code' => isset( $row['type'] ) ? (int) $row['type'] : 301,
					'match_type'  => $regex ? 'regex' : 'exact',
					'query_mode'  => 'ignore',
					'note'        => 'Imported from Yoast SEO Premium',
				);
			}
		}
		return $out;
	}
}
