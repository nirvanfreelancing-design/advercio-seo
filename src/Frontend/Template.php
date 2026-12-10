<?php
/**
 * Title/description template variables. Pure (no WordPress dependency).
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Frontend;

/**
 * Replaces %var% tokens and normalises whitespace/separators.
 */
class Template {

	/**
	 * Render a template.
	 *
	 * @param string                $template Template, e.g. "%title% %sep% %sitename%".
	 * @param array<string, string> $vars     Variables without % delimiters.
	 * @return string
	 */
	public static function render( $template, array $vars ) {
		$out = preg_replace_callback(
			'/%([a-z_]+)%/',
			static function ( $m ) use ( $vars ) {
				return isset( $vars[ $m[1] ] ) ? (string) $vars[ $m[1] ] : '';
			},
			(string) $template
		);
		$out = trim( (string) preg_replace( '/\s+/u', ' ', (string) $out ) );

		// Remove dangling separators left by empty variables.
		if ( isset( $vars['sep'] ) && '' !== $vars['sep'] ) {
			$sep = preg_quote( $vars['sep'], '/' );
			$out = (string) preg_replace( '/^(?:' . $sep . '\s*)+|(?:\s*' . $sep . ')+$/u', '', $out );
			$out = (string) preg_replace( '/(?:' . $sep . '\s*){2,}/u', $vars['sep'] . ' ', $out );
		}
		return trim( $out );
	}

	/**
	 * Build a description from content: strips tags/shortcodes, cuts on word boundary.
	 *
	 * @param string $text  Raw content.
	 * @param int    $limit Character limit.
	 * @return string
	 */
	public static function excerpt( $text, $limit = 155 ) {
		$text = (string) preg_replace( '#<!--\s*wp:(?:core-)?embed\b.*?<!--\s*/wp:(?:core-)?embed\S*\s*-->#s', ' ', (string) $text ); // Embed blocks.
		$text = (string) preg_replace( '#<(script|style|iframe|video|audio|object)\b[^>]*>.*?</\1>#is', ' ', $text );
		$text = (string) preg_replace( '#^[ \t]*(?:<p>)?\s*https?://\S+\s*(?:</p>)?[ \t]*$#mi', ' ', $text ); // URLs on their own line (oEmbed).
		$text = (string) preg_replace( '/\[[^\]]*\]/', ' ', $text );
		$text = (string) preg_replace( '#<(?:/?(?:p|div|h[1-6]|li|ul|ol|blockquote|tr|td|th|figcaption|section|article)\b[^>]*|br\s*/?)>#i', ' ', $text );
		$text = html_entity_decode( strip_tags( $text ), ENT_QUOTES, 'UTF-8' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- pure class, no WP dependency.
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		if ( mb_strlen( $text, 'UTF-8' ) <= $limit ) {
			return $text;
		}
		$cut   = mb_substr( $text, 0, $limit, 'UTF-8' );
		$space = mb_strrpos( $cut, ' ', 0, 'UTF-8' );
		if ( false !== $space && $space > $limit * 0.6 ) {
			$cut = mb_substr( $cut, 0, $space, 'UTF-8' );
		}
		return rtrim( $cut, ' ,;:-–—।' ) . '…';
	}
}
