<?php
/**
 * Updates from GitHub releases.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Advercio SEO is not on wordpress.org, so WordPress has no update source for it by itself.
 * The plugin header carries an "Update URI" on github.com, which tells WordPress (5.8+) not to
 * ask wordpress.org and to call the update_plugins_github.com filter instead. This module
 * answers that filter with the latest GitHub release and its advercio-seo.zip asset, so the
 * normal Plugins screen update link, "Enable auto-updates" and background auto-updates work.
 */
class Updater extends AbstractModule {

	const REPO      = 'nirvanfreelancing-design/advercio-seo';
	const API       = 'https://api.github.com/repos/nirvanfreelancing-design/advercio-seo/releases/latest';
	const ASSET     = 'advercio-seo.zip';
	const SLUG      = 'advercio-seo';
	const TRANSIENT = 'advercio_seo_update_release';

	/**
	 * Module id.
	 *
	 * @return string
	 */
	public function id() {
		return 'updater';
	}

	/**
	 * Active unless turned off with the advercio_seo_github_updates filter.
	 *
	 * @return bool
	 */
	public function is_active() {
		/**
		 * Whether Advercio SEO checks GitHub for plugin updates.
		 *
		 * @param bool $enabled Default true.
		 */
		return (bool) apply_filters( 'advercio_seo_github_updates', true );
	}

	/**
	 * Attach hooks. Update checks also run from cron, so this loads on every request; the
	 * hooks are cheap and only call GitHub when WordPress itself checks for updates.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'update_plugins_github.com', array( $this, 'filter_update' ), 10, 3 );
		add_filter( 'plugins_api', array( $this, 'filter_info' ), 10, 3 );
		add_filter( 'upgrader_source_selection', array( $this, 'fix_source_folder' ), 10, 4 );
		add_action( 'load-update-core.php', array( $this, 'maybe_flush' ) );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'flush' ), 10, 0 );
	}

	/**
	 * This plugin's basename (folder/advercio-seo.php).
	 *
	 * @return string
	 */
	public static function basename() {
		return plugin_basename( ADVERCIO_SEO_FILE );
	}

	/**
	 * Answer WordPress's update check for this plugin.
	 *
	 * @param array<string,mixed>|false $update      Update data from earlier filters.
	 * @param array<string,mixed>       $plugin_data Plugin headers.
	 * @param string                    $plugin_file Plugin basename.
	 * @return array<string,mixed>|false
	 */
	public function filter_update( $update, $plugin_data, $plugin_file ) {
		if ( self::basename() !== $plugin_file || ! empty( $update ) ) {
			return $update;
		}
		$release = self::release();
		if ( null === $release ) {
			return $update;
		}
		return array(
			'id'           => isset( $plugin_data['UpdateURI'] ) ? (string) $plugin_data['UpdateURI'] : 'https://github.com/' . self::REPO,
			'slug'         => self::SLUG,
			'plugin'       => $plugin_file,
			'version'      => $release['version'],
			'new_version'  => $release['version'],
			'url'          => $release['url'],
			'package'      => $release['package'],
			'requires'     => isset( $plugin_data['RequiresWP'] ) ? (string) $plugin_data['RequiresWP'] : '',
			'requires_php' => isset( $plugin_data['RequiresPHP'] ) ? (string) $plugin_data['RequiresPHP'] : '',
			'tested'       => '',
			'icons'        => array(),
			'banners'      => array(),
			'translations' => array(),
		);
	}

	/**
	 * "View details" popup for this plugin.
	 *
	 * @param false|object|array<string,mixed> $result Earlier result.
	 * @param string                           $action API action.
	 * @param object                           $args   Request args.
	 * @return false|object|array<string,mixed>
	 */
	public function filter_info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || ! is_object( $args ) || ! isset( $args->slug ) || self::SLUG !== $args->slug ) {
			return $result;
		}
		$release = self::release();
		if ( null === $release ) {
			return $result;
		}
		return (object) array(
			'name'          => 'Advercio SEO',
			'slug'          => self::SLUG,
			'version'       => $release['version'],
			'author'        => 'Advercio',
			'homepage'      => 'https://github.com/' . self::REPO,
			'requires'      => '6.2',
			'requires_php'  => ADVERCIO_SEO_MIN_PHP,
			'last_updated'  => $release['published'],
			'download_link' => $release['package'],
			'sections'      => array(
				'description' => esc_html__( 'SEO intelligence, newsroom optimization and technical monitoring for WordPress publishers.', 'advercio-seo' ),
				'changelog'   => '<pre>' . esc_html( $release['notes'] ) . '</pre>',
			),
		);
	}

	/**
	 * Keep the plugin in its current folder when the ZIP's folder name differs (for example
	 * a site that installed it from a ZIP named advercio-seo-main). Otherwise WordPress would
	 * install the update into a second folder and deactivate the plugin.
	 *
	 * @param string|\WP_Error    $source        Extracted source folder.
	 * @param string              $remote_source Parent working folder.
	 * @param object              $upgrader      Upgrader.
	 * @param array<string,mixed> $hook_extra    Extra args.
	 * @return string|\WP_Error
	 */
	public function fix_source_folder( $source, $remote_source, $upgrader, $hook_extra = array() ) {
		if ( ! is_string( $source ) || ! isset( $hook_extra['plugin'] ) || self::basename() !== $hook_extra['plugin'] ) {
			return $source;
		}
		$wanted = dirname( self::basename() );
		if ( '.' === $wanted || '' === $wanted || basename( untrailingslashit( $source ) ) === $wanted ) {
			return $source;
		}
		global $wp_filesystem;
		$target = trailingslashit( $remote_source ) . $wanted . '/';
		if ( is_object( $wp_filesystem ) && $wp_filesystem->move( $source, $target, true ) ) {
			return $target;
		}
		return $source;
	}

	/**
	 * Drop the cached release when someone presses "Check again" on Dashboard → Updates.
	 *
	 * @return void
	 */
	public function maybe_flush() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only flag, core uses it the same way.
		if ( isset( $_GET['force-check'] ) ) {
			self::flush();
		}
	}

	/**
	 * Forget the cached release.
	 *
	 * @return void
	 */
	public static function flush() {
		delete_site_transient( self::TRANSIENT );
	}

	/**
	 * Latest release, cached for 6 hours (1 hour after a failed lookup).
	 *
	 * @return array{version:string,package:string,url:string,notes:string,published:string}|null
	 */
	public static function release() {
		$cached = get_site_transient( self::TRANSIENT );
		if ( is_array( $cached ) ) {
			return isset( $cached['version'] ) ? $cached : null;
		}
		$release = self::fetch();
		set_site_transient( self::TRANSIENT, null === $release ? array( 'error' => true ) : $release, null === $release ? HOUR_IN_SECONDS : 6 * HOUR_IN_SECONDS );
		return $release;
	}

	/**
	 * Ask GitHub for the latest published release.
	 *
	 * @return array{version:string,package:string,url:string,notes:string,published:string}|null
	 */
	private static function fetch() {
		$response = wp_remote_get(
			self::API,
			array(
				'timeout' => 10,
				'headers' => array(
					'Accept'     => 'application/vnd.github+json',
					'User-Agent' => 'Advercio-SEO/' . ADVERCIO_SEO_VERSION . '; WordPress',
				),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		return is_array( $data ) ? self::parse( $data ) : null;
	}

	/**
	 * Turn a GitHub release payload into update data. Public for tests.
	 *
	 * @param array<string,mixed> $data Release JSON.
	 * @return array{version:string,package:string,url:string,notes:string,published:string}|null
	 */
	public static function parse( array $data ) {
		if ( ! empty( $data['draft'] ) || ! empty( $data['prerelease'] ) || ! isset( $data['tag_name'] ) ) {
			return null;
		}
		$version = ltrim( (string) $data['tag_name'], 'vV' );
		if ( ! preg_match( '/^\d+\.\d+\.\d+$/', $version ) ) {
			return null;
		}
		$package = '';
		foreach ( isset( $data['assets'] ) && is_array( $data['assets'] ) ? $data['assets'] : array() as $asset ) {
			if ( is_array( $asset ) && isset( $asset['name'], $asset['browser_download_url'] ) && self::ASSET === $asset['name'] ) {
				$package = (string) $asset['browser_download_url'];
				break;
			}
		}
		if ( 0 !== strpos( $package, 'https://github.com/' . self::REPO . '/releases/download/' ) ) {
			return null;
		}
		return array(
			'version'   => $version,
			'package'   => $package,
			'url'       => isset( $data['html_url'] ) ? (string) $data['html_url'] : 'https://github.com/' . self::REPO . '/releases',
			'notes'     => isset( $data['body'] ) ? (string) $data['body'] : '',
			'published' => isset( $data['published_at'] ) ? (string) $data['published_at'] : '',
		);
	}
}
