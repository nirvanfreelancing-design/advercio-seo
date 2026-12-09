<?php
/**
 * Frontend <head> output: title, description, robots, canonical, Open Graph, Twitter.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Frontend;

use Advercio\SEO\Core\AbstractModule;
use Advercio\SEO\Core\Conflicts;
use Advercio\SEO\Meta\Meta;

defined( 'ABSPATH' ) || exit;

/**
 * Lightweight head output. No assets are enqueued on the frontend.
 */
class Head extends AbstractModule {

	/**
	 * Module id.
	 *
	 * @return string
	 */
	public function id() {
		return 'head';
	}

	/**
	 * Only when no other SEO plugin manages head output.
	 *
	 * @return bool
	 */
	public function is_active() {
		return ! is_admin() && Conflicts::should_output( $this->settings );
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'pre_get_document_title', array( $this, 'filter_title' ), 15 );
		add_filter( 'wp_robots', array( $this, 'filter_robots' ), 20 );
		add_action( 'wp', array( $this, 'replace_core_canonical' ) );
		add_action( 'wp_head', array( $this, 'output' ), 1 );
	}

	/**
	 * Context accessor.
	 *
	 * @return Context
	 */
	private function context() {
		return Context::current( $this->settings );
	}

	/**
	 * Title filter.
	 *
	 * @param string $title Existing.
	 * @return string
	 */
	public function filter_title( $title ) {
		if ( is_feed() ) {
			return $title;
		}
		$ours = $this->context()->title();
		return '' !== $ours ? $ours : $title;
	}

	/**
	 * Robots filter (core wp_robots API, WP 5.7+).
	 *
	 * @param array<string, mixed> $robots Directives.
	 * @return array<string, mixed>
	 */
	public function filter_robots( $robots ) {
		$r = $this->context()->robots();
		if ( ! $r['index'] ) {
			$robots['noindex'] = true;
		}
		if ( ! $r['follow'] ) {
			$robots['nofollow'] = true;
		}
		if ( $this->settings->get( 'max_image_preview_large' ) && empty( $robots['noindex'] ) ) {
			$robots['max-image-preview'] = 'large';
		}
		return $robots;
	}

	/**
	 * Remove core canonical so only one is printed.
	 *
	 * @return void
	 */
	public function replace_core_canonical() {
		remove_action( 'wp_head', 'rel_canonical' );
	}

	/**
	 * Print head tags.
	 *
	 * @return void
	 */
	public function output() {
		$ctx    = $this->context();
		$tags   = array();
		$desc   = $ctx->description();
		$robots = $ctx->robots();
		$canon  = $robots['index'] ? $ctx->canonical() : '';

		if ( '' !== $desc ) {
			$tags[] = sprintf( '<meta name="description" content="%s" />', esc_attr( $desc ) );
		}
		if ( '' !== $canon ) {
			$tags[] = sprintf( '<link rel="canonical" href="%s" />', esc_url( $canon ) );
		}

		$social = $this->social_tags( $ctx, $desc, $canon );
		$tags   = array_merge( $tags, $social );

		/**
		 * Filter the list of head tags (already-escaped HTML strings).
		 *
		 * @param string[] $tags Tags.
		 */
		$tags = (array) apply_filters( 'advercio_seo_head_tags', $tags );

		echo "\n<!-- Advercio SEO " . esc_html( ADVERCIO_SEO_VERSION ) . " -->\n";
		foreach ( $tags as $tag ) {
			echo $tag . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_* above.
		}
		echo "<!-- /Advercio SEO -->\n\n";
	}

	/**
	 * Open Graph + Twitter tags.
	 *
	 * @param Context $ctx   Context.
	 * @param string  $desc  Description.
	 * @param string  $canon Canonical.
	 * @return string[]
	 */
	private function social_tags( Context $ctx, $desc, $canon ) {
		$tags  = array();
		$post  = $ctx->post();
		$title = $ctx->title() ? $ctx->title() : wp_get_document_title();
		$image = $ctx->image();
		$url   = '' !== $canon ? $canon : '';

		$og_title = $post ? wp_strip_all_tags( get_the_title( $post ) ) : $title;
		$og_desc  = $desc;
		$tw_title = '';
		$tw_desc  = '';
		if ( $post ) {
			$custom_t = (string) Meta::post( $post->ID, 'og_title' );
			$custom_d = (string) Meta::post( $post->ID, 'og_description' );
			$og_title = '' !== $custom_t ? $custom_t : $og_title;
			$og_desc  = '' !== $custom_d ? $custom_d : $og_desc;
			$tw_title = (string) Meta::post( $post->ID, 'twitter_title' );
			$tw_desc  = (string) Meta::post( $post->ID, 'twitter_description' );
		}

		if ( $this->settings->get( 'opengraph_enabled' ) ) {
			$locale = get_locale();
			$tags[] = $this->meta_property( 'og:locale', $locale );
			$tags[] = $this->meta_property( 'og:site_name', wp_strip_all_tags( get_bloginfo( 'name' ) ) );
			$tags[] = $this->meta_property( 'og:type', ( $post && is_singular( 'post' ) ) ? 'article' : 'website' );
			$tags[] = $this->meta_property( 'og:title', $og_title );
			if ( '' !== $og_desc ) {
				$tags[] = $this->meta_property( 'og:description', $og_desc );
			}
			if ( '' !== $url ) {
				$tags[] = $this->meta_property( 'og:url', $url, true );
			}
			if ( $image ) {
				$tags[] = $this->meta_property( 'og:image', $image['url'], true );
				if ( $image['width'] && $image['height'] ) {
					$tags[] = $this->meta_property( 'og:image:width', (string) $image['width'] );
					$tags[] = $this->meta_property( 'og:image:height', (string) $image['height'] );
				}
				if ( '' !== $image['alt'] ) {
					$tags[] = $this->meta_property( 'og:image:alt', $image['alt'] );
				}
			}
			if ( $post && is_singular( 'post' ) ) {
				$tags[] = $this->meta_property( 'article:published_time', (string) get_post_time( 'c', true, $post ) );
				$tags[] = $this->meta_property( 'article:modified_time', (string) get_post_modified_time( 'c', true, $post ) );
			}
			$app_id = (string) $this->settings->get( 'facebook_app_id' );
			if ( '' !== $app_id ) {
				$tags[] = $this->meta_property( 'fb:app_id', $app_id );
			}
		}

		if ( $this->settings->get( 'twitter_enabled' ) ) {
			$tags[] = $this->meta_name( 'twitter:card', $image ? 'summary_large_image' : 'summary' );
			if ( '' !== $tw_title ) {
				$tags[] = $this->meta_name( 'twitter:title', $tw_title );
			} elseif ( ! $this->settings->get( 'opengraph_enabled' ) ) {
				$tags[] = $this->meta_name( 'twitter:title', $og_title );
			}
			if ( '' !== $tw_desc ) {
				$tags[] = $this->meta_name( 'twitter:description', $tw_desc );
			}
			$site = ltrim( (string) $this->settings->get( 'twitter_site' ), '@' );
			if ( '' !== $site ) {
				$tags[] = $this->meta_name( 'twitter:site', '@' . $site );
			}
		}
		return $tags;
	}

	/**
	 * Property meta tag.
	 *
	 * @param string $property Property.
	 * @param string $content  Content.
	 * @param bool   $is_url   URL escaping.
	 * @return string
	 */
	private function meta_property( $property, $content, $is_url = false ) {
		return sprintf( '<meta property="%s" content="%s" />', esc_attr( $property ), $is_url ? esc_url( $content ) : esc_attr( $content ) );
	}

	/**
	 * Name meta tag.
	 *
	 * @param string $name    Name.
	 * @param string $content Content.
	 * @return string
	 */
	private function meta_name( $name, $content ) {
		return sprintf( '<meta name="%s" content="%s" />', esc_attr( $name ), esc_attr( $content ) );
	}
}
