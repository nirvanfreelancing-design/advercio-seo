<?php
/**
 * Internal link graph: incoming/outgoing counts, orphans, link opportunities and related posts.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Links;

use Advercio\SEO\Analysis\Text;
use Advercio\SEO\Core\Installer;
use Advercio\SEO\Core\Logger;
use Advercio\SEO\Meta\Meta;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the link index built by LinkMonitor (links in post content only; menus, widgets and
 * theme templates are not counted). Content changes happen only through apply(), one link at
 * a time, after a person with edit rights on the source post approves it.
 */
class InternalLinks {

	/**
	 * Links table.
	 *
	 * @return string
	 */
	private static function table() {
		return Installer::table( 'links' );
	}

	/**
	 * SQL list of tracked post types, prepared.
	 *
	 * @return string
	 */
	private static function types_sql() {
		global $wpdb;
		$types = Meta::post_types();
		if ( ! $types ) {
			return "''";
		}
		// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->prepare( implode( ',', array_fill( 0, count( $types ), '%s' ) ), $types );
	}

	/**
	 * Site totals.
	 *
	 * @return array{posts:int, internal:int, orphans:int, linked:int}
	 */
	public static function stats() {
		global $wpdb;
		$t     = self::table();
		$types = self::types_sql();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$posts    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ({$types})" );
		$internal = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t} WHERE target_id > 0 AND target_id <> post_id" );
		$linked   = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT l.target_id) FROM {$t} l INNER JOIN {$wpdb->posts} p ON p.ID = l.target_id WHERE l.target_id <> l.post_id AND p.post_status = 'publish' AND p.post_type IN ({$types})" );
		// phpcs:enable
		return array(
			'posts'    => $posts,
			'internal' => $internal,
			'linked'   => $linked,
			'orphans'  => max( 0, $posts - $linked ),
		);
	}

	/**
	 * Published posts that no other post links to.
	 *
	 * @param int $page     Page.
	 * @param int $per_page Per page.
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	public static function orphans( $page = 1, $per_page = 30 ) {
		global $wpdb;
		$t     = self::table();
		$types = self::types_sql();
		$from  = "FROM {$wpdb->posts} p WHERE p.post_status = 'publish' AND p.post_type IN ({$types}) AND NOT EXISTS ( SELECT 1 FROM {$t} l WHERE l.target_id = p.ID AND l.post_id <> p.ID )";
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) {$from}" );
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT p.ID AS id, p.post_title AS title, p.post_type AS type, p.post_date AS date, ( SELECT COUNT(*) FROM {$t} o WHERE o.post_id = p.ID AND o.target_id > 0 AND o.target_id <> p.ID ) AS outgoing {$from} ORDER BY p.post_date DESC LIMIT %d OFFSET %d", $per_page, ( max( 1, $page ) - 1 ) * $per_page ), ARRAY_A );
		// phpcs:enable
		return array(
			'items' => $rows,
			'total' => $total,
		);
	}

	/**
	 * Posts ordered by incoming internal links.
	 *
	 * @param int $page     Page.
	 * @param int $per_page Per page.
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	public static function most_linked( $page = 1, $per_page = 30 ) {
		global $wpdb;
		$t     = self::table();
		$types = self::types_sql();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT l.target_id) FROM {$t} l INNER JOIN {$wpdb->posts} p ON p.ID = l.target_id WHERE l.target_id <> l.post_id AND p.post_status = 'publish' AND p.post_type IN ({$types})" );
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT p.ID AS id, p.post_title AS title, p.post_type AS type, COUNT(DISTINCT l.post_id) AS incoming, ( SELECT COUNT(*) FROM {$t} o WHERE o.post_id = p.ID AND o.target_id > 0 AND o.target_id <> p.ID ) AS outgoing FROM {$t} l INNER JOIN {$wpdb->posts} p ON p.ID = l.target_id WHERE l.target_id <> l.post_id AND p.post_status = 'publish' AND p.post_type IN ({$types}) GROUP BY p.ID, p.post_title, p.post_type ORDER BY incoming DESC, p.ID DESC LIMIT %d OFFSET %d", $per_page, ( max( 1, $page ) - 1 ) * $per_page ), ARRAY_A );
		// phpcs:enable
		return array(
			'items' => $rows,
			'total' => $total,
		);
	}

	/**
	 * Incoming and outgoing internal link counts for one post.
	 *
	 * @param int $post_id Post id.
	 * @return array{incoming:int, outgoing:int}
	 */
	public static function counts( $post_id ) {
		global $wpdb;
		$t = self::table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$in  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT l.post_id) FROM {$t} l INNER JOIN {$wpdb->posts} p ON p.ID = l.post_id WHERE l.target_id = %d AND l.post_id <> %d AND p.post_status = 'publish'", $post_id, $post_id ) );
		$out = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE post_id = %d AND target_id > 0 AND target_id <> %d", $post_id, $post_id ) );
		// phpcs:enable
		return array(
			'incoming' => $in,
			'outgoing' => $out,
		);
	}

	/**
	 * Ids of posts that already link to a post.
	 *
	 * @param int $post_id Target.
	 * @return int[]
	 */
	public static function linking_to( $post_id ) {
		global $wpdb;
		$t = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$t} WHERE target_id = %d AND post_id <> %d", $post_id, $post_id ) ) );
	}

	/**
	 * Anchor phrases for a target: focus keyword, related keywords, then the title when it is short.
	 *
	 * @param \WP_Post $post Target post.
	 * @return string[]
	 */
	public static function phrases( $post ) {
		$out   = array();
		$focus = trim( (string) Meta::post( $post->ID, 'focus_keyword' ) );
		if ( '' !== $focus ) {
			$out[] = $focus;
		}
		foreach ( explode( ',', (string) Meta::post( $post->ID, 'related_keywords' ) ) as $kw ) {
			$kw = trim( $kw );
			if ( '' !== $kw ) {
				$out[] = $kw;
			}
		}
		$title = trim( wp_strip_all_tags( get_the_title( $post ) ) );
		if ( '' !== $title && Text::word_count( $title ) <= 6 ) {
			$out[] = $title;
		}
		$uniq = array();
		foreach ( $out as $phrase ) {
			if ( Text::length( $phrase ) >= 3 ) {
				$uniq[ Text::normalize( $phrase ) ] = $phrase;
			}
		}
		return array_slice( array_values( $uniq ), 0, 5 );
	}

	/**
	 * Posts that mention one of the target's phrases in linkable text and don't link to it yet.
	 *
	 * @param int $target_id Target post id.
	 * @param int $limit     Max suggestions.
	 * @return array<int, array{source:int, phrase:string, context:string}>
	 */
	public static function opportunities( $target_id, $limit = 20 ) {
		global $wpdb;
		$target = get_post( $target_id );
		if ( ! $target || 'publish' !== $target->post_status ) {
			return array();
		}
		$skip  = array_merge( array( (int) $target_id ), self::linking_to( $target_id ) );
		$types = self::types_sql();
		$out   = array();
		foreach ( self::phrases( $target ) as $phrase ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ({$types}) AND post_content LIKE %s ORDER BY post_date DESC LIMIT 60", '%' . $wpdb->esc_like( $phrase ) . '%' ) );
			foreach ( array_map( 'intval', (array) $ids ) as $id ) {
				if ( in_array( $id, $skip, true ) || isset( $out[ $id ] ) ) {
					continue;
				}
				$source = get_post( $id );
				$hit    = $source ? Linker::find( (string) $source->post_content, $phrase ) : null;
				if ( null === $hit ) {
					continue;
				}
				$out[ $id ] = array(
					'source'  => $id,
					'phrase'  => $phrase,
					'context' => $hit['context'],
				);
				if ( count( $out ) >= $limit ) {
					break 2;
				}
			}
		}
		return array_values( $out );
	}

	/**
	 * Related published posts to link to from a post, by shared categories/tags and keyword
	 * overlap, excluding posts it already links to.
	 *
	 * @param int $post_id Post id.
	 * @param int $limit   Max results.
	 * @return array<int, array{id:int, score:float}>
	 */
	public static function related( $post_id, $limit = 8 ) {
		global $wpdb;
		$post = get_post( $post_id );
		if ( ! $post ) {
			return array();
		}
		$taxes = array_values( array_intersect( get_object_taxonomies( $post->post_type ), Meta::taxonomies() ) );
		$terms = $taxes ? wp_get_object_terms( $post->ID, $taxes, array( 'fields' => 'ids' ) ) : array();
		$terms = is_wp_error( $terms ) ? array() : array_map( 'intval', $terms );
		$mine  = self::tokens( $post );

		$t       = self::table();
		$types   = self::types_sql();
		$already = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT target_id FROM {$t} WHERE post_id = %d AND target_id > 0", $post->ID ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$candidates = array();
		if ( $terms ) {
			$tax_query = array( 'relation' => 'OR' );
			foreach ( $taxes as $tax ) {
				$tax_query[] = array(
					'taxonomy' => $tax,
					'terms'    => $terms,
				);
			}
			$query      = new \WP_Query(
				array(
					'post_type'           => Meta::post_types(),
					'post_status'         => 'publish',
					'posts_per_page'      => 100,
					'post__not_in'        => array_merge( array( $post->ID ), $already ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in
					'no_found_rows'       => true,
					'ignore_sticky_posts' => true,
					'fields'              => 'ids',
					'tax_query'           => $tax_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				)
			);
			$candidates = array_map( 'intval', $query->posts );
		}
		foreach ( $mine as $token ) {
			if ( count( $candidates ) >= 150 ) {
				break;
			}
			if ( Text::length( $token ) < 4 ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$more       = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ({$types}) AND post_title LIKE %s AND ID <> %d ORDER BY post_date DESC LIMIT 20", '%' . $wpdb->esc_like( $token ) . '%', $post->ID ) );
			$candidates = array_merge( $candidates, array_diff( array_map( 'intval', (array) $more ), $already ) );
		}
		$scored = array();
		foreach ( array_unique( $candidates ) as $id ) {
			$other = get_post( $id );
			if ( ! $other ) {
				continue;
			}
			$oterms = $taxes ? wp_get_object_terms( $id, $taxes, array( 'fields' => 'ids' ) ) : array();
			$oterms = is_wp_error( $oterms ) ? array() : array_map( 'intval', $oterms );
			$score  = Linker::relatedness( $terms, $oterms, $mine, self::tokens( $other ) );
			if ( $score > 0 ) {
				$scored[] = array(
					'id'    => $id,
					'score' => $score,
				);
			}
		}
		usort(
			$scored,
			static function ( $a, $b ) {
				$cmp = $b['score'] <=> $a['score'];
				return 0 !== $cmp ? $cmp : $b['id'] <=> $a['id'];
			}
		);
		return array_slice( $scored, 0, $limit );
	}

	/**
	 * Keyword tokens of a post: title, focus and related keywords.
	 *
	 * @param \WP_Post $post Post.
	 * @return string[]
	 */
	private static function tokens( $post ) {
		return Text::keywords( get_the_title( $post ) . ' ' . Meta::post( $post->ID, 'focus_keyword' ) . ' ' . str_replace( ',', ' ', (string) Meta::post( $post->ID, 'related_keywords' ) ) );
	}

	/**
	 * Insert one approved link: the first safe occurrence of the phrase in the source post
	 * becomes a link to the target. Saved as a normal post update (a revision is kept).
	 *
	 * @param int    $source_id Post that gets the link.
	 * @param int    $target_id Post linked to.
	 * @param string $phrase    Anchor phrase.
	 * @return true|\WP_Error
	 */
	public static function apply( $source_id, $target_id, $phrase ) {
		$source = get_post( $source_id );
		$target = get_post( $target_id );
		if ( ! $source || ! $target || 'publish' !== $target->post_status || $source->ID === $target->ID ) {
			return new \WP_Error( 'advercio_link_invalid', __( 'The posts are no longer available.', 'advercio-seo' ) );
		}
		if ( ! current_user_can( 'edit_post', $source->ID ) ) {
			return new \WP_Error( 'advercio_link_forbidden', __( 'You are not allowed to edit the post that would get the link.', 'advercio-seo' ) );
		}
		if ( in_array( $source->ID, self::linking_to( $target->ID ), true ) ) {
			return new \WP_Error( 'advercio_link_exists', __( 'That post already links to the target.', 'advercio-seo' ) );
		}
		$url  = (string) get_permalink( $target );
		$html = Linker::insert( (string) $source->post_content, $phrase, esc_url_raw( $url ) );
		if ( null === $html ) {
			return new \WP_Error( 'advercio_link_gone', __( 'The phrase is no longer in a place that can be linked. The post may have changed.', 'advercio-seo' ) );
		}
		$result = wp_update_post(
			array(
				'ID'           => $source->ID,
				'post_content' => wp_slash( $html ),
			),
			true
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		LinkMonitor::index_post( $source->ID );
		Logger::log(
			'info',
			'links',
			'Internal link added',
			array(
				'source' => $source->ID,
				'target' => $target->ID,
				'phrase' => $phrase,
				'user'   => get_current_user_id(),
			)
		);
		return true;
	}
}
