<?php
/**
 * Rule-based content analysis. Pure PHP (no WordPress dependency), Hindi-aware.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Analysis;

/**
 * Produces transparent, rule-based checks. No synthetic "SEO score" is produced:
 * results are counts of passed / improvable / problem checks, each with its rule.
 */
class ContentAnalyzer {

	const GOOD    = 'good';
	const OK      = 'ok';
	const PROBLEM = 'problem';

	/**
	 * Analyse.
	 *
	 * @param array{title?:string,description?:string,content?:string,keyword?:string,related?:string,slug?:string,site_host?:string,featured_image?:bool} $input Input.
	 * @return array{checks:array<int,array{id:string,group:string,status:string,message:string,source:string}>,summary:array<string,int>,stats:array<string,mixed>}
	 */
	public static function analyze( array $input ) {
		$title   = isset( $input['title'] ) ? (string) $input['title'] : '';
		$desc    = isset( $input['description'] ) ? (string) $input['description'] : '';
		$html    = isset( $input['content'] ) ? (string) $input['content'] : '';
		$keyword = isset( $input['keyword'] ) ? trim( (string) $input['keyword'] ) : '';
		$slug    = isset( $input['slug'] ) ? (string) $input['slug'] : '';
		$host    = isset( $input['site_host'] ) ? strtolower( (string) $input['site_host'] ) : '';

		$text       = Text::plain( $html );
		$words      = Text::word_count( $text );
		$script     = Text::script( $title . ' ' . $text );
		$checks     = array();
		$add        = static function ( $id, $group, $status, $message ) use ( &$checks ) {
			$checks[] = array(
				'id'      => $id,
				'group'   => $group,
				'status'  => $status,
				'message' => $message,
				'source'  => 'rule',
			);
		};

		// Title length (visible characters; Google truncates around ~600px).
		$tlen = Text::length( $title );
		if ( 0 === $tlen ) {
			$add( 'title_length', 'meta', self::PROBLEM, 'SEO title is empty.' );
		} elseif ( $tlen < 30 ) {
			$add( 'title_length', 'meta', self::OK, sprintf( 'SEO title is short (%d characters). 30–60 is a common target.', $tlen ) );
		} elseif ( $tlen > 60 ) {
			$add( 'title_length', 'meta', self::OK, sprintf( 'SEO title is %d characters and may be truncated in results (≈60 is a common limit).', $tlen ) );
		} else {
			$add( 'title_length', 'meta', self::GOOD, sprintf( 'SEO title length is %d characters.', $tlen ) );
		}

		// Description length.
		$dlen = Text::length( $desc );
		if ( 0 === $dlen ) {
			$add( 'description_length', 'meta', self::PROBLEM, 'No meta description. Search engines will generate a snippet from the page.' );
		} elseif ( $dlen < 70 ) {
			$add( 'description_length', 'meta', self::OK, sprintf( 'Meta description is short (%d characters). 70–160 is a common range.', $dlen ) );
		} elseif ( $dlen > 160 ) {
			$add( 'description_length', 'meta', self::OK, sprintf( 'Meta description is %d characters and may be truncated (≈160).', $dlen ) );
		} else {
			$add( 'description_length', 'meta', self::GOOD, sprintf( 'Meta description length is %d characters.', $dlen ) );
		}

		// Headings.
		preg_match_all( '#<h([1-6])\b[^>]*>(.*?)</h\1>#is', $html, $hm, PREG_SET_ORDER );
		$levels = array();
		$heads  = array();
		foreach ( $hm as $h ) {
			$levels[] = (int) $h[1];
			$heads[]  = Text::plain( $h[2] );
		}
		$h1 = count( array_keys( $levels, 1, true ) );
		if ( $h1 > 0 ) {
			$add( 'h1_in_content', 'structure', self::OK, sprintf( 'Content contains %d H1 heading(s). Most themes already print the post title as H1; use H2–H6 in the body.', $h1 ) );
		}
		if ( $words > 300 && empty( $levels ) ) {
			$add( 'subheadings', 'structure', self::OK, 'No subheadings. Long articles are easier to scan with H2/H3 sections.' );
		} elseif ( ! empty( $levels ) ) {
			$skip = false;
			$prev = 1;
			foreach ( $levels as $l ) {
				if ( $l > $prev + 1 ) {
					$skip = true;
				}
				$prev = $l;
			}
			$add( 'heading_order', 'structure', $skip ? self::OK : self::GOOD, $skip ? 'Heading levels skip (e.g. H2 → H4).' : 'Heading hierarchy is consistent.' );
		}

		// Length.
		if ( $words < 150 ) {
			$add( 'content_length', 'content', self::PROBLEM, sprintf( 'Content has %d words. Very short pages rarely satisfy search intent.', $words ) );
		} elseif ( $words < 300 ) {
			$add( 'content_length', 'content', self::OK, sprintf( 'Content has %d words.', $words ) );
		} else {
			$add( 'content_length', 'content', self::GOOD, sprintf( 'Content has %d words.', $words ) );
		}

		// Readability: average sentence length + long paragraphs (works with danda).
		$sentences = Text::sentences( $text );
		$scount    = count( $sentences );
		$avg       = $scount ? $words / $scount : 0;
		if ( $scount >= 3 ) {
			$long = 0;
			foreach ( $sentences as $s ) {
				if ( Text::word_count( $s ) > 25 ) {
					++$long;
				}
			}
			$ratio = $long / $scount;
			if ( $ratio > 0.25 ) {
				$add( 'sentence_length', 'readability', self::OK, sprintf( '%d%% of sentences are longer than 25 words (average %.1f).', (int) round( $ratio * 100 ), $avg ) );
			} else {
				$add( 'sentence_length', 'readability', self::GOOD, sprintf( 'Sentence length is comfortable (average %.1f words).', $avg ) );
			}
		}
		$paras = preg_split( '#</p>|\n\s*\n#i', $html );
		$long_paras = 0;
		foreach ( (array) $paras as $p ) {
			if ( Text::word_count( Text::plain( (string) $p ) ) > 150 ) {
				++$long_paras;
			}
		}
		if ( $long_paras > 0 ) {
			$add( 'paragraph_length', 'readability', self::OK, sprintf( '%d paragraph(s) exceed 150 words.', $long_paras ) );
		} elseif ( $words > 0 ) {
			$add( 'paragraph_length', 'readability', self::GOOD, 'Paragraph lengths are reasonable.' );
		}

		// Links.
		preg_match_all( '#<a\b[^>]*\bhref\s*=\s*["\']([^"\']+)["\']#i', $html, $lm );
		$internal = 0;
		$external = 0;
		foreach ( $lm[1] as $href ) {
			if ( 0 === strpos( $href, '#' ) || 0 === stripos( $href, 'mailto:' ) || 0 === stripos( $href, 'tel:' ) ) {
				continue;
			}
			$h = parse_url( $href, PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
			if ( ! $h || ( '' !== $host && strtolower( $h ) === $host ) ) {
				++$internal;
			} else {
				++$external;
			}
		}
		$add( 'internal_links', 'links', $internal > 0 ? self::GOOD : self::OK, $internal > 0 ? sprintf( '%d internal link(s).', $internal ) : 'No internal links. Link to related articles on your site.' );
		$add( 'external_links', 'links', self::GOOD, sprintf( '%d external link(s).', $external ) );

		// Images & alt text.
		preg_match_all( '#<img\b[^>]*>#i', $html, $im );
		$imgs    = count( $im[0] );
		$missing = 0;
		foreach ( $im[0] as $tag ) {
			if ( ! preg_match( '/\balt\s*=\s*["\']\s*[^"\'\s][^"\']*["\']/i', $tag ) ) {
				++$missing;
			}
		}
		if ( $imgs > 0 ) {
			$add( 'image_alt', 'images', $missing ? self::PROBLEM : self::GOOD, $missing ? sprintf( '%d of %d image(s) have no alt text.', $missing, $imgs ) : 'All images have alt text.' );
		}
		if ( isset( $input['featured_image'] ) ) {
			$add( 'featured_image', 'images', $input['featured_image'] ? self::GOOD : self::OK, $input['featured_image'] ? 'Featured image is set.' : 'No featured image. Social shares and Discover use a large image.' );
		}

		// Keyword checks.
		$density = 0.0;
		if ( '' !== $keyword ) {
			$kw_words = max( 1, Text::word_count( $keyword ) );
			$in_title = Text::contains( $title, $keyword );
			$add( 'kw_title', 'keyword', $in_title ? self::GOOD : self::PROBLEM, $in_title ? 'Focus keyword appears in the SEO title.' : 'Focus keyword does not appear in the SEO title.' );
			$in_desc = Text::contains( $desc, $keyword );
			$add( 'kw_description', 'keyword', $in_desc ? self::GOOD : self::OK, $in_desc ? 'Focus keyword appears in the meta description.' : 'Focus keyword does not appear in the meta description.' );

			$first = implode( ' ', array_slice( Text::words( $text ), 0, 100 ) );
			$in_intro = Text::contains( $first, $keyword );
			$add( 'kw_intro', 'keyword', $in_intro ? self::GOOD : self::OK, $in_intro ? 'Focus keyword appears in the first 100 words.' : 'Focus keyword is not in the first 100 words.' );

			$in_heading = false;
			foreach ( $heads as $h ) {
				if ( Text::contains( $h, $keyword ) ) {
					$in_heading = true;
					break;
				}
			}
			if ( ! empty( $heads ) ) {
				$add( 'kw_subheading', 'keyword', $in_heading ? self::GOOD : self::OK, $in_heading ? 'Focus keyword appears in a subheading.' : 'Focus keyword is not used in any subheading.' );
			}

			$occurrences = Text::count_phrase( $text, $keyword );
			$density     = $words > 0 ? ( $occurrences * $kw_words / $words ) * 100 : 0.0;
			if ( 0 === $occurrences ) {
				$add( 'kw_density', 'keyword', self::PROBLEM, 'Focus keyword does not appear in the content.' );
			} elseif ( $density > 3.0 ) {
				$add( 'kw_density', 'keyword', self::PROBLEM, sprintf( 'Focus keyword used %d times (%.1f%% of words). This may read as keyword stuffing.', $occurrences, $density ) );
			} else {
				$add( 'kw_density', 'keyword', self::GOOD, sprintf( 'Focus keyword used %d time(s) (%.1f%% of words).', $occurrences, $density ) );
			}

			if ( '' !== $slug ) {
				$slug_text = str_replace( array( '-', '_' ), ' ', rawurldecode( $slug ) );
				$in_slug   = Text::contains( $slug_text, $keyword );
				if ( ! $in_slug && 'en' !== Text::script( $keyword ) ) {
					$add( 'kw_slug', 'keyword', self::OK, 'Slug does not contain the keyword. For Hindi keywords a transliterated or English slug is common and fine.' );
				} else {
					$add( 'kw_slug', 'keyword', $in_slug ? self::GOOD : self::OK, $in_slug ? 'Focus keyword appears in the URL slug.' : 'Focus keyword does not appear in the URL slug.' );
				}
			}

			foreach ( $im[0] as $tag ) {
				if ( preg_match( '/\balt\s*=\s*["\']([^"\']*)["\']/i', $tag, $alt ) && Text::contains( html_entity_decode( $alt[1], ENT_QUOTES, 'UTF-8' ), $keyword ) ) {
					$add( 'kw_image_alt', 'keyword', self::GOOD, 'Focus keyword appears in an image alt attribute.' );
					break;
				}
			}
		} else {
			$add( 'kw_missing', 'keyword', self::OK, 'No focus keyword set. Keyword checks are skipped.' );
		}

		$summary = array(
			self::GOOD    => 0,
			self::OK      => 0,
			self::PROBLEM => 0,
		);
		foreach ( $checks as $c ) {
			++$summary[ $c['status'] ];
		}

		return array(
			'checks'  => $checks,
			'summary' => $summary,
			'stats'   => array(
				'words'          => $words,
				'sentences'      => $scount,
				'avg_sentence'   => round( $avg, 1 ),
				'script'         => $script,
				'title_length'   => $tlen,
				'desc_length'    => $dlen,
				'internal_links' => $internal,
				'external_links' => $external,
				'images'         => $imgs,
				'keyword_density' => round( $density, 2 ),
			),
		);
	}
}
