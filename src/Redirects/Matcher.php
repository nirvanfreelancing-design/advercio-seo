<?php
/**
 * Redirect rule matching and analysis. Pure PHP (no WordPress dependency).
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Redirects;

/**
 * Rules are arrays: id, source, match_type (exact|prefix|regex), target, status_code,
 * query_mode (ignore|exact|pass), enabled.
 */
class Matcher {

	const STATUS_CODES = array( 301, 302, 307, 308, 410 );
	const MATCH_TYPES  = array( 'exact', 'prefix', 'regex' );
	const QUERY_MODES  = array( 'ignore', 'exact', 'pass' );

	/**
	 * Normalise a path for comparison: leading slash, no trailing slash, decoded, lowercase.
	 *
	 * @param string $path Path (may include query).
	 * @return string
	 */
	public static function normalize_path( $path ) {
		$path = (string) $path;
		$qpos = strpos( $path, '?' );
		if ( false !== $qpos ) {
			$path = substr( $path, 0, $qpos );
		}
		$path = rawurldecode( $path );
		$path = '/' . ltrim( $path, '/' );
		if ( '/' !== $path ) {
			$path = rtrim( $path, '/' );
		}
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $path, 'UTF-8' ) : strtolower( $path );
	}

	/**
	 * Normalise a query string (sorted params) for exact query matching.
	 *
	 * @param string $query Query.
	 * @return string
	 */
	public static function normalize_query( $query ) {
		parse_str( (string) $query, $params );
		ksort( $params );
		return http_build_query( $params );
	}

	/**
	 * Validate a regex source pattern. Returns compiled pattern or null.
	 *
	 * @param string $source User pattern (without delimiters).
	 * @return string|null
	 */
	public static function compile_regex( $source ) {
		$source = (string) $source;
		if ( '' === $source || strlen( $source ) > 255 ) {
			return null;
		}
		$pattern = '#' . str_replace( '#', '\#', $source ) . '#iu';
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === @preg_match( $pattern, '' ) ) {
			return null;
		}
		return $pattern;
	}

	/**
	 * Find the first matching rule.
	 *
	 * Order: exact rules first, then prefix (longest first), then regex (in id order).
	 *
	 * @param array<int, array<string, mixed>> $rules       Rules.
	 * @param string                           $request_uri Request path + optional query.
	 * @return array{rule:array<string,mixed>,target:string,status:int}|null
	 */
	public static function match( array $rules, $request_uri ) {
		$request_uri = (string) $request_uri;
		$qpos        = strpos( $request_uri, '?' );
		$query       = false !== $qpos ? (string) substr( $request_uri, $qpos + 1 ) : '';
		$raw_path    = false !== $qpos ? (string) substr( $request_uri, 0, $qpos ) : $request_uri;
		$path        = self::normalize_path( $raw_path );

		$buckets = array(
			'exact'  => array(),
			'prefix' => array(),
			'regex'  => array(),
		);
		foreach ( $rules as $rule ) {
			if ( isset( $rule['enabled'] ) && ! $rule['enabled'] ) {
				continue;
			}
			$type = isset( $rule['match_type'] ) ? (string) $rule['match_type'] : 'exact';
			if ( isset( $buckets[ $type ] ) ) {
				$buckets[ $type ][] = $rule;
			}
		}
		usort(
			$buckets['prefix'],
			static function ( $a, $b ) {
				return strlen( (string) $b['source'] ) - strlen( (string) $a['source'] );
			}
		);

		foreach ( $buckets['exact'] as $rule ) {
			$source       = (string) $rule['source'];
			$source_query = '';
			$sq           = strpos( $source, '?' );
			if ( false !== $sq ) {
				$source_query = substr( $source, $sq + 1 );
			}
			if ( self::normalize_path( $source ) !== $path ) {
				continue;
			}
			$mode = isset( $rule['query_mode'] ) ? (string) $rule['query_mode'] : 'ignore';
			if ( 'exact' === $mode && self::normalize_query( $source_query ) !== self::normalize_query( $query ) ) {
				continue;
			}
			return self::result( $rule, (string) $rule['target'], $query );
		}

		foreach ( $buckets['prefix'] as $rule ) {
			$prefix = self::normalize_path( (string) $rule['source'] );
			if ( '/' === $prefix ) {
				continue; // A "/" prefix would redirect the whole site; refuse.
			}
			if ( $path === $prefix || 0 === strpos( $path, $prefix . '/' ) ) {
				return self::result( $rule, (string) $rule['target'], $query );
			}
		}

		foreach ( $buckets['regex'] as $rule ) {
			$pattern = self::compile_regex( (string) $rule['source'] );
			if ( null === $pattern ) {
				continue;
			}
			$subject = rawurldecode( $raw_path );
			if ( preg_match( $pattern, $subject, $m ) ) {
				$target = (string) preg_replace_callback(
					'/\$(\d+)/',
					static function ( $ref ) use ( $m ) {
						return isset( $m[ (int) $ref[1] ] ) ? self::encode_path( $m[ (int) $ref[1] ] ) : '';
					},
					(string) $rule['target']
				);
				if ( ! self::substitution_is_safe( (string) $rule['target'], $target ) ) {
					continue;
				}
				return self::result( $rule, $target, $query );
			}
		}
		return null;
	}

	/**
	 * Prevent captured groups from changing the target host (open redirect).
	 *
	 * @param string $template Target template.
	 * @param string $result   Substituted target.
	 * @return bool
	 */
	public static function substitution_is_safe( $template, $result ) {
		if ( '' === $result ) {
			return false;
		}
		$template_relative = 0 === strpos( $template, '/' ) && 0 !== strpos( $template, '//' );
		if ( $template_relative ) {
			return 0 === strpos( $result, '/' ) && ! preg_match( '#^/[/\\\\]#', $result );
		}
		$host_before = parse_url( $template, PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		$host_after  = parse_url( $result, PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		return is_string( $host_before ) && is_string( $host_after ) && strtolower( $host_before ) === strtolower( $host_after );
	}

	/**
	 * Build a match result.
	 *
	 * @param array<string, mixed> $rule   Rule.
	 * @param string               $target Target.
	 * @param string               $query  Incoming query string.
	 * @return array{rule:array<string,mixed>,target:string,status:int}
	 */
	private static function result( array $rule, $target, $query ) {
		$status = isset( $rule['status_code'] ) ? (int) $rule['status_code'] : 301;
		$mode   = isset( $rule['query_mode'] ) ? (string) $rule['query_mode'] : 'ignore';
		if ( 410 !== $status && 'pass' === $mode && '' !== $query ) {
			$target .= ( false === strpos( $target, '?' ) ? '?' : '&' ) . $query;
		}
		return array(
			'rule'   => $rule,
			'target' => $target,
			'status' => $status,
		);
	}

	/**
	 * Encode a value for use in a URL path, keeping "/" separators.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	public static function encode_path( $value ) {
		return implode( '/', array_map( 'rawurlencode', explode( '/', (string) $value ) ) );
	}

	/**
	 * Validate a rule. Returns list of error strings (empty = valid).
	 *
	 * @param array<string, mixed> $rule Rule.
	 * @return string[]
	 */
	public static function validate( array $rule ) {
		$errors = array();
		$source = isset( $rule['source'] ) ? trim( (string) $rule['source'] ) : '';
		$target = isset( $rule['target'] ) ? trim( (string) $rule['target'] ) : '';
		$type   = isset( $rule['match_type'] ) ? (string) $rule['match_type'] : 'exact';
		$status = isset( $rule['status_code'] ) ? (int) $rule['status_code'] : 301;

		if ( '' === $source ) {
			$errors[] = 'Source is required.';
		}
		if ( ! in_array( $type, self::MATCH_TYPES, true ) ) {
			$errors[] = 'Invalid match type.';
		}
		if ( ! in_array( $status, self::STATUS_CODES, true ) ) {
			$errors[] = 'Invalid status code.';
		}
		if ( 'regex' === $type && null === self::compile_regex( $source ) ) {
			$errors[] = 'Invalid regular expression.';
		}
		if ( 'prefix' === $type && '/' === self::normalize_path( $source ) ) {
			$errors[] = 'A prefix rule cannot match the whole site.';
		}
		if ( 410 !== $status ) {
			if ( '' === $target ) {
				$errors[] = 'Target is required.';
			} elseif ( ! preg_match( '#^(https?://[^\s/]+|/(?![/\\\\]))#i', $target ) ) {
				$errors[] = 'Target must be a site path starting with "/" or an http(s) URL.';
			}
			if ( 'exact' === $type && '' !== $target && 0 === strpos( $target, '/' ) && self::normalize_path( $source ) === self::normalize_path( $target ) ) {
				$errors[] = 'Source and target are identical (loop).';
			}
		}
		return $errors;
	}

	/**
	 * Detect chains and loops among exact/prefix rules.
	 *
	 * @param array<int, array<string, mixed>> $rules     Rules.
	 * @param string                           $home_host Site host, to treat absolute internal targets as paths.
	 * @return array{chains:array<int,array<int,int>>,loops:array<int,array<int,int>>}
	 */
	public static function analyze( array $rules, $home_host = '' ) {
		$chains = array();
		$loops  = array();
		$max    = 10;

		foreach ( $rules as $start ) {
			if ( ( isset( $start['enabled'] ) && ! $start['enabled'] ) || 410 === (int) $start['status_code'] || 'regex' === $start['match_type'] ) {
				continue;
			}
			$path_ids = array( (int) $start['id'] );
			$current  = self::internal_path( (string) $start['target'], $home_host );
			$seen     = array( self::normalize_path( (string) $start['source'] ) => true );
			$hops     = 0;
			while ( null !== $current && $hops < $max ) {
				if ( isset( $seen[ self::normalize_path( $current ) ] ) ) {
					$loops[] = $path_ids;
					break;
				}
				$seen[ self::normalize_path( $current ) ] = true;
				$next                                     = self::match( $rules, $current );
				if ( null === $next || 410 === $next['status'] ) {
					break;
				}
				$path_ids[] = (int) $next['rule']['id'];
				$current    = self::internal_path( $next['target'], $home_host );
				++$hops;
			}
			if ( count( $path_ids ) > 1 && ! in_array( $path_ids, $loops, true ) ) {
				$chains[] = $path_ids;
			}
		}
		return array(
			'chains' => $chains,
			'loops'  => $loops,
		);
	}

	/**
	 * Convert an internal target to a path; null for external targets.
	 *
	 * @param string $target    Target.
	 * @param string $home_host Host.
	 * @return string|null
	 */
	private static function internal_path( $target, $home_host ) {
		if ( 0 === strpos( $target, '/' ) && 0 !== strpos( $target, '//' ) ) {
			return $target;
		}
		$host = parse_url( $target, PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		if ( '' !== $home_host && is_string( $host ) && strtolower( $host ) === strtolower( $home_host ) ) {
			$path  = (string) parse_url( $target, PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
			$query = (string) parse_url( $target, PHP_URL_QUERY ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
			return ( '' !== $path ? $path : '/' ) . ( '' !== $query ? '?' . $query : '' );
		}
		return null;
	}
}
