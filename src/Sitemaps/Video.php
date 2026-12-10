<?php
/**
 * Video detection and video sitemap XML. Pure (no WordPress dependency).
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Sitemaps;

/**
 * Finds YouTube, Vimeo and self-hosted videos in post content and renders the
 * Google video sitemap extension. Nothing is fetched from video platforms: a
 * thumbnail is only used when it is known without a request (YouTube's static
 * thumbnail URL) or supplied by the site (the featured image).
 */
class Video {

	const MAX_PER_POST = 5;

	/**
	 * Detect videos in HTML/block content.
	 *
	 * @param string $html Content.
	 * @param string $host Own host, for self-hosted files ('' = accept any host).
	 * @param string $base Site base URL used for root-relative file paths.
	 * @return array<int, array{provider:string, id:string, player_loc:string, content_loc:string, thumbnail:string}>
	 */
	public static function detect( $html, $host = '', $base = '' ) {
		$html = (string) $html;
		$out  = array();

		// YouTube: embeds, watch URLs, short links, shorts (in iframes, oEmbed lines and embed blocks).
		if ( preg_match_all( '#(?:youtube(?:-nocookie)?\.com/(?:embed/|shorts/|live/|watch\?(?:[^"\'\s<>]*?&(?:amp;)?)?v=)|youtu\.be/)([A-Za-z0-9_-]{11})(?![A-Za-z0-9_-])#i', $html, $m ) ) {
			foreach ( $m[1] as $id ) {
				$out[ 'youtube:' . $id ] = array(
					'provider'    => 'youtube',
					'id'          => $id,
					'player_loc'  => 'https://www.youtube.com/embed/' . $id,
					'content_loc' => '',
					'thumbnail'   => 'https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg',
				);
			}
		}

		// Vimeo: player and page URLs with a numeric id.
		if ( preg_match_all( '#(?:player\.vimeo\.com/video/|(?<![a-z.])vimeo\.com/(?:channels/[^/"\'\s<>]+/)?)([0-9]{6,12})(?![0-9])#i', $html, $m ) ) {
			foreach ( $m[1] as $id ) {
				$out[ 'vimeo:' . $id ] = array(
					'provider'    => 'vimeo',
					'id'          => $id,
					'player_loc'  => 'https://player.vimeo.com/video/' . $id,
					'content_loc' => '',
					'thumbnail'   => '',
				);
			}
		}

		// Self-hosted: <video src>, <source src> and [video mp4|webm|src="…"].
		$files = array();
		if ( preg_match_all( '#<(?:video|source)\b[^>]*?\bsrc\s*=\s*["\']([^"\']+)["\']#i', $html, $m ) ) {
			$files = array_merge( $files, $m[1] );
		}
		if ( preg_match_all( '#\[video\b[^\]]*?\b(?:src|mp4|webm|ogv|m4v|mov)\s*=\s*["\']([^"\']+)["\']#i', $html, $m ) ) {
			$files = array_merge( $files, $m[1] );
		}
		foreach ( $files as $src ) {
			$src = trim( html_entity_decode( (string) $src, ENT_QUOTES, 'UTF-8' ) );
			if ( '' !== $src && '/' === $src[0] && 0 !== strpos( $src, '//' ) && '' !== $base ) {
				$src = rtrim( $base, '/' ) . $src;
			}
			if ( ! preg_match( '#^https?://([^/:?\#]+)[^\s"\'<>]*\.(?:mp4|m4v|webm|ogv|mov)(?:\?[^\s"\'<>]*)?$#i', $src, $parts ) ) {
				continue;
			}
			if ( '' !== $host && strtolower( $parts[1] ) !== strtolower( $host ) ) {
				continue;
			}
			$out[ 'file:' . $src ] = array(
				'provider'    => 'file',
				'id'          => $src,
				'player_loc'  => '',
				'content_loc' => $src,
				'thumbnail'   => '',
			);
		}

		return array_slice( array_values( $out ), 0, self::MAX_PER_POST );
	}

	/**
	 * Complete sitemap/schema entries: every video needs a title, a description and a
	 * thumbnail. Videos without a thumbnail get the post image; without either they are left out.
	 *
	 * @param array<int, array<string, string>> $videos      Detected videos.
	 * @param string                            $title       Post title.
	 * @param string                            $description Description.
	 * @param string                            $image       Post image URL ('' = none).
	 * @return array<int, array<string, string>>
	 */
	public static function complete( array $videos, $title, $description, $image ) {
		$title       = trim( (string) $title );
		$description = trim( (string) $description );
		if ( '' === $title || '' === $description ) {
			return array();
		}
		$out = array();
		foreach ( $videos as $video ) {
			$thumb = '' !== $video['thumbnail'] ? $video['thumbnail'] : (string) $image;
			if ( '' === $thumb ) {
				continue;
			}
			$video['thumbnail']   = $thumb;
			$video['title']       = function_exists( 'mb_substr' ) ? mb_substr( $title, 0, 100, 'UTF-8' ) : substr( $title, 0, 100 );
			$video['description'] = function_exists( 'mb_substr' ) ? mb_substr( $description, 0, 2048, 'UTF-8' ) : substr( $description, 0, 2048 );
			$out[]                = $video;
		}
		return $out;
	}

	/**
	 * Video sitemap XML.
	 *
	 * @param array<int, array{loc:string, date:string, videos:array<int, array<string, string>>}> $pages Pages with videos.
	 * @return string
	 */
	public static function sitemap( array $pages ) {
		$out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:video="http://www.google.com/schemas/sitemap-video/1.1">' . "\n";
		foreach ( $pages as $page ) {
			if ( empty( $page['videos'] ) ) {
				continue;
			}
			$out .= "\t<url>\n\t\t<loc>" . Xml::e( $page['loc'] ) . "</loc>\n";
			foreach ( $page['videos'] as $v ) {
				$out .= "\t\t<video:video>\n";
				$out .= "\t\t\t<video:thumbnail_loc>" . Xml::e( $v['thumbnail'] ) . "</video:thumbnail_loc>\n";
				$out .= "\t\t\t<video:title>" . Xml::e( $v['title'] ) . "</video:title>\n";
				$out .= "\t\t\t<video:description>" . Xml::e( $v['description'] ) . "</video:description>\n";
				if ( '' !== $v['content_loc'] ) {
					$out .= "\t\t\t<video:content_loc>" . Xml::e( $v['content_loc'] ) . "</video:content_loc>\n";
				}
				if ( '' !== $v['player_loc'] ) {
					$out .= "\t\t\t<video:player_loc>" . Xml::e( $v['player_loc'] ) . "</video:player_loc>\n";
				}
				if ( '' !== $page['date'] ) {
					$out .= "\t\t\t<video:publication_date>" . Xml::e( $page['date'] ) . "</video:publication_date>\n";
				}
				$out .= "\t\t</video:video>\n";
			}
			$out .= "\t</url>\n";
		}
		return $out . "</urlset>\n";
	}
}
