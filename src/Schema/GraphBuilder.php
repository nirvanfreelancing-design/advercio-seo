<?php
/**
 * JSON-LD @graph builder with an extensible piece registry.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Schema;

use Advercio\SEO\Core\Settings;
use Advercio\SEO\Frontend\Breadcrumbs;
use Advercio\SEO\Frontend\Context;
use Advercio\SEO\Meta\AuthorProfile;
use Advercio\SEO\Meta\Meta;
use Advercio\SEO\Sitemaps\Sitemaps;

defined( 'ABSPATH' ) || exit;

/**
 * Builds one connected @graph per page. Pieces reference each other by @id.
 */
class GraphBuilder {

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Context.
	 *
	 * @var Context
	 */
	private $ctx;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 * @param Context  $ctx      Context.
	 */
	public function __construct( Settings $settings, Context $ctx ) {
		$this->settings = $settings;
		$this->ctx      = $ctx;
	}

	/**
	 * Stable @id helpers.
	 *
	 * @param string $fragment Fragment.
	 * @param string $base     Base URL.
	 * @return string
	 */
	public static function id( $fragment, $base = '' ) {
		$base = '' !== $base ? $base : home_url( '/' );
		return $base . '#' . $fragment;
	}

	/**
	 * Build the graph.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function build() {
		$pieces = array(
			'publisher'  => array( $this, 'publisher' ),
			'website'    => array( $this, 'website' ),
			'image'      => array( $this, 'primary_image' ),
			'webpage'    => array( $this, 'webpage' ),
			'breadcrumb' => array( $this, 'breadcrumb' ),
			'author'     => array( $this, 'author' ),
			'article'    => array( $this, 'article' ),
			'videos'     => array( $this, 'videos' ),
		);

		/**
		 * Filter schema piece providers. Each provider is a callable returning an array or null.
		 *
		 * @param array<string, callable> $pieces Providers keyed by id.
		 * @param GraphBuilder            $builder Builder.
		 */
		$pieces = (array) apply_filters( 'advercio_seo_schema_pieces', $pieces, $this );

		$graph = array();
		foreach ( $pieces as $id => $provider ) {
			if ( ! is_callable( $provider ) ) {
				continue;
			}
			$piece = call_user_func( $provider );
			if ( 'videos' === $id && is_array( $piece ) ) {
				$graph = array_merge( $graph, array_values( $piece ) ); // Several pieces.
			} elseif ( is_array( $piece ) && ! empty( $piece ) ) {
				$graph[] = $piece;
			}
		}

		/**
		 * Filter the final graph.
		 *
		 * @param array<int, array<string, mixed>> $graph Graph.
		 */
		return array_values( (array) apply_filters( 'advercio_seo_schema_graph', $graph ) );
	}

	/**
	 * Organization or Person representing the site.
	 *
	 * @return array<string, mixed>|null
	 */
	public function publisher() {
		$s       = $this->settings;
		$sameas  = array_values( array_filter( array_map( 'esc_url_raw', array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $s->get( 'social_profiles' ) ) ) ) ) );
		if ( 'person' === $s->get( 'site_represents' ) ) {
			$name = (string) $s->get( 'person_name' );
			if ( '' === $name ) {
				return null;
			}
			$piece = array(
				'@type' => array( 'Person', 'Organization' ),
				'@id'   => self::id( 'publisher' ),
				'name'  => $name,
			);
		} else {
			$name  = (string) $s->get( 'organization_name' );
			$name  = '' !== $name ? $name : wp_strip_all_tags( get_bloginfo( 'name' ) );
			$piece = array(
				'@type' => 'Organization',
				'@id'   => self::id( 'publisher' ),
				'name'  => $name,
				'url'   => home_url( '/' ),
			);
			$logo  = (string) $s->get( 'organization_logo' );
			if ( '' === $logo && has_custom_logo() ) {
				$logo = (string) wp_get_attachment_image_url( (int) get_theme_mod( 'custom_logo' ), 'full' );
			}
			if ( '' !== $logo ) {
				$piece['logo'] = array(
					'@type' => 'ImageObject',
					'@id'   => self::id( 'logo' ),
					'url'   => $logo,
				);
			}
		}
		if ( $sameas ) {
			$piece['sameAs'] = $sameas;
		}
		return $piece;
	}

	/**
	 * WebSite with SearchAction.
	 *
	 * @return array<string, mixed>
	 */
	public function website() {
		$piece = array(
			'@type'      => 'WebSite',
			'@id'        => self::id( 'website' ),
			'url'        => home_url( '/' ),
			'name'       => wp_strip_all_tags( get_bloginfo( 'name' ) ),
			'inLanguage' => get_bloginfo( 'language' ),
			'publisher'  => array( '@id' => self::id( 'publisher' ) ),
		);
		$tagline = wp_strip_all_tags( get_bloginfo( 'description' ) );
		if ( '' !== $tagline ) {
			$piece['description'] = $tagline;
		}
		if ( is_front_page() ) {
			$piece['potentialAction'] = array(
				'@type'       => 'SearchAction',
				'target'      => array(
					'@type'       => 'EntryPoint',
					'urlTemplate' => home_url( '/?s={search_term_string}' ),
				),
				'query-input' => 'required name=search_term_string',
			);
		}
		return $piece;
	}

	/**
	 * Current page URL used as base for page-level ids.
	 *
	 * @return string
	 */
	private function page_url() {
		$canon = $this->ctx->canonical();
		if ( '' !== $canon ) {
			return $canon;
		}
		$post = $this->ctx->post();
		return $post ? (string) get_permalink( $post ) : '';
	}

	/**
	 * Primary image.
	 *
	 * @return array<string, mixed>|null
	 */
	public function primary_image() {
		$img = $this->ctx->image();
		$url = $this->page_url();
		if ( ! $img || '' === $url || ! $this->ctx->post() ) {
			return null;
		}
		$piece = array(
			'@type'      => 'ImageObject',
			'@id'        => self::id( 'primaryimage', $url ),
			'url'        => $img['url'],
			'contentUrl' => $img['url'],
		);
		if ( $img['width'] && $img['height'] ) {
			$piece['width']  = $img['width'];
			$piece['height'] = $img['height'];
		}
		if ( '' !== $img['alt'] ) {
			$piece['caption'] = $img['alt'];
		}
		return $piece;
	}

	/**
	 * WebPage (or CollectionPage/SearchResultsPage).
	 *
	 * @return array<string, mixed>|null
	 */
	public function webpage() {
		$url = $this->page_url();
		if ( '' === $url || is_404() ) {
			return null;
		}
		$type = 'WebPage';
		if ( is_search() ) {
			$type = 'SearchResultsPage';
		} elseif ( is_archive() || ( is_home() && ! is_front_page() ) ) {
			$type = 'CollectionPage';
		}
		$title = $this->ctx->title();
		$piece = array(
			'@type'      => $type,
			'@id'        => self::id( 'webpage', $url ),
			'url'        => $url,
			'name'       => '' !== $title ? $title : wp_get_document_title(),
			'isPartOf'   => array( '@id' => self::id( 'website' ) ),
			'inLanguage' => get_bloginfo( 'language' ),
		);
		$desc = $this->ctx->description();
		if ( '' !== $desc ) {
			$piece['description'] = $desc;
		}
		$post = $this->ctx->post();
		if ( $post && is_singular() ) {
			$piece['datePublished'] = (string) get_post_time( 'c', true, $post );
			$piece['dateModified']  = (string) get_post_modified_time( 'c', true, $post );
			if ( $this->ctx->image() ) {
				$piece['primaryImageOfPage'] = array( '@id' => self::id( 'primaryimage', $url ) );
			}
		}
		if ( ! is_front_page() && $this->settings->get( 'breadcrumbs_enabled' ) ) {
			$piece['breadcrumb'] = array( '@id' => self::id( 'breadcrumb', $url ) );
		}
		return $piece;
	}

	/**
	 * BreadcrumbList.
	 *
	 * @return array<string, mixed>|null
	 */
	public function breadcrumb() {
		$url = $this->page_url();
		if ( '' === $url || is_front_page() || is_404() || ! $this->settings->get( 'breadcrumbs_enabled' ) ) {
			return null;
		}
		$items = Breadcrumbs::trail();
		if ( count( $items ) < 2 ) {
			return null;
		}
		$list = array();
		$last = count( $items ) - 1;
		foreach ( $items as $i => $item ) {
			$entry = array(
				'@type'    => 'ListItem',
				'position' => $i + 1,
				'name'     => $item['name'],
			);
			// Google: the last item may omit "item".
			if ( $i !== $last && '' !== $item['url'] ) {
				$entry['item'] = $item['url'];
			}
			$list[] = $entry;
		}
		return array(
			'@type'           => 'BreadcrumbList',
			'@id'             => self::id( 'breadcrumb', $url ),
			'itemListElement' => $list,
		);
	}

	/**
	 * Resolve the article schema type for a post, or '' when not eligible.
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	public function article_type( \WP_Post $post ) {
		$override = (string) Meta::post( $post->ID, 'schema_type' );
		if ( 'none' === $override || 'WebPage' === $override ) {
			return '';
		}
		if ( '' !== $override ) {
			return $override;
		}
		if ( $this->settings->get( 'news_enabled' ) && in_array( $post->post_type, (array) $this->settings->get( 'news_schema_post_types' ), true ) ) {
			return 'NewsArticle';
		}
		if ( 'post' === $post->post_type ) {
			return (string) $this->settings->get( 'schema_article_type' );
		}
		return '';
	}

	/**
	 * Author Person.
	 *
	 * @return array<string, mixed>|null
	 */
	public function author() {
		$post = $this->ctx->post();
		if ( ! $post || ! is_singular() || '' === $this->article_type( $post ) ) {
			return null;
		}
		$user = get_userdata( (int) $post->post_author );
		if ( ! $user ) {
			return null;
		}
		$piece = array(
			'@type' => 'Person',
			'@id'   => self::id( 'author-' . $user->ID ),
			'name'  => $user->display_name,
			'url'   => get_author_posts_url( $user->ID ),
		);
		return array_merge( $piece, AuthorProfile::schema_properties( $user ) );
	}

	/**
	 * VideoObject pieces for videos embedded in the post (Video SEO setting). uploadDate is the
	 * post's publication date: the date the video appeared on this page, since nothing is fetched
	 * from video platforms.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function videos() {
		$post = $this->ctx->post();
		if ( ! $this->settings->get( 'video_seo' ) || ! $post || ! is_singular() || 'publish' !== $post->post_status ) {
			return array();
		}
		$url = $this->page_url();
		if ( '' === $url ) {
			return array();
		}
		$out = array();
		foreach ( Sitemaps::post_videos( $post ) as $i => $video ) {
			$piece = array(
				'@type'        => 'VideoObject',
				'@id'          => self::id( 'video-' . ( $i + 1 ), $url ),
				'isPartOf'     => array( '@id' => self::id( 'webpage', $url ) ),
				'name'         => $video['title'],
				'description'  => $video['description'],
				'thumbnailUrl' => array( $video['thumbnail'] ),
				'uploadDate'   => (string) get_post_time( 'c', true, $post ),
			);
			if ( '' !== $video['content_loc'] ) {
				$piece['contentUrl'] = $video['content_loc'];
			}
			if ( '' !== $video['player_loc'] ) {
				$piece['embedUrl'] = $video['player_loc'];
			}
			$out[] = $piece;
		}
		return $out;
	}

	/**
	 * Article / NewsArticle / BlogPosting — only for published, titled posts.
	 *
	 * @return array<string, mixed>|null
	 */
	public function article() {
		$post = $this->ctx->post();
		if ( ! $post || ! is_singular() || 'publish' !== $post->post_status ) {
			return null;
		}
		$type = $this->article_type( $post );
		$url  = $this->page_url();
		if ( '' === $type || '' === $url ) {
			return null;
		}
		$headline = wp_strip_all_tags( get_the_title( $post ) );
		if ( '' === $headline ) {
			return null; // Not eligible without a headline.
		}
		$piece = array(
			'@type'            => $type,
			'@id'              => self::id( 'article', $url ),
			'isPartOf'         => array( '@id' => self::id( 'webpage', $url ) ),
			'mainEntityOfPage' => array( '@id' => self::id( 'webpage', $url ) ),
			'headline'         => mb_substr( $headline, 0, 110, 'UTF-8' ),
			'datePublished'    => (string) get_post_time( 'c', true, $post ),
			'dateModified'     => (string) get_post_modified_time( 'c', true, $post ),
			'author'           => array( '@id' => self::id( 'author-' . (int) $post->post_author ) ),
			'publisher'        => array( '@id' => self::id( 'publisher' ) ),
			'inLanguage'       => get_bloginfo( 'language' ),
		);
		$desc = $this->ctx->description();
		if ( '' !== $desc ) {
			$piece['description'] = $desc;
		}
		if ( $this->ctx->image() ) {
			$piece['image'] = array( '@id' => self::id( 'primaryimage', $url ) );
		}
		$cats = get_the_category( $post->ID );
		if ( $cats ) {
			$piece['articleSection'] = wp_list_pluck( $cats, 'name' );
		}
		$tags = get_the_tags( $post->ID );
		if ( $tags && ! is_wp_error( $tags ) ) {
			$piece['keywords'] = wp_list_pluck( $tags, 'name' );
		}
		$words = Validator::word_count( (string) $post->post_content );
		if ( $words > 0 ) {
			$piece['wordCount'] = $words;
		}
		return $piece;
	}
}
