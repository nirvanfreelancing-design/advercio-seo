<?php
/**
 * Breadcrumb trail builder, shortcode and template tag.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Frontend;

use Advercio\SEO\Core\AbstractModule;
use Advercio\SEO\Meta\Meta;
use Advercio\SEO\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Breadcrumbs. Themes print them with advercio_seo_breadcrumbs() or [advercio_breadcrumbs].
 */
class Breadcrumbs extends AbstractModule {

	/**
	 * Module id.
	 *
	 * @return string
	 */
	public function id() {
		return 'breadcrumbs';
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_shortcode( 'advercio_breadcrumbs', array( __CLASS__, 'render' ) );
	}

	/**
	 * Build the trail for the current request.
	 *
	 * @return array<int, array{name:string,url:string}>
	 */
	public static function trail() {
		$settings = Plugin::instance()->settings();
		$home     = (string) $settings->get( 'breadcrumbs_home_label' );
		$items    = array(
			array(
				'name' => '' !== $home ? $home : __( 'Home', 'advercio-seo' ),
				'url'  => home_url( '/' ),
			),
		);

		if ( is_front_page() ) {
			return $items;
		}

		if ( is_singular() ) {
			$post = get_queried_object();
			if ( ! $post instanceof \WP_Post ) {
				return $items;
			}
			if ( 'post' === $post->post_type ) {
				$cats = get_the_category( $post->ID );
				if ( $cats ) {
					$primary = $cats[0];
					foreach ( array_reverse( get_ancestors( $primary->term_id, 'category', 'taxonomy' ) ) as $ancestor_id ) {
						$ancestor = get_term( $ancestor_id, 'category' );
						if ( $ancestor instanceof \WP_Term ) {
							$items[] = array(
								'name' => $ancestor->name,
								'url'  => (string) get_term_link( $ancestor ),
							);
						}
					}
					$items[] = array(
						'name' => $primary->name,
						'url'  => (string) get_term_link( $primary ),
					);
				}
			} elseif ( is_post_type_hierarchical( $post->post_type ) ) {
				foreach ( array_reverse( get_post_ancestors( $post ) ) as $ancestor_id ) {
					$items[] = array(
						'name' => self::post_label( (int) $ancestor_id ),
						'url'  => (string) get_permalink( $ancestor_id ),
					);
				}
			} else {
				$obj = get_post_type_object( $post->post_type );
				if ( $obj && $obj->has_archive ) {
					$items[] = array(
						'name' => $obj->labels->name,
						'url'  => (string) get_post_type_archive_link( $post->post_type ),
					);
				}
			}
			$items[] = array(
				'name' => self::post_label( $post->ID ),
				'url'  => (string) get_permalink( $post ),
			);
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof \WP_Term ) {
				foreach ( array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) as $ancestor_id ) {
					$ancestor = get_term( $ancestor_id, $term->taxonomy );
					if ( $ancestor instanceof \WP_Term ) {
						$items[] = array(
							'name' => $ancestor->name,
							'url'  => (string) get_term_link( $ancestor ),
						);
					}
				}
				$items[] = array(
					'name' => $term->name,
					'url'  => (string) get_term_link( $term ),
				);
			}
		} elseif ( is_search() ) {
			$items[] = array(
				/* translators: %s search query */
				'name' => sprintf( __( 'Search results for “%s”', 'advercio-seo' ), get_search_query() ),
				'url'  => '',
			);
		} elseif ( is_author() ) {
			$items[] = array(
				'name' => get_the_author_meta( 'display_name', (int) get_queried_object_id() ),
				'url'  => get_author_posts_url( (int) get_queried_object_id() ),
			);
		} elseif ( is_post_type_archive() ) {
			$items[] = array(
				'name' => post_type_archive_title( '', false ),
				'url'  => (string) get_post_type_archive_link( (string) get_query_var( 'post_type' ) ),
			);
		} elseif ( is_home() ) {
			$page_id = (int) get_option( 'page_for_posts' );
			if ( $page_id ) {
				$items[] = array(
					'name' => self::post_label( $page_id ),
					'url'  => (string) get_permalink( $page_id ),
				);
			}
		} elseif ( is_404() ) {
			$items[] = array(
				'name' => __( 'Page not found', 'advercio-seo' ),
				'url'  => '',
			);
		}

		/**
		 * Filter breadcrumb items.
		 *
		 * @param array<int, array{name:string,url:string}> $items Items.
		 */
		return (array) apply_filters( 'advercio_seo_breadcrumbs', $items );
	}

	/**
	 * Breadcrumb label for a post (custom breadcrumb title wins).
	 *
	 * @param int $post_id Post.
	 * @return string
	 */
	private static function post_label( $post_id ) {
		$custom = (string) Meta::post( $post_id, 'breadcrumb_title' );
		return '' !== $custom ? $custom : wp_strip_all_tags( get_the_title( $post_id ) );
	}

	/**
	 * Render HTML.
	 *
	 * @return string
	 */
	public static function render() {
		$settings = Plugin::instance()->settings();
		if ( ! $settings->get( 'breadcrumbs_enabled' ) ) {
			return '';
		}
		$items = self::trail();
		if ( count( $items ) < 2 ) {
			return '';
		}
		$sep   = '<span class="advercio-breadcrumbs__sep" aria-hidden="true">' . esc_html( (string) $settings->get( 'breadcrumbs_separator' ) ) . '</span>';
		$parts = array();
		$last  = count( $items ) - 1;
		foreach ( $items as $i => $item ) {
			if ( $i === $last || '' === $item['url'] ) {
				$parts[] = '<span class="advercio-breadcrumbs__current" aria-current="page">' . esc_html( $item['name'] ) . '</span>';
			} else {
				$parts[] = '<a href="' . esc_url( $item['url'] ) . '">' . esc_html( $item['name'] ) . '</a>';
			}
		}
		return '<nav class="advercio-breadcrumbs" aria-label="' . esc_attr__( 'Breadcrumb', 'advercio-seo' ) . '">' . implode( ' ' . $sep . ' ', $parts ) . '</nav>';
	}
}
