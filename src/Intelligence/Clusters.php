<?php
/**
 * Topic clusters from focus keywords, keyword words and tags.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Intelligence;

use Advercio\SEO\Analysis\Text;
use Advercio\SEO\Core\Installer;
use Advercio\SEO\Links\Linker;
use Advercio\SEO\Meta\Meta;

defined( 'ABSPATH' ) || exit;

/**
 * Groups posts whose topic signatures overlap (single-link clustering with a similarity
 * threshold), labels each group with its most shared words and finds the pillar.
 */
class Clusters {

	const CACHE     = 'advercio_seo_clusters';
	const THRESHOLD = 0.34;
	const MAX_POSTS = 2000;

	/**
	 * Cluster items. Pure.
	 *
	 * @param array<int, array{tokens:string[], focus:string}> $items     Post id => signature. Tokens may include "tag:123".
	 * @param float                                            $threshold Minimum Jaccard similarity for an edge.
	 * @return array<int, array{posts:int[], label:string}> Clusters of 2+ posts, largest first.
	 */
	public static function cluster( array $items, $threshold = self::THRESHOLD ) {
		$parent = array();
		foreach ( array_keys( $items ) as $id ) {
			$parent[ $id ] = $id;
		}
		$find = static function ( $x ) use ( &$parent ) {
			while ( $parent[ $x ] !== $x ) {
				$parent[ $x ] = $parent[ $parent[ $x ] ];
				$x            = $parent[ $x ];
			}
			return $x;
		};
		$union = static function ( $a, $b ) use ( &$parent, $find ) {
			$ra = $find( $a );
			$rb = $find( $b );
			if ( $ra !== $rb ) {
				$parent[ max( $ra, $rb ) ] = min( $ra, $rb );
			}
		};

		// Same focus keyword always joins; otherwise compare posts that share at least one token.
		$by_focus = array();
		$by_token = array();
		foreach ( $items as $id => $item ) {
			if ( '' !== $item['focus'] ) {
				$by_focus[ $item['focus'] ][] = $id;
			}
			foreach ( $item['tokens'] as $token ) {
				$by_token[ $token ][] = $id;
			}
		}
		foreach ( $by_focus as $ids ) {
			for ( $i = 1, $n = count( $ids ); $i < $n; $i++ ) {
				$union( $ids[0], $ids[ $i ] );
			}
		}
		$compared = array();
		foreach ( $by_token as $ids ) {
			if ( count( $ids ) > 200 ) {
				continue; // Too common to say anything about a topic.
			}
			for ( $i = 0, $n = count( $ids ); $i < $n; $i++ ) {
				for ( $j = $i + 1; $j < $n; $j++ ) {
					$key = $ids[ $i ] . ':' . $ids[ $j ];
					if ( isset( $compared[ $key ] ) ) {
						continue;
					}
					$compared[ $key ] = true;
					if ( Linker::jaccard( $items[ $ids[ $i ] ]['tokens'], $items[ $ids[ $j ] ]['tokens'] ) >= $threshold ) {
						$union( $ids[ $i ], $ids[ $j ] );
					}
				}
			}
		}

		$groups = array();
		foreach ( array_keys( $items ) as $id ) {
			$groups[ $find( $id ) ][] = $id;
		}
		$out = array();
		foreach ( $groups as $ids ) {
			if ( count( $ids ) < 2 ) {
				continue;
			}
			$out[] = array(
				'posts' => $ids,
				'label' => self::label( $ids, $items ),
			);
		}
		usort(
			$out,
			static function ( $a, $b ) {
				$cmp = count( $b['posts'] ) <=> count( $a['posts'] );
				return 0 !== $cmp ? $cmp : strcmp( $a['label'], $b['label'] );
			}
		);
		return $out;
	}

	/**
	 * Label: the shared focus keyword, else the (up to) three words most posts share.
	 *
	 * @param int[]                                            $ids   Post ids.
	 * @param array<int, array{tokens:string[], focus:string}> $items Signatures.
	 * @return string
	 */
	private static function label( array $ids, array $items ) {
		$focus = array();
		$words = array();
		foreach ( $ids as $id ) {
			if ( '' !== $items[ $id ]['focus'] ) {
				$focus[ $items[ $id ]['focus'] ] = isset( $focus[ $items[ $id ]['focus'] ] ) ? $focus[ $items[ $id ]['focus'] ] + 1 : 1;
			}
			foreach ( $items[ $id ]['tokens'] as $token ) {
				if ( 0 !== strpos( $token, 'tag:' ) ) {
					$words[ $token ] = isset( $words[ $token ] ) ? $words[ $token ] + 1 : 1;
				}
			}
		}
		arsort( $focus );
		if ( $focus && reset( $focus ) > 1 ) {
			return (string) key( $focus );
		}
		uksort(
			$words,
			static function ( $a, $b ) use ( $words ) {
				$cmp = $words[ $b ] <=> $words[ $a ];
				return 0 !== $cmp ? $cmp : strcmp( $a, $b );
			}
		);
		$top = array_slice(
			array_keys(
				array_filter(
					$words,
					static function ( $n ) {
						return $n > 1;
					}
				)
			),
			0,
			3
		);
		return $top ? implode( ', ', $top ) : (string) key( $focus );
	}

	/**
	 * Clusters for the site with pillar and internal link counts (cached for six hours).
	 *
	 * @param bool $fresh Ignore the cache.
	 * @return array<int, array{posts:int[], label:string, pillar:int, links:int}>
	 */
	public static function for_site( $fresh = false ) {
		$cached = $fresh ? false : get_transient( self::CACHE );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		global $wpdb;
		$types = Meta::post_types();
		if ( ! $types ) {
			return array();
		}
		$place = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($place) ORDER BY post_date DESC LIMIT %d", array_merge( $types, array( self::MAX_POSTS ) ) ) );
		$ids  = array_map( 'intval', wp_list_pluck( (array) $rows, 'ID' ) );
		if ( count( $ids ) < 2 ) {
			return array();
		}
		update_meta_cache( 'post', $ids );
		update_object_term_cache( $ids, $types );
		$items = array();
		foreach ( (array) $rows as $row ) {
			$id     = (int) $row->ID;
			$focus  = Text::normalize( (string) Meta::post( $id, 'focus_keyword' ) );
			$tokens = Text::keywords( $row->post_title . ' ' . $focus . ' ' . str_replace( ',', ' ', (string) Meta::post( $id, 'related_keywords' ) ) );
			$tags   = get_the_terms( $id, 'post_tag' );
			if ( is_array( $tags ) ) {
				foreach ( $tags as $tag ) {
					$tokens[] = 'tag:' . $tag->term_id;
				}
			}
			$items[ $id ] = array(
				'tokens' => $tokens,
				'focus'  => $focus,
			);
		}
		$clusters = array_slice( self::cluster( $items ), 0, 50 );
		$table    = Installer::table( 'links' );
		foreach ( $clusters as &$cluster ) {
			$in    = implode( ',', array_map( 'intval', $cluster['posts'] ) );
			// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- ids are integers.
			$cluster['links'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE post_id IN ({$in}) AND target_id IN ({$in}) AND post_id <> target_id" );
			$pillar           = $wpdb->get_var( "SELECT target_id FROM {$table} WHERE target_id IN ({$in}) AND post_id <> target_id GROUP BY target_id ORDER BY COUNT(DISTINCT post_id) DESC, target_id ASC LIMIT 1" );
			// phpcs:enable
			$cluster['pillar'] = $pillar ? (int) $pillar : 0;
		}
		unset( $cluster );
		set_transient( self::CACHE, $clusters, 6 * HOUR_IN_SECONDS );
		return $clusters;
	}
}
