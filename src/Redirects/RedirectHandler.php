<?php
/**
 * Frontend redirect execution.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Redirects;

use Advercio\SEO\Core\AbstractModule;

defined( 'ABSPATH' ) || exit;

/**
 * Executes redirects early in template_redirect (before WP canonical redirects).
 */
class RedirectHandler extends AbstractModule {

	/**
	 * Module id.
	 *
	 * @return string
	 */
	public function id() {
		return 'redirects';
	}

	/**
	 * Active when enabled and not in admin.
	 *
	 * @return bool
	 */
	public function is_active() {
		return ! is_admin() && (bool) $this->settings->get( 'redirects_enabled' );
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'template_redirect', array( $this, 'maybe_redirect' ), 1 );
	}

	/**
	 * Request path relative to the site's home path.
	 *
	 * @return string
	 */
	public static function request_uri() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- normalised by Matcher; never output.
		$uri = (string) $uri;
		$home_path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		if ( '/' !== $home_path && '' !== $home_path && 0 === strpos( $uri, $home_path ) ) {
			$uri = '/' . substr( $uri, strlen( $home_path ) );
		}
		return $uri;
	}

	/**
	 * Redirect if a rule matches.
	 *
	 * @return void
	 */
	public function maybe_redirect() {
		if ( wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_preview() ) {
			return;
		}
		$uri   = self::request_uri();
		$match = Matcher::match( Repository::candidates( $uri ), $uri );
		if ( null === $match ) {
			return;
		}
		Repository::hit( (int) $match['rule']['id'] );

		if ( 410 === $match['status'] ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 410 );
			nocache_headers();
			return; // Theme renders its 404 template with a 410 status.
		}

		$target = $match['target'];
		if ( 0 === strpos( $target, '/' ) ) {
			$target = home_url( $target );
		}
		// Admin-configured external targets are permitted; scheme already restricted to http(s).
		add_filter(
			'allowed_redirect_hosts',
			static function ( $hosts ) use ( $target ) {
				$host = wp_parse_url( $target, PHP_URL_HOST );
				if ( $host ) {
					$hosts[] = $host;
				}
				return $hosts;
			}
		);
		wp_safe_redirect( $target, $match['status'], 'Advercio SEO' );
		exit;
	}
}
