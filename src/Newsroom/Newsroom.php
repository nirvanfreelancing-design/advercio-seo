<?php
/**
 * Newsroom features: update history, duplicate detection, checklist data.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Newsroom;

use Advercio\SEO\Analysis\ContentAnalyzer;
use Advercio\SEO\Core\AbstractModule;
use Advercio\SEO\Meta\Meta;

defined( 'ABSPATH' ) || exit;

/**
 * Newsroom module.
 */
class Newsroom extends AbstractModule {

	const HISTORY_KEY = '_advercio_seo_update_history';

	/**
	 * Module id.
	 *
	 * @return string
	 */
	public function id() {
		return 'newsroom';
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'post_updated', array( $this, 'track_update' ), 10, 3 );
	}

	/**
	 * Is the post type a newsroom type?
	 *
	 * @param string $post_type Type.
	 * @return bool
	 */
	public function is_news_type( $post_type ) {
		return in_array( $post_type, (array) $this->settings->get( 'news_post_types' ), true );
	}

	/**
	 * Record updates to already-published news articles (content/title changes only).
	 *
	 * @param int      $post_id Post id.
	 * @param \WP_Post $after   After.
	 * @param \WP_Post $before  Before.
	 * @return void
	 */
	public function track_update( $post_id, $after, $before ) {
		if ( 'publish' !== $before->post_status || 'publish' !== $after->post_status || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! $this->is_news_type( $after->post_type ) ) {
			return;
		}
		$changed = array();
		if ( $before->post_title !== $after->post_title ) {
			$changed[] = 'headline';
		}
		if ( $before->post_content !== $after->post_content ) {
			$changed[] = 'content';
		}
		if ( ! $changed ) {
			return;
		}
		$history   = get_post_meta( $post_id, self::HISTORY_KEY, true );
		$history   = is_array( $history ) ? $history : array();
		$history[] = array(
			'time'    => gmdate( 'c' ),
			'user'    => get_current_user_id(),
			'changed' => $changed,
		);
		update_post_meta( $post_id, self::HISTORY_KEY, array_slice( $history, -50 ) );
	}

	/**
	 * Update history.
	 *
	 * @param int $post_id Post id.
	 * @return array<int, array{time:string,user:int,changed:string[]}>
	 */
	public static function history( $post_id ) {
		$h = get_post_meta( $post_id, self::HISTORY_KEY, true );
		return is_array( $h ) ? $h : array();
	}

	/**
	 * Recent posts (30 days) with an identical normalised headline.
	 *
	 * @param \WP_Post $post Post.
	 * @return string[] Titles.
	 */
	public static function duplicates( \WP_Post $post ) {
		$fp = EditorialChecklist::fingerprint( $post->post_title );
		if ( '' === $fp ) {
			return array();
		}
		$q   = new \WP_Query(
			array(
				'post_type'              => $post->post_type,
				'post_status'            => array( 'publish', 'future', 'draft', 'pending' ),
				'posts_per_page'         => 300, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- ids only, bounded to 30 days.
				'post__not_in'           => array( $post->ID ),
				'date_query'             => array( array( 'after' => '30 days ago' ) ),
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'fields'                 => 'ids',
			)
		);
		$out = array();
		foreach ( $q->posts as $id ) {
			$title = get_the_title( (int) $id );
			if ( EditorialChecklist::fingerprint( $title ) === $fp ) {
				$out[] = $title . ' (#' . (int) $id . ')';
			}
		}
		return $out;
	}

	/**
	 * Build checklist for a post.
	 *
	 * @param \WP_Post                    $post     Post.
	 * @param \Advercio\SEO\Core\Settings $settings Settings.
	 * @return array<int, array{id:string,status:string,basis:string,message:string}>
	 */
	public static function checklist( \WP_Post $post, $settings ) {
		$thumb = (int) get_post_thumbnail_id( $post );
		$src   = $thumb ? wp_get_attachment_image_src( $thumb, 'full' ) : false;
		$desc  = (string) Meta::post( $post->ID, 'description' );
		$host  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$stats = ContentAnalyzer::analyze(
			array(
				'content'   => $post->post_content,
				'site_host' => $host,
			)
		)['stats'];
		$publisher = 'person' === $settings->get( 'site_represents' ) ? (string) $settings->get( 'person_name' ) : (string) $settings->get( 'organization_name' );
		if ( '' === $publisher && 'person' !== $settings->get( 'site_represents' ) ) {
			$publisher = (string) get_bloginfo( 'name' );
		}
		return EditorialChecklist::evaluate(
			array(
				'headline'               => $post->post_title,
				'description'            => $desc,
				'content'                => $post->post_content,
				'author_name'            => (string) get_the_author_meta( 'display_name', (int) $post->post_author ),
				'has_publisher'          => '' !== trim( (string) $publisher ),
				'has_image'              => (bool) $src,
				'image_width'            => $src ? (int) $src[1] : 0,
				'image_height'           => $src ? (int) $src[2] : 0,
				'image_alt'              => $thumb ? (string) get_post_meta( $thumb, '_wp_attachment_image_alt', true ) : '',
				'internal_links'         => (int) $stats['internal_links'],
				'categories'             => count( wp_get_post_categories( $post->ID ) ),
				'duplicates'             => self::duplicates( $post ),
				'modified_after_publish' => 'publish' === $post->post_status && strtotime( $post->post_modified_gmt ) - strtotime( $post->post_date_gmt ) > 600,
				'correction_note'        => (string) Meta::post( $post->ID, 'correction_note' ),
			)
		);
	}
}
