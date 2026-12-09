<?php
/**
 * Editorial pre-publication checklist. Pure PHP.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Newsroom;

use Advercio\SEO\Analysis\Text;

/**
 * Each item is tagged with its basis: "google-doc" for documented Google requirements or
 * guidance, "best-practice" for general editorial recommendations.
 */
class EditorialChecklist {

	/**
	 * Evaluate.
	 *
	 * @param array{headline?:string,seo_title?:string,description?:string,content?:string,author_name?:string,has_publisher?:bool,image_width?:int,image_height?:int,has_image?:bool,image_alt?:string,internal_links?:int,duplicates?:array<int,string>,categories?:int,modified_after_publish?:bool,correction_note?:string} $d Data.
	 * @return array<int, array{id:string,status:string,basis:string,message:string}>
	 */
	public static function evaluate( array $d ) {
		$items = array();
		$add   = static function ( $id, $ok, $basis, $message, $warn_only = false ) use ( &$items ) {
			$items[] = array(
				'id'      => $id,
				'status'  => $ok ? 'pass' : ( $warn_only ? 'warn' : 'fail' ),
				'basis'   => $basis,
				'message' => $message,
			);
		};

		$headline = isset( $d['headline'] ) ? trim( (string) $d['headline'] ) : '';
		$hl       = Text::length( $headline );
		$add( 'headline_present', '' !== $headline, 'google-doc', '' !== $headline ? 'Headline is set.' : 'Headline is missing.' );
		if ( '' !== $headline ) {
			$add( 'headline_length', $hl <= 110, 'google-doc', $hl <= 110 ? sprintf( 'Headline length %d (≤110 recommended for Article structured data).', $hl ) : sprintf( 'Headline is %d characters; structured data truncates at 110.', $hl ), true );
			$caps = preg_match_all( '/\p{Lu}/u', $headline );
			$letters = max( 1, (int) preg_match_all( '/\p{L}/u', $headline ) );
			$shouty  = $caps / $letters > 0.6 && $letters > 10;
			$exclaim = substr_count( $headline, '!' ) > 1;
			$add( 'headline_style', ! $shouty && ! $exclaim, 'google-doc', ( $shouty || $exclaim ) ? 'Headline uses all-caps or repeated exclamation marks. Google Discover guidance discourages sensational or exaggerated headlines.' : 'Headline avoids sensational styling.', true );
		}

		$desc = isset( $d['description'] ) ? (string) $d['description'] : '';
		$add( 'summary', '' !== trim( $desc ), 'best-practice', '' !== trim( $desc ) ? 'Article summary/meta description written.' : 'Write a meta description that summarises the story accurately.', true );

		$author = isset( $d['author_name'] ) ? trim( (string) $d['author_name'] ) : '';
		$add( 'author', '' !== $author, 'google-doc', '' !== $author ? 'Byline: ' . $author . '.' : 'No author name. Clear bylines support transparency (Google News content policies).' );
		$add( 'publisher', ! empty( $d['has_publisher'] ), 'google-doc', ! empty( $d['has_publisher'] ) ? 'Publisher identity is configured.' : 'Configure the publisher name/logo in Settings → Identity.' );

		$has_image = ! empty( $d['has_image'] );
		$add( 'image', $has_image, 'google-doc', $has_image ? 'Featured image is set.' : 'No featured image. Discover and Top Stories show large images.' );
		if ( $has_image ) {
			$w = isset( $d['image_width'] ) ? (int) $d['image_width'] : 0;
			$large = $w >= 1200;
			$add( 'image_size', $large, 'google-doc', $large ? sprintf( 'Image is %dpx wide (≥1200px recommended for Discover).', $w ) : sprintf( 'Image is %dpx wide; Google recommends images at least 1200px wide for Discover (with max-image-preview:large).', $w ), true );
			$alt = isset( $d['image_alt'] ) ? trim( (string) $d['image_alt'] ) : '';
			$add( 'image_alt', '' !== $alt, 'best-practice', '' !== $alt ? 'Featured image has alt text.' : 'Featured image has no alt text.', true );
		}

		$words = Text::word_count( Text::plain( isset( $d['content'] ) ? (string) $d['content'] : '' ) );
		$add( 'body', $words >= 150, 'best-practice', sprintf( 'Body has %d words.', $words ), true );

		$links = isset( $d['internal_links'] ) ? (int) $d['internal_links'] : 0;
		$add( 'internal_links', $links > 0, 'best-practice', $links > 0 ? sprintf( '%d internal link(s) for context.', $links ) : 'Add links to related coverage on your site.', true );

		$cats = isset( $d['categories'] ) ? (int) $d['categories'] : 0;
		$add( 'section', $cats > 0, 'best-practice', $cats > 0 ? 'Assigned to a section/category.' : 'Assign a section/category.', true );

		$dupes = isset( $d['duplicates'] ) ? (array) $d['duplicates'] : array();
		$add( 'duplicates', empty( $dupes ), 'best-practice', empty( $dupes ) ? 'No other recent article with the same headline.' : 'Recent article(s) with a near-identical headline: ' . implode( '; ', array_slice( $dupes, 0, 3 ) ), true );

		if ( ! empty( $d['modified_after_publish'] ) ) {
			$note = isset( $d['correction_note'] ) ? trim( (string) $d['correction_note'] ) : '';
			$add( 'correction', '' !== $note, 'best-practice', '' !== $note ? 'Correction/update note recorded.' : 'Article was updated after publication. If facts changed, add a correction note for transparency.', true );
		}
		return $items;
	}

	/**
	 * Normalise a headline for duplicate comparison.
	 *
	 * @param string $headline Headline.
	 * @return string
	 */
	public static function fingerprint( $headline ) {
		$h = Text::normalize( $headline );
		$h = (string) preg_replace( '/[^\p{L}\p{M}\p{N}]+/u', ' ', $h );
		return trim( $h );
	}
}
