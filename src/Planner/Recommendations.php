<?php
/**
 * Rule-based update recommendations for the Content Growth Planner.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Planner;

use Advercio\SEO\Links\InternalLinks;
use Advercio\SEO\Links\LinkMonitor;
use Advercio\SEO\Meta\Meta;

defined( 'ABSPATH' ) || exit;

/**
 * Every recommendation comes from site data with its reason spelled out. No traffic figures
 * are estimated: recommendations that need Search Console data are only made when it exists.
 */
class Recommendations {

	const STALE_DAYS = 365;

	/**
	 * Build the list.
	 *
	 * @param int $per_kind Max items per kind.
	 * @return array<int, array{type:string, post_id:int, reason:string, priority:int}>
	 */
	public static function build( $per_kind = 10 ) {
		$out = array_merge(
			self::cannibalised( $per_kind ),
			self::orphans( $per_kind ),
			self::missing_metadata( $per_kind ),
			self::stale( $per_kind )
		);
		return self::rank( $out );
	}

	/**
	 * Sort by priority (high first), then keep the first recommendation per post and type.
	 *
	 * @param array<int, array{type:string, post_id:int, reason:string, priority:int}> $items Items.
	 * @return array<int, array{type:string, post_id:int, reason:string, priority:int}>
	 */
	public static function rank( array $items ) {
		// Keep input order for ties: usort() is not stable before PHP 8.0.
		foreach ( array_keys( $items ) as $i ) {
			$items[ $i ]['_order'] = $i;
		}
		usort(
			$items,
			static function ( $a, $b ) {
				$cmp = $b['priority'] <=> $a['priority'];
				if ( 0 === $cmp ) {
					$cmp = $b['post_id'] <=> $a['post_id'];
				}
				return 0 !== $cmp ? $cmp : $a['_order'] <=> $b['_order'];
			}
		);
		$seen = array();
		$out  = array();
		foreach ( $items as $item ) {
			$key = $item['type'] . ':' . $item['post_id'];
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			unset( $item['_order'] );
			$seen[ $key ] = true;
			$out[]        = $item;
		}
		return $out;
	}

	/**
	 * Articles that share a focus keyword with a newer article.
	 *
	 * @param int $limit Limit.
	 * @return array<int, array{type:string, post_id:int, reason:string, priority:int}>
	 */
	private static function cannibalised( $limit ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT LOWER(TRIM(m.meta_value)) AS kw, GROUP_CONCAT(p.ID ORDER BY p.post_date DESC) AS ids FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND m.meta_value <> '' AND p.post_status = 'publish' GROUP BY kw HAVING COUNT(*) > 1 ORDER BY COUNT(*) DESC LIMIT %d", Meta::PREFIX . 'focus_keyword', $limit ) );
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$ids    = array_map( 'intval', explode( ',', (string) $row->ids ) );
			$newest = array_shift( $ids );
			foreach ( $ids as $id ) {
				$out[] = array(
					'type'     => 'consolidate',
					'post_id'  => $id,
					/* translators: 1: focus keyword, 2: title of the newer article */
					'reason'   => sprintf( __( 'Shares the focus keyword "%1$s" with the newer "%2$s". Merge, redirect or give each a distinct angle.', 'advercio-seo' ), $row->kw, wp_strip_all_tags( get_the_title( $newest ) ) ),
					'priority' => 80,
				);
			}
		}
		return $out;
	}

	/**
	 * Orphan pages (only once the link index is complete).
	 *
	 * @param int $limit Limit.
	 * @return array<int, array{type:string, post_id:int, reason:string, priority:int}>
	 */
	private static function orphans( $limit ) {
		if ( ! LinkMonitor::state()['last_full'] ) {
			return array();
		}
		$front = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		$out   = array();
		foreach ( InternalLinks::orphans( 1, $limit + 1 )['items'] as $row ) {
			if ( (int) $row['id'] === $front ) {
				continue;
			}
			$out[] = array(
				'type'     => 'links',
				'post_id'  => (int) $row['id'],
				'reason'   => __( 'No other article links to it, so readers and crawlers can only reach it through archives, menus or search.', 'advercio-seo' ),
				'priority' => 60,
			);
		}
		return array_slice( $out, 0, $limit );
	}

	/**
	 * Recent articles without a meta description.
	 *
	 * @param int $limit Limit.
	 * @return array<int, array{type:string, post_id:int, reason:string, priority:int}>
	 */
	private static function missing_metadata( $limit ) {
		global $wpdb;
		$types = Meta::post_types();
		if ( ! $types ) {
			return array();
		}
		$place = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.post_status = 'publish' AND p.post_type IN ($place) AND ( m.meta_value IS NULL OR m.meta_value = '' ) ORDER BY p.post_date DESC LIMIT %d", array_merge( array( Meta::PREFIX . 'description' ), $types, array( $limit ) ) ) );
		$out = array();
		foreach ( array_map( 'intval', (array) $ids ) as $id ) {
			$out[] = array(
				'type'     => 'metadata',
				'post_id'  => $id,
				'reason'   => __( 'No meta description: search engines will pick their own snippet.', 'advercio-seo' ),
				'priority' => 40,
			);
		}
		return $out;
	}

	/**
	 * Evergreen content not updated for a year.
	 *
	 * @param int $limit Limit.
	 * @return array<int, array{type:string, post_id:int, reason:string, priority:int}>
	 */
	private static function stale( $limit ) {
		global $wpdb;
		$types = Meta::post_types();
		if ( ! $types ) {
			return array();
		}
		$place  = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - self::STALE_DAYS * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_modified_gmt FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($place) AND post_modified_gmt < %s ORDER BY post_modified_gmt ASC LIMIT %d", array_merge( $types, array( $cutoff, $limit ) ) ) );
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[] = array(
				'type'     => 'refresh',
				'post_id'  => (int) $row->ID,
				/* translators: %s date of last update */
				'reason'   => sprintf( __( 'Not updated since %s. Check facts, dates and links, then update it if it is still relevant.', 'advercio-seo' ), mysql2date( get_option( 'date_format' ), $row->post_modified_gmt ) ),
				'priority' => 30,
			);
		}
		return $out;
	}
}
