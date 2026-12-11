<?php
/**
 * Resolves SEO values for the current request.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Frontend;

use Advercio\SEO\Core\Settings;
use Advercio\SEO\Meta\Meta;

defined( 'ABSPATH' ) || exit;

/**
 * Computes title, description, canonical, robots and social data for the main query.
 * Manually configured values always win over generated defaults.
 */
class Context {

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Shared instance.
	 *
	 * @var Context|null
	 */
	private static $instance = null;

	/**
	 * Post the values are resolved for, instead of the main query (see for_post()).
	 *
	 * @var \WP_Post|null
	 */
	private $forced = null;

	/**
	 * Per-request memo.
	 *
	 * @var array<string, mixed>
	 */
	private $memo = array();

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Shared instance for the current request.
	 *
	 * @param Settings $settings Settings.
	 * @return Context
	 */
	public static function current( Settings $settings ) {
		if ( null === self::$instance ) {
			self::$instance = new self( $settings );
			// A new main query (e.g. in tests or sub-requests) invalidates memoised values.
			add_action( 'wp', array( __CLASS__, 'flush' ), 0 );
		}
		return self::$instance;
	}

	/**
	 * A context that resolves values for one post as if it were the queried singular page,
	 * independent of the current request (integrations, builders, previews).
	 *
	 * @param Settings $settings Settings.
	 * @param \WP_Post $post     Post.
	 * @return Context
	 */
	public static function for_post( Settings $settings, \WP_Post $post ) {
		$ctx         = new self( $settings );
		$ctx->forced = $post;
		return $ctx;
	}

	/**
	 * Resolved SEO values for one post, as its singular page would print them.
	 *
	 * @param Settings $settings Settings.
	 * @param \WP_Post $post     Post.
	 * @return array{title:string,description:string,canonical:string,robots:array{index:bool,follow:bool},image:array{url:string,width:int,height:int,alt:string}|null}
	 */
	public static function post_values( Settings $settings, \WP_Post $post ) {
		$ctx    = self::for_post( $settings, $post );
		$robots = $ctx->robots();
		return array(
			'title'       => $ctx->title(),
			'description' => $ctx->description(),
			'canonical'   => $robots['index'] ? $ctx->canonical() : '',
			'robots'      => $robots,
			'image'       => $ctx->image(),
		);
	}

	/**
	 * Conditional tag for the main query, or its equivalent for a forced post.
	 *
	 * @param string $tag Conditional tag function, e.g. "is_singular".
	 * @return bool
	 */
	private function is( $tag ) {
		if ( null === $this->forced ) {
			return (bool) call_user_func( $tag );
		}
		switch ( $tag ) {
			case 'is_singular':
				return true;
			case 'is_front_page':
				return 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === (int) $this->forced->ID;
			case 'is_attachment':
				return 'attachment' === $this->forced->post_type;
			default:
				return false;
		}
	}

	/**
	 * Integer query var of the main query (0 for a forced post).
	 *
	 * @param string $key Query var.
	 * @return int
	 */
	private function query_var( $key ) {
		return null === $this->forced ? (int) get_query_var( $key ) : 0;
	}

	/**
	 * Drop memoised values for the current request.
	 *
	 * @return void
	 */
	public static function flush() {
		if ( null !== self::$instance ) {
			self::$instance->reset();
		}
	}

	/**
	 * Reset memo (tests).
	 *
	 * @return void
	 */
	public function reset() {
		$this->memo = array();
	}

	/**
	 * Memoise helper.
	 *
	 * @param string   $key Key.
	 * @param callable $producer Producer.
	 * @return mixed
	 */
	private function memo( $key, callable $producer ) {
		if ( ! array_key_exists( $key, $this->memo ) ) {
			$this->memo[ $key ] = $producer();
		}
		return $this->memo[ $key ];
	}

	/**
	 * Queried singular post, if any.
	 *
	 * @return \WP_Post|null
	 */
	public function post() {
		if ( null !== $this->forced ) {
			return $this->forced;
		}
		if ( $this->is( 'is_singular' ) ) {
			$post = get_queried_object();
			return $post instanceof \WP_Post ? $post : null;
		}
		if ( $this->is( 'is_home' ) && ! $this->is( 'is_front_page' ) ) {
			$page_id = (int) get_option( 'page_for_posts' );
			$post    = $page_id ? get_post( $page_id ) : null;
			return $post instanceof \WP_Post ? $post : null;
		}
		return null;
	}

	/**
	 * Queried term, if any.
	 *
	 * @return \WP_Term|null
	 */
	public function term() {
		if ( null !== $this->forced ) {
			return null;
		}
		if ( $this->is( 'is_category' ) || $this->is( 'is_tag' ) || $this->is( 'is_tax' ) ) {
			$term = get_queried_object();
			return $term instanceof \WP_Term ? $term : null;
		}
		return null;
	}

	/**
	 * Template variables.
	 *
	 * @return array<string, string>
	 */
	public function vars() {
		return $this->memo(
			'vars',
			function () {
				$post = $this->post();
				$term = $this->term();
				$page = max( 1, $this->query_var( 'paged' ), $this->query_var( 'page' ) );
				return array(
					'sep'      => (string) $this->settings->get( 'title_separator', '–' ),
					'sitename' => wp_strip_all_tags( get_bloginfo( 'name' ) ),
					'tagline'  => wp_strip_all_tags( get_bloginfo( 'description' ) ),
					'title'    => $post ? wp_strip_all_tags( get_the_title( $post ) ) : '',
					'term'     => $term ? $term->name : '',
					'excerpt'  => $post ? Template::excerpt( has_excerpt( $post ) ? $post->post_excerpt : $post->post_content ) : '',
					'page'     => $page > 1 ? sprintf( /* translators: %d page number */ __( 'Page %d', 'advercio-seo' ), $page ) : '',
					'author'   => $post ? get_the_author_meta( 'display_name', (int) $post->post_author ) : '',
				);
			}
		);
	}

	/**
	 * Document title.
	 *
	 * @return string Empty string means "let WordPress decide".
	 */
	public function title() {
		return $this->memo(
			'title',
			function () {
				$vars  = $this->vars();
				$title = '';
				if ( $this->is( 'is_front_page' ) && $this->settings->get( 'home_title' ) ) {
					$title = Template::render( (string) $this->settings->get( 'home_title' ), $vars );
				} elseif ( $this->post() ) {
					$custom = (string) Meta::post( $this->post()->ID, 'title' );
					$title  = Template::render( '' !== $custom ? $custom : (string) $this->settings->get( 'title_format_singular' ), $vars );
				} elseif ( $this->term() ) {
					$custom = (string) Meta::term( $this->term()->term_id, 'title' );
					$title  = Template::render( '' !== $custom ? $custom : (string) $this->settings->get( 'title_format_archive' ), $vars );
				}
				if ( '' !== $title && '' !== $vars['page'] && ( $this->is( 'is_paged' ) || $this->query_var( 'page' ) > 1 ) ) {
					$title .= ' ' . $vars['sep'] . ' ' . $vars['page'];
				}
				/**
				 * Filter the resolved document title.
				 *
				 * @param string $title Title.
				 */
				return (string) apply_filters( 'advercio_seo_title', $title );
			}
		);
	}

	/**
	 * Meta description.
	 *
	 * @return string
	 */
	public function description() {
		return $this->memo(
			'description',
			function () {
				$vars = $this->vars();
				$desc = '';
				if ( $this->is( 'is_front_page' ) ) {
					$desc = (string) $this->settings->get( 'home_description' );
					if ( '' === $desc && $this->post() ) {
						$desc = (string) Meta::post( $this->post()->ID, 'description' );
					}
					if ( '' === $desc ) {
						$desc = $vars['tagline'];
					}
				} elseif ( $this->post() ) {
					$desc = (string) Meta::post( $this->post()->ID, 'description' );
					if ( '' === $desc && $this->settings->get( 'auto_description' ) ) {
						$desc = $vars['excerpt'];
					}
				} elseif ( $this->term() ) {
					$desc = (string) Meta::term( $this->term()->term_id, 'description' );
					if ( '' === $desc && $this->settings->get( 'auto_description' ) ) {
						$desc = Template::excerpt( (string) $this->term()->description );
					}
				}
				$desc = Template::render( $desc, $vars );
				/**
				 * Filter the resolved meta description.
				 *
				 * @param string $desc Description.
				 */
				return (string) apply_filters( 'advercio_seo_description', $desc );
			}
		);
	}

	/**
	 * Canonical URL ('' when the page must not declare one, e.g. noindex or 404).
	 *
	 * @return string
	 */
	public function canonical() {
		return $this->memo(
			'canonical',
			function () {
				$url = '';
				if ( $this->is( 'is_404' ) || $this->is( 'is_search' ) ) {
					$url = '';
				} elseif ( $this->post() && $this->is( 'is_singular' ) ) {
					$custom = (string) Meta::post( $this->post()->ID, 'canonical' );
					$url    = '' !== $custom ? $custom : (string) wp_get_canonical_url( $this->post() );
				} elseif ( $this->is( 'is_front_page' ) ) {
					$url = home_url( '/' );
					$paged = $this->query_var( 'paged' );
					if ( $paged > 1 ) {
						$url = get_pagenum_link( $paged, false );
					}
				} elseif ( $this->is( 'is_home' ) && $this->post() ) {
					$url   = (string) get_permalink( $this->post() );
					$paged = $this->query_var( 'paged' );
					if ( $paged > 1 ) {
						$url = get_pagenum_link( $paged, false );
					}
				} elseif ( $this->term() ) {
					$custom = (string) Meta::term( $this->term()->term_id, 'canonical' );
					$url    = '' !== $custom ? $custom : (string) get_term_link( $this->term() );
					$paged  = $this->query_var( 'paged' );
					if ( '' === $custom && $paged > 1 ) {
						$url = get_pagenum_link( $paged, false );
					}
				} elseif ( $this->is( 'is_post_type_archive' ) ) {
					$url = (string) get_post_type_archive_link( (string) get_query_var( 'post_type' ) );
				} elseif ( $this->is( 'is_author' ) ) {
					$url = get_author_posts_url( (int) get_queried_object_id() );
				}
				if ( is_wp_error( $url ) ) {
					$url = '';
				}
				/**
				 * Filter the canonical URL.
				 *
				 * @param string $url Canonical URL.
				 */
				return (string) apply_filters( 'advercio_seo_canonical', (string) $url );
			}
		);
	}

	/**
	 * Robots directives: ['index' => bool, 'follow' => bool].
	 *
	 * @return array{index:bool,follow:bool}
	 */
	public function robots() {
		return $this->memo(
			'robots',
			function () {
				$index  = true;
				$follow = true;
				$s      = $this->settings;

				if ( $this->is( 'is_search' ) && $s->get( 'noindex_search' ) ) {
					$index = false;
				} elseif ( $this->is( 'is_author' ) && $s->get( 'noindex_author_archives' ) ) {
					$index = false;
				} elseif ( $this->is( 'is_date' ) && $s->get( 'noindex_date_archives' ) ) {
					$index = false;
				} elseif ( $this->is( 'is_attachment' ) && $s->get( 'noindex_attachments' ) ) {
					$index = false;
				} elseif ( $this->is( 'is_404' ) ) {
					$index = false;
				}

				if ( $this->is( 'is_paged' ) && $s->get( 'noindex_paginated' ) ) {
					$index = false;
				}

				if ( $this->post() && $this->is( 'is_singular' ) ) {
					$ri = (string) Meta::post( $this->post()->ID, 'robots_index' );
					$rf = (string) Meta::post( $this->post()->ID, 'robots_follow' );
					if ( 'noindex' === $ri ) {
						$index = false;
					} elseif ( 'index' === $ri ) {
						$index = true;
					}
					if ( 'nofollow' === $rf ) {
						$follow = false;
					} elseif ( 'follow' === $rf ) {
						$follow = true;
					}
				} elseif ( $this->term() ) {
					$ri = (string) Meta::term( $this->term()->term_id, 'robots_index' );
					if ( 'noindex' === $ri ) {
						$index = false;
					} elseif ( 'index' === $ri ) {
						$index = true;
					}
				}

				$robots = array(
					'index'  => $index,
					'follow' => $follow,
				);
				/**
				 * Filter robots directives.
				 *
				 * @param array{index:bool,follow:bool} $robots Directives.
				 */
				return (array) apply_filters( 'advercio_seo_robots', $robots );
			}
		);
	}

	/**
	 * Primary image for social/schema: [url, width, height, alt] or null.
	 *
	 * @return array{url:string,width:int,height:int,alt:string}|null
	 */
	public function image() {
		return $this->memo(
			'image',
			function () {
				$post = $this->post();
				if ( $post ) {
					$custom = (string) Meta::post( $post->ID, 'og_image' );
					if ( '' !== $custom ) {
						return array(
							'url'    => $custom,
							'width'  => 0,
							'height' => 0,
							'alt'    => '',
						);
					}
					$thumb = (int) get_post_thumbnail_id( $post );
					if ( $thumb ) {
						$img = self::attachment_image( $thumb );
						if ( $img ) {
							return $img;
						}
					}
				}
				$default = (string) $this->settings->get( 'default_og_image' );
				if ( '' !== $default ) {
					return array(
						'url'    => $default,
						'width'  => 0,
						'height' => 0,
						'alt'    => '',
					);
				}
				return null;
			}
		);
	}

	/**
	 * Attachment image data.
	 *
	 * @param int $attachment_id Attachment.
	 * @return array{url:string,width:int,height:int,alt:string}|null
	 */
	public static function attachment_image( $attachment_id ) {
		$src = wp_get_attachment_image_src( (int) $attachment_id, 'full' );
		if ( ! $src ) {
			return null;
		}
		return array(
			'url'    => (string) $src[0],
			'width'  => (int) $src[1],
			'height' => (int) $src[2],
			'alt'    => (string) get_post_meta( (int) $attachment_id, '_wp_attachment_image_alt', true ),
		);
	}
}
