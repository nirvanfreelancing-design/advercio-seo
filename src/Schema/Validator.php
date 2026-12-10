<?php
/**
 * Structured-data diagnostics. Pure PHP (no WordPress dependency).
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Schema;

/**
 * Validates a JSON-LD graph against documented required/recommended properties.
 */
class Validator {

	/**
	 * Required / recommended properties per type (based on Google Search Central docs).
	 *
	 * @return array<string, array{required:string[],recommended:string[]}>
	 */
	public static function rules() {
		$article = array(
			'required'    => array( 'headline' ),
			'recommended' => array( 'image', 'datePublished', 'dateModified', 'author', 'publisher' ),
		);
		return array(
			'Article'        => $article,
			'NewsArticle'    => $article,
			'BlogPosting'    => $article,
			'BreadcrumbList' => array(
				'required'    => array( 'itemListElement' ),
				'recommended' => array(),
			),
			'Organization'   => array(
				'required'    => array( 'name' ),
				'recommended' => array( 'url', 'logo' ),
			),
			'WebSite'        => array(
				'required'    => array( 'name', 'url' ),
				'recommended' => array(),
			),
			'ImageObject'    => array(
				'required'    => array( 'url' ),
				'recommended' => array(),
			),
			'VideoObject'    => array(
				'required'    => array( 'name', 'thumbnailUrl', 'uploadDate' ),
				'recommended' => array( 'description' ),
			),
		);
	}

	/**
	 * Validate a graph.
	 *
	 * @param array<int, array<string, mixed>> $graph Graph.
	 * @return array<int, array{severity:string,type:string,message:string}>
	 */
	public static function validate( array $graph ) {
		$issues = array();
		$ids    = array();
		$types  = array();
		$rules  = self::rules();

		foreach ( $graph as $piece ) {
			$piece_types = (array) ( isset( $piece['@type'] ) ? $piece['@type'] : array() );
			if ( empty( $piece_types ) ) {
				$issues[] = array(
					'severity' => 'error',
					'type'     => '?',
					'message'  => 'Piece without @type.',
				);
				continue;
			}
			$type = (string) $piece_types[0];
			if ( isset( $piece['@id'] ) ) {
				if ( isset( $ids[ $piece['@id'] ] ) ) {
					$issues[] = array(
						'severity' => 'error',
						'type'     => $type,
						'message'  => 'Duplicate @id ' . $piece['@id'] . '.',
					);
				}
				$ids[ $piece['@id'] ] = true;
			}
			$types[ $type ] = isset( $types[ $type ] ) ? $types[ $type ] + 1 : 1;

			if ( ! isset( $rules[ $type ] ) ) {
				continue;
			}
			foreach ( $rules[ $type ]['required'] as $prop ) {
				if ( empty( $piece[ $prop ] ) ) {
					$issues[] = array(
						'severity' => 'error',
						'type'     => $type,
						'message'  => "Missing required property \"$prop\".",
					);
				}
			}
			foreach ( $rules[ $type ]['recommended'] as $prop ) {
				if ( empty( $piece[ $prop ] ) ) {
					$issues[] = array(
						'severity' => 'warning',
						'type'     => $type,
						'message'  => "Missing recommended property \"$prop\".",
					);
				}
			}
			if ( in_array( $type, array( 'Article', 'NewsArticle', 'BlogPosting' ), true ) && isset( $piece['headline'] ) && self::length( (string) $piece['headline'] ) > 110 ) {
				$issues[] = array(
					'severity' => 'warning',
					'type'     => $type,
					'message'  => 'Headline longer than 110 characters.',
				);
			}
		}

		foreach ( array( 'Article', 'NewsArticle', 'BlogPosting', 'BreadcrumbList', 'WebSite' ) as $single ) {
			if ( isset( $types[ $single ] ) && $types[ $single ] > 1 ) {
				$issues[] = array(
					'severity' => 'warning',
					'type'     => $single,
					'message'  => "Multiple $single entities on one page.",
				);
			}
		}

		// Dangling references.
		foreach ( self::references( $graph ) as $ref ) {
			if ( ! isset( $ids[ $ref ] ) ) {
				$issues[] = array(
					'severity' => 'warning',
					'type'     => 'reference',
					'message'  => 'Reference to undefined @id ' . $ref . '.',
				);
			}
		}
		return $issues;
	}

	/**
	 * Collect {"@id": x} references that are pure references (single key).
	 *
	 * @param mixed $node Node.
	 * @return string[]
	 */
	private static function references( $node ) {
		$refs = array();
		if ( ! is_array( $node ) ) {
			return $refs;
		}
		if ( 1 === count( $node ) && isset( $node['@id'] ) && is_string( $node['@id'] ) ) {
			return array( $node['@id'] );
		}
		foreach ( $node as $child ) {
			$refs = array_merge( $refs, self::references( $child ) );
		}
		return array_values( array_unique( $refs ) );
	}

	/**
	 * Unicode length.
	 *
	 * @param string $s String.
	 * @return int
	 */
	private static function length( $s ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $s, 'UTF-8' ) : strlen( $s );
	}

	/**
	 * Unicode-aware word count (works for Devanagari).
	 *
	 * @param string $html Content.
	 * @return int
	 */
	public static function word_count( $html ) {
		$text = html_entity_decode( strip_tags( (string) preg_replace( '/\[[^\]]*\]/', ' ', $html ) ), ENT_QUOTES, 'UTF-8' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- pure class, no WP dependency.
		return (int) preg_match_all( '/[\p{L}\p{M}\p{N}]+/u', $text );
	}
}
