<?php
/**
 * Availability monitor: robots.txt, XML sitemaps, the homepage and important URLs.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Monitor;

use Advercio\SEO\Admin\Inspector;
use Advercio\SEO\Core\AbstractModule;
use Advercio\SEO\Core\Cron;
use Advercio\SEO\Core\Logger;
use Advercio\SEO\Sitemaps\Sitemaps;

defined( 'ABSPATH' ) || exit;

/**
 * Runs hourly from WP-Cron (never on frontend requests). Only URLs on the site's own host
 * are fetched. Each run is capped at a small number of HTTP requests; sitemap files and
 * important URLs are checked in rotation. A failing URL is retried once straight away and
 * reported only when it fails on two consecutive runs. Nothing on the site is changed.
 */
class Availability extends AbstractModule {

	const HOOK             = Cron::AVAIL;
	const OPTION           = 'advercio_seo_availability';
	const MAX_REQUESTS     = 12;
	const MAX_URLS         = 20;
	const SITEMAP_CHILDREN = 3;
	const SLOW_MS          = 3000;

	const ROBOTS_TYPES  = array( 'robots_unavailable', 'robots_blocks_all', 'robots_no_sitemap' );
	const SITEMAP_TYPES = array( 'sitemap_unavailable', 'sitemap_invalid' );
	const PAGE_TYPES    = array( 'page_unavailable', 'page_redirects', 'page_noindex', 'page_canonical_elsewhere', 'page_schema_errors', 'page_duplicate_tags', 'page_slow' );
	const LOOPBACK      = 'monitor_loopback';

	/**
	 * Requests left in this run.
	 *
	 * @var int
	 */
	private $budget = 0;

	/**
	 * Requests made in this run.
	 *
	 * @var int
	 */
	private $requests = 0;

	/**
	 * Module id.
	 *
	 * @return string
	 */
	public function id() {
		return 'availability';
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( self::HOOK, array( $this, 'run_scheduled' ) );
	}

	/**
	 * All issue types this monitor owns.
	 *
	 * @return string[]
	 */
	public static function types() {
		return array_merge( self::ROBOTS_TYPES, self::SITEMAP_TYPES, self::PAGE_TYPES, array( self::LOOPBACK ) );
	}

	/**
	 * Cron entry point.
	 *
	 * @return void
	 */
	public function run_scheduled() {
		if ( ! $this->settings->get( 'availability_enabled' ) ) {
			return;
		}
		Cron::with_lock(
			'availability',
			function () {
				$this->run();
			}
		);
	}

	/**
	 * Important URLs from the setting: own host only, de-duplicated, at most MAX_URLS.
	 *
	 * @param string $raw One URL per line.
	 * @return string[]
	 */
	public static function important_urls( $raw ) {
		$out = array();
		foreach ( preg_split( '/[\r\n]+/', (string) $raw ) as $line ) {
			$url = esc_url_raw( trim( $line ) );
			if ( '' === $url || ! Inspector::is_own_url( $url ) || in_array( $url, $out, true ) ) {
				continue;
			}
			$out[] = $url;
			if ( count( $out ) >= self::MAX_URLS ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Last results.
	 *
	 * @return array{time:int,requests:int,loopback_failed:bool,results:array<string,array<string,mixed>>,fails:array<string,int>,page_offset:int,sitemap_offset:int}
	 */
	public static function state() {
		$state = get_option( self::OPTION, array() );
		return array_merge(
			array(
				'time'            => 0,
				'requests'        => 0,
				'loopback_failed' => false,
				'results'         => array(),
				'fails'           => array(),
				'page_offset'     => 0,
				'sitemap_offset'  => 0,
			),
			is_array( $state ) ? $state : array()
		);
	}

	/**
	 * Whether this plugin serves the XML sitemap index.
	 *
	 * @return bool
	 */
	private function sitemaps_active() {
		return ( new Sitemaps( $this->settings ) )->is_active() && '' !== (string) get_option( 'permalink_structure' );
	}

	/**
	 * Run one round of checks.
	 *
	 * @return array{checked:int,requests:int,issues:int,resolved:int}
	 */
	public function run() {
		$state          = self::state();
		$this->budget   = max( 1, min( 50, (int) apply_filters( 'advercio_seo_availability_max_requests', self::MAX_REQUESTS ) ) );
		$this->requests = 0;
		$home           = home_url( '/' );
		$robots_url     = home_url( '/robots.txt' );
		$index_url      = home_url( '/sitemap_index.xml' );
		$important      = self::important_urls( (string) $this->settings->get( 'monitor_urls' ) );
		$sitemaps       = $this->sitemaps_active();

		// 1. Fetch.
		$checks   = array();
		$checks[] = array( 'robots', $robots_url, $this->fetch( $robots_url ) );
		$children = array();
		if ( $sitemaps ) {
			$index    = $this->fetch( $index_url );
			$checks[] = array( 'sitemap', $index_url, $index );
			if ( $index && 200 === $index['status'] ) {
				$parsed   = self::parse_sitemap( $index['body'] );
				$children = array_values( array_filter( $parsed['locs'], array( Inspector::class, 'is_own_url' ) ) );
			}
		}
		$checks[] = array( 'page', $home, $this->fetch( $home ) );

		$total = count( $children );
		$done  = 0;
		$start = $total ? (int) $state['sitemap_offset'] % $total : 0;
		$limit = min( self::SITEMAP_CHILDREN, $total );
		for ( $i = 0; $i < $limit && $this->budget > 0; $i++ ) {
			$url      = $children[ ( $start + $i ) % $total ];
			$checks[] = array( 'sitemap', $url, $this->fetch( $url ) );
			++$done;
		}
		$state['sitemap_offset'] = $total ? ( $start + $done ) % $total : 0;

		$pages = array_values( array_diff( $important, array( $home ) ) );
		$total = count( $pages );
		$done  = 0;
		$start = $total ? (int) $state['page_offset'] % $total : 0;
		for ( $i = 0; $i < $total && $this->budget > 0; $i++ ) {
			$url      = $pages[ ( $start + $i ) % $total ];
			$checks[] = array( 'page', $url, $this->fetch( $url ) );
			++$done;
		}
		$state['page_offset'] = $total ? ( $start + $done ) % $total : 0;

		// 2. Evaluate.
		$checks   = array_values(
			array_filter(
				$checks,
				static function ( $c ) {
					return null !== $c[2]; // Skipped: request budget exhausted.
				}
			)
		);
		$reported = 0;
		$resolved = 0;
		$answered = false;
		foreach ( $checks as $c ) {
			if ( $c[2]['status'] > 0 ) {
				$answered = true;
			}
		}

		if ( $checks && ! $answered ) {
			// No response at all: the server cannot reach itself (loopback blocked). That says
			// nothing about what visitors see, so per-URL issues are left as they were.
			Issues::report(
				array(
					'type'        => self::LOOPBACK,
					'severity'    => 'warning',
					'object_type' => 'url',
					'url'         => $home,
					'message'     => sprintf( /* translators: %s error */ __( 'The availability monitor could not reach this site from its own server: %s', 'advercio-seo' ), $checks[0][2]['error'] ),
					'suggestion'  => __( 'Ask your host to allow loopback requests (the server requesting its own URLs). Until then robots.txt, sitemaps and important URLs cannot be monitored.', 'advercio-seo' ),
				)
			);
			$state['loopback_failed'] = true;
			$state['time']            = time();
			$state['requests']        = $this->requests;
			update_option( self::OPTION, $state, false );
			Logger::log( 'warning', 'monitor', 'Availability check could not reach the site (loopback failed)', array( 'error' => $checks[0][2]['error'] ) );
			return array(
				'checked'  => count( $checks ),
				'requests' => $this->requests,
				'issues'   => 1,
				'resolved' => 0,
			);
		}
		$resolved                += Issues::resolve_url( array( self::LOOPBACK ), $home );
		$state['loopback_failed'] = false;

		foreach ( $checks as $c ) {
			list( $kind, $url, $resp ) = $c;
			$down = '' !== $resp['error'] || $resp['status'] >= 400 || ( 'page' !== $kind && 200 !== $resp['status'] );
			$fail = $down ? ( isset( $state['fails'][ $url ] ) ? (int) $state['fails'][ $url ] : 0 ) + 1 : 0;

			$state['fails'][ $url ] = $fail;
			$eval                   = self::evaluate( $kind, $url, $resp, $fail, $url === $home, $sitemaps );
			foreach ( $eval['issues'] as $issue ) {
				Issues::report(
					$issue + array(
						'object_type' => 'url',
						'url'         => $url,
						'source'      => 'measured',
					)
				);
				++$reported;
			}
			$resolved += Issues::resolve_url( $eval['clear'], $url );

			$state['results'][ $url ] = array(
				'kind'    => $kind,
				'status'  => $resp['status'],
				'ms'      => $resp['ms'],
				'ok'      => ! $eval['issues'] && ! $eval['pending'],
				'notes'   => $eval['notes'],
				'entries' => $eval['entries'],
				'checked' => time(),
			);
		}

		// 3. Forget targets that are no longer monitored (and resolve their issues).
		$targets = array_merge( array( $robots_url, $home ), $sitemaps ? array_merge( array( $index_url ), $children ) : array(), $pages );
		if ( $sitemaps && ! isset( $state['results'][ $index_url ] ) ) {
			$targets = array_merge( $targets, array_keys( $state['results'] ) ); // Index not fetched this run: keep what we had.
		}
		$state['results'] = array_intersect_key( $state['results'], array_flip( $targets ) );
		$state['fails']   = array_intersect_key( $state['fails'], array_flip( $targets ) );
		$gone             = array();
		foreach ( Issues::open_url_issues( array_diff( self::types(), array( self::LOOPBACK ) ) ) as $row ) {
			if ( ! in_array( $row['url'], $targets, true ) ) {
				$gone[] = (int) $row['id'];
			}
		}
		$resolved += Issues::resolve_ids( $gone );

		$state['time']     = time();
		$state['requests'] = $this->requests;
		update_option( self::OPTION, $state, false );

		$summary = array(
			'checked'  => count( $checks ),
			'requests' => $this->requests,
			'issues'   => $reported,
			'resolved' => $resolved,
		);
		if ( $reported || $resolved ) {
			Logger::log( $reported ? 'warning' : 'info', 'monitor', 'Availability check completed', $summary );
		}
		return $summary;
	}

	/**
	 * Fetch a URL of this site, retrying once on a network error or 5xx.
	 *
	 * @param string $url URL.
	 * @return array{status:int,error:string,body:string,x_robots:string,location:string,ms:int}|null Null when the request budget is spent.
	 */
	private function fetch( $url ) {
		$out = null;
		for ( $attempt = 0; $attempt < 2; $attempt++ ) {
			if ( $this->budget <= 0 ) {
				return $out;
			}
			--$this->budget;
			++$this->requests;
			$t0       = microtime( true );
			$response = wp_remote_get(
				$url,
				array(
					'timeout'             => 10,
					'redirection'         => 0,
					'limit_response_size' => 10 * MB_IN_BYTES,
					'user-agent'          => 'AdvercioSEO-Monitor/' . ADVERCIO_SEO_VERSION,
					'sslverify'           => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
				)
			);
			$ms = (int) round( ( microtime( true ) - $t0 ) * 1000 );
			if ( is_wp_error( $response ) ) {
				$out = array(
					'status'   => 0,
					'error'    => $response->get_error_message(),
					'body'     => '',
					'x_robots' => '',
					'location' => '',
					'ms'       => $ms,
				);
				continue;
			}
			$out = array(
				'status'   => (int) wp_remote_retrieve_response_code( $response ),
				'error'    => '',
				'body'     => (string) wp_remote_retrieve_body( $response ),
				'x_robots' => (string) wp_remote_retrieve_header( $response, 'x-robots-tag' ),
				'location' => (string) wp_remote_retrieve_header( $response, 'location' ),
				'ms'       => $ms,
			);
			if ( $out['status'] < 500 ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Evaluate one fetched URL. Pure apart from translation and blog_public (testable).
	 *
	 * @param string                                                                            $kind    robots|sitemap|page.
	 * @param string                                                                            $url     URL.
	 * @param array{status:int,error:string,body:string,x_robots:string,location:string,ms:int} $resp    Response.
	 * @param int                                                                               $fails   Consecutive failed runs including this one (0 = up).
	 * @param bool                                                                              $is_home Whether this is the homepage.
	 * @param bool                                                                              $expect_sitemap Whether robots.txt should list our sitemap.
	 * @return array{issues:array<int,array{type:string,severity:string,message:string,suggestion:string}>,clear:string[],notes:string[],pending:bool,entries:int|null}
	 */
	public static function evaluate( $kind, $url, array $resp, $fails, $is_home = false, $expect_sitemap = true ) {
		$types   = 'robots' === $kind ? self::ROBOTS_TYPES : ( 'sitemap' === $kind ? self::SITEMAP_TYPES : self::PAGE_TYPES );
		$down    = $kind . '_unavailable';
		$issues  = array();
		$notes   = array();
		$pending = false;
		$entries = null;
		$add     = static function ( $type, $severity, $message, $suggestion ) use ( &$issues ) {
			$issues[] = array(
				'type'       => $type,
				'severity'   => $severity,
				'message'    => $message,
				'suggestion' => $suggestion,
			);
		};
		$what = '' !== $resp['error'] ? $resp['error'] : sprintf( /* translators: %d HTTP status */ __( 'HTTP %d', 'advercio-seo' ), $resp['status'] );

		if ( $fails > 0 ) {
			if ( $fails >= 2 ) {
				if ( 'robots' === $kind ) {
					$add( $down, 'error', sprintf( /* translators: %s error */ __( 'robots.txt is not available (%s).', 'advercio-seo' ), $what ), __( 'Crawlers treat an erroring robots.txt as a reason to slow or stop crawling. Check the server and any physical robots.txt file.', 'advercio-seo' ) );
				} elseif ( 'sitemap' === $kind ) {
					$add( $down, 'error', sprintf( /* translators: %s error */ __( 'Sitemap is not available (%s).', 'advercio-seo' ), $what ), __( 'Open the sitemap in a browser; if it fails, re-save Settings → Permalinks and check for caching or security rules blocking it.', 'advercio-seo' ) );
				} else {
					$add( $down, $is_home ? 'critical' : 'error', sprintf( /* translators: %s error */ __( 'Page is not available (%s).', 'advercio-seo' ), $what ), __( 'Check that the page is published and the server is healthy; restore it or redirect the URL to its replacement.', 'advercio-seo' ) );
				}
			} else {
				$pending = true;
				/* translators: %s error */
				$notes[] = sprintf( __( 'Failed once (%s); reported if the next check fails too.', 'advercio-seo' ), $what );
			}
			// Keep an existing "unavailable" issue open while waiting for confirmation.
			return array(
				'issues'  => $issues,
				'clear'   => array(),
				'notes'   => $notes,
				'pending' => $pending,
				'entries' => null,
			);
		}

		if ( 'robots' === $kind ) {
			$robots = self::parse_robots( $resp['body'] );
			if ( $robots['blocks_all'] && get_option( 'blog_public' ) ) {
				$add( 'robots_blocks_all', 'critical', __( 'robots.txt blocks all crawlers from the whole site (User-agent: * / Disallow: /).', 'advercio-seo' ), __( 'Remove the "Disallow: /" rule unless the site is meant to be hidden; check Additional robots.txt rules on this screen and any physical robots.txt file.', 'advercio-seo' ) );
			}
			if ( ! $robots['sitemaps'] && $expect_sitemap ) {
				$add( 'robots_no_sitemap', 'notice', __( 'robots.txt has no Sitemap line.', 'advercio-seo' ), sprintf( /* translators: %s sitemap URL */ __( 'Add "Sitemap: %s" so crawlers find the sitemap without Search Console.', 'advercio-seo' ), home_url( '/sitemap_index.xml' ) ) );
			}
			/* translators: %d count */
			$notes[] = sprintf( _n( '%d sitemap listed', '%d sitemaps listed', count( $robots['sitemaps'] ), 'advercio-seo' ), count( $robots['sitemaps'] ) );
		} elseif ( 'sitemap' === $kind ) {
			$parsed = self::parse_sitemap( $resp['body'] );
			if ( ! $parsed['ok'] ) {
				$add( 'sitemap_invalid', 'error', __( 'Sitemap is not valid sitemap XML.', 'advercio-seo' ), __( 'Open it in a browser. Output before the XML declaration (from a theme or plugin) or a PHP notice usually causes this.', 'advercio-seo' ) );
			} else {
				$entries = $parsed['count'];
				/* translators: %d count */
				$notes[] = sprintf( _n( '%d entry', '%d entries', $entries, 'advercio-seo' ), $entries );
			}
		} else {
			if ( $resp['status'] >= 300 ) {
				$add( 'page_redirects', 'warning', sprintf( /* translators: 1: status 2: target */ __( 'Monitored URL redirects (HTTP %1$d → %2$s).', 'advercio-seo' ), $resp['status'], $resp['location'] ), __( 'Monitor and link to the final URL instead, or remove the redirect if it is unintended.', 'advercio-seo' ) );
			} else {
				$head    = Inspector::parse( $resp['body'] );
				$robots  = strtolower( implode( ',', $head['robots'] ) . ',' . $resp['x_robots'] );
				$errors  = count(
					array_filter(
						$head['schema_issues'],
						static function ( $i ) {
							return 'error' === $i['severity'];
						}
					)
				);
				$canonical = isset( $head['canonical'][0] ) ? (string) $head['canonical'][0] : '';
				if ( false !== strpos( $robots, 'noindex' ) && get_option( 'blog_public' ) ) {
					$add( 'page_noindex', 'error', __( 'Monitored page tells search engines not to index it (noindex).', 'advercio-seo' ), __( 'Check the page\'s Advanced SEO settings, Search Appearance defaults and any X-Robots-Tag header set by the server.', 'advercio-seo' ) );
				}
				if ( '' !== $canonical && self::normalize( $canonical ) !== self::normalize( $url ) ) {
					$add( 'page_canonical_elsewhere', 'warning', sprintf( /* translators: %s URL */ __( 'Canonical points to another URL: %s', 'advercio-seo' ), $canonical ), __( 'Search engines will usually index the canonical URL instead. Clear the custom canonical unless this is intended.', 'advercio-seo' ) );
				}
				$dupes = Inspector::duplicates( $head );
				unset( $dupes['JSON-LD'] ); // Covered by page_schema_errors (duplicate warning) and harmless when the graphs differ.
				if ( $dupes ) {
					$list = array();
					foreach ( $dupes as $tag => $n ) {
						$list[] = $tag . ' × ' . $n;
					}
					$add( 'page_duplicate_tags', 'warning', sprintf( /* translators: %s list of tags with counts */ __( 'Page prints some SEO tags more than once: %s.', 'advercio-seo' ), implode( ', ', $list ) ), __( 'Search engines may pick the wrong one. The theme probably hard-codes these tags in header.php, or another plugin prints them too. See Integrations → Theme compatibility.', 'advercio-seo' ) );
				}
				if ( $errors ) {
					$add( 'page_schema_errors', 'warning', sprintf( /* translators: %d count */ _n( '%d structured data error on this page.', '%d structured data errors on this page.', $errors, 'advercio-seo' ), $errors ), __( 'Inspect the URL with the URL inspector above for details.', 'advercio-seo' ) );
				}
			}
			if ( $resp['ms'] > self::SLOW_MS ) {
				$add( 'page_slow', 'notice', sprintf( /* translators: %d milliseconds */ __( 'Server took %d ms to respond.', 'advercio-seo' ), $resp['ms'] ), __( 'Measured from the server itself, so network time is excluded. Check page caching and slow plugins.', 'advercio-seo' ) );
			}
		}

		$seen = wp_list_pluck( $issues, 'type' );
		return array(
			'issues'  => $issues,
			'clear'   => array_values( array_diff( $types, $seen ) ),
			'notes'   => $notes,
			'pending' => false,
			'entries' => $entries,
		);
	}

	/**
	 * Normalize a URL for comparison (case of scheme/host, trailing slash, fragment).
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function normalize( $url ) {
		$url   = (string) strtok( trim( $url ), '#' );
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return untrailingslashit( $url );
		}
		$path  = isset( $parts['path'] ) ? untrailingslashit( $parts['path'] ) : '';
		$query = isset( $parts['query'] ) ? '?' . $parts['query'] : '';
		return strtolower( ( isset( $parts['scheme'] ) ? $parts['scheme'] : 'http' ) . '://' . $parts['host'] ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' ) . $path . $query;
	}

	/**
	 * Parse robots.txt. Pure (testable).
	 *
	 * @param string $body robots.txt body.
	 * @return array{blocks_all:bool,sitemaps:string[]}
	 */
	public static function parse_robots( $body ) {
		$out    = array(
			'blocks_all' => false,
			'sitemaps'   => array(),
		);
		$agents = array();
		$rules  = false; // Whether the current group already has rules.
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $body ) as $line ) {
			$line = trim( (string) preg_replace( '/#.*$/', '', $line ) );
			if ( '' === $line || false === strpos( $line, ':' ) ) {
				continue;
			}
			list( $field, $value ) = array_map( 'trim', explode( ':', $line, 2 ) );
			$field                 = strtolower( $field );
			if ( 'sitemap' === $field ) {
				if ( '' !== $value ) {
					$out['sitemaps'][] = $value;
				}
				continue;
			}
			if ( 'user-agent' === $field ) {
				if ( $rules ) {
					$agents = array();
					$rules  = false;
				}
				$agents[] = strtolower( $value );
				continue;
			}
			$rules = true;
			if ( 'disallow' === $field && '/' === $value && in_array( '*', $agents, true ) ) {
				$out['blocks_all'] = true;
			}
		}
		return $out;
	}

	/**
	 * Parse a sitemap or sitemap index. Pure (testable). External entities are never loaded.
	 *
	 * @param string $xml XML.
	 * @return array{ok:bool,root:string,locs:string[],count:int}
	 */
	public static function parse_sitemap( $xml ) {
		$out = array(
			'ok'    => false,
			'root'  => '',
			'locs'  => array(),
			'count' => 0,
		);
		if ( '' === trim( (string) $xml ) ) {
			return $out;
		}
		$prev = libxml_use_internal_errors( true );
		$doc  = new \DOMDocument();
		$ok   = $doc->loadXML( (string) $xml, LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		$ns = 'http://www.sitemaps.org/schemas/sitemap/0.9';
		if ( ! $ok || ! $doc->documentElement || $doc->documentElement->namespaceURI !== $ns ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			return $out;
		}
		$root = (string) $doc->documentElement->localName; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		if ( ! in_array( $root, array( 'urlset', 'sitemapindex' ), true ) ) {
			return $out;
		}
		$out['ok']    = true;
		$out['root']  = $root;
		$out['count'] = $doc->getElementsByTagNameNS( $ns, 'urlset' === $root ? 'url' : 'sitemap' )->length;
		if ( 'sitemapindex' === $root ) {
			foreach ( $doc->getElementsByTagNameNS( $ns, 'loc' ) as $loc ) {
				$out['locs'][] = trim( (string) $loc->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			}
		}
		return $out;
	}
}
