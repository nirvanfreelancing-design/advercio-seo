<?php
/**
 * Rank Math migration source.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Migration;

defined( 'ABSPATH' ) || exit;

/**
 * Reads Rank Math post and term meta (rank_math_*) and the rank_math_redirections table. Read-only.
 */
class RankMathSource implements Source {

	/**
	 * Id.
	 *
	 * @return string
	 */
	public function id() {
		return 'rankmath';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label() {
		return 'Rank Math';
	}

	/**
	 * Direct map: meta key => [Advercio field, is_template].
	 *
	 * @return array<string, array{0:string, 1:bool}>
	 */
	private function direct_map() {
		return array(
			'rank_math_title'                => array( 'title', true ),
			'rank_math_description'          => array( 'description', true ),
			'rank_math_canonical_url'        => array( 'canonical', false ),
			'rank_math_facebook_title'       => array( 'og_title', true ),
			'rank_math_facebook_description' => array( 'og_description', true ),
			'rank_math_facebook_image'       => array( 'og_image', false ),
			'rank_math_twitter_title'        => array( 'twitter_title', true ),
			'rank_math_twitter_description'  => array( 'twitter_description', true ),
			'rank_math_breadcrumb_title'     => array( 'breadcrumb_title', false ),
		);
	}

	/**
	 * Meta keys.
	 *
	 * @return string[]
	 */
	public function post_meta_keys() {
		return array_merge( array_keys( $this->direct_map() ), array( 'rank_math_focus_keyword', 'rank_math_robots', 'rank_math_rich_snippet' ) );
	}

	/**
	 * Convert a direct map for an object.
	 *
	 * @param callable $read  Reads a meta key.
	 * @param string[] $notes Notes (by reference).
	 * @param string[] $only  Limit to these Advercio fields.
	 * @return array<string, string>
	 */
	private function convert( callable $read, array &$notes, array $only = array() ) {
		$values = array();
		foreach ( $this->direct_map() as $key => $def ) {
			if ( $only && ! in_array( $def[0], $only, true ) ) {
				continue;
			}
			$raw = (string) $read( $key );
			if ( '' === trim( $raw ) ) {
				continue;
			}
			if ( $def[1] ) {
				$t = Transform::template( $raw, 'rankmath' );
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
		$robots = $read( 'rank_math_robots' );
		if ( $robots ) {
			$values = array_merge( $values, Transform::non_empty( Transform::robots_list( $robots ) ) );
		}
		return $values;
	}

	/**
	 * Values for one post.
	 *
	 * @param int $post_id Post id.
	 * @return array{values: array<string, string>, notes: string[]}
	 */
	public function post_values( $post_id ) {
		$notes  = array();
		$read   = static function ( $key ) use ( $post_id ) {
			return get_post_meta( (int) $post_id, $key, true );
		};
		$values = $this->convert( $read, $notes );
		$kw     = Transform::keywords( (string) $read( 'rank_math_focus_keyword' ) );
		if ( '' !== $kw['focus'] ) {
			$values['focus_keyword'] = $kw['focus'];
		}
		if ( '' !== $kw['related'] ) {
			$values['related_keywords'] = $kw['related'];
		}
		$snippet = (string) $read( 'rank_math_rich_snippet' );
		if ( 'off' === $snippet ) {
			$values['schema_type'] = 'none';
		} elseif ( 'article' === $snippet ) {
			$type = Transform::schema_type( (string) $read( 'rank_math_snippet_article_type' ) );
			if ( '' !== $type ) {
				$values['schema_type'] = $type;
			}
		}
		return array(
			'values' => $values,
			'notes'  => $notes,
		);
	}

	/**
	 * Term values.
	 *
	 * @return array<int, array<string, string>>
	 */
	public function term_values() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-off migration read.
		$ids = $wpdb->get_col( "SELECT DISTINCT term_id FROM {$wpdb->termmeta} WHERE meta_key IN ('rank_math_title','rank_math_description','rank_math_canonical_url','rank_math_robots') AND meta_value <> ''" );
		$out = array();
		foreach ( array_map( 'intval', (array) $ids ) as $term_id ) {
			$notes  = array();
			$values = $this->convert(
				static function ( $key ) use ( $term_id ) {
					return get_term_meta( $term_id, $key, true );
				},
				$notes,
				array( 'title', 'description', 'canonical' )
			);
			unset( $values['robots_follow'] );
			if ( $values ) {
				$out[ $term_id ] = $values;
			}
		}
		return $out;
	}

	/**
	 * Redirects from the rank_math_redirections table (active rules only).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function redirects() {
		global $wpdb;
		$table = $wpdb->prefix . 'rank_math_redirections';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
			return array();
		}
		$rows = $wpdb->get_results( "SELECT sources, url_to, header_code, status FROM {$table}", ARRAY_A );
		// phpcs:enable
		$out = array();
		foreach ( (array) $rows as $row ) {
			if ( isset( $row['status'] ) && 'active' !== $row['status'] ) {
				continue;
			}
			$sources = maybe_unserialize( $row['sources'] );
			if ( ! is_array( $sources ) ) {
				continue;
			}
			foreach ( $sources as $src ) {
				if ( ! is_array( $src ) || ! isset( $src['pattern'] ) ) {
					continue;
				}
				$rule = Transform::rank_math_source( (string) $src['pattern'], isset( $src['comparison'] ) ? (string) $src['comparison'] : 'exact' );
				if ( ! $rule ) {
					continue;
				}
				$out[] = array_merge(
					$rule,
					array(
						'target'      => (string) $row['url_to'],
						'status_code' => (int) $row['header_code'],
						'query_mode'  => 'ignore',
						'note'        => 'Imported from Rank Math',
					)
				);
			}
		}
		return $out;
	}
}
