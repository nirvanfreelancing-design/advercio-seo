<?php
/**
 * Plugin kernel.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO;

use Advercio\SEO\Core\Module;
use Advercio\SEO\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Boots modules. Admin-only modules are never loaded on public requests.
 */
final class Plugin {

	/**
	 * Singleton.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Loaded modules keyed by id.
	 *
	 * @var array<string, Module>
	 */
	private $modules = array();

	/**
	 * Settings service.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Get instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Boot hook callback (plugins_loaded).
	 *
	 * @return void
	 */
	public static function boot() {
		self::instance()->init();
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->settings = new Settings();
	}

	/**
	 * Settings accessor.
	 *
	 * @return Settings
	 */
	public function settings() {
		return $this->settings;
	}

	/**
	 * Fetch a loaded module.
	 *
	 * @param string $id Module id.
	 * @return Module|null
	 */
	public function module( $id ) {
		return isset( $this->modules[ $id ] ) ? $this->modules[ $id ] : null;
	}

	/**
	 * Initialise.
	 *
	 * @return void
	 */
	private function init() {
		add_action( 'init', array( $this, 'load_textdomain' ), 0 );
		add_action( 'init', array( Core\Installer::class, 'maybe_upgrade' ), 1 );

		foreach ( $this->module_classes() as $class ) {
			$module = new $class( $this->settings );
			if ( ! $module instanceof Module ) {
				continue;
			}
			if ( $module->is_active() ) {
				$module->register();
				$this->modules[ $module->id() ] = $module;
			}
		}

		/**
		 * Fires after Advercio SEO modules are registered. Integrations hook here.
		 *
		 * @param Plugin $plugin Plugin instance.
		 */
		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( '\\WP_CLI' ) ) {
			\WP_CLI::add_command( 'advercio-seo', Cli\Command::class );
		}

		do_action( 'advercio_seo_loaded', $this );
	}

	/**
	 * Load translations (on init, as required since WordPress 6.7).
	 *
	 * @return void
	 */
	public function load_textdomain() {
		load_plugin_textdomain( 'advercio-seo', false, dirname( plugin_basename( ADVERCIO_SEO_FILE ) ) . '/languages' );
	}

	/**
	 * Module class list. Filterable so extensions can add modules.
	 *
	 * @return string[]
	 */
	private function module_classes() {
		$classes = array(
			Core\Capabilities::class,
			Core\Cron::class,
			Core\Updater::class,
			Meta\MetaRegistry::class,
			Frontend\Head::class,
			Frontend\Breadcrumbs::class,
			Schema\SchemaOutput::class,
			Sitemaps\Sitemaps::class,
			Frontend\RobotsTxt::class,
			Redirects\RedirectHandler::class,
			Monitor\NotFoundMonitor::class,
			Monitor\Availability::class,
			Rest\RestApi::class,
			Newsroom\Newsroom::class,
			Links\LinkMonitor::class,
			Gsc\Sync::class,
			Ga4\Sync::class,
		);
		if ( is_admin() ) {
			$classes[] = Admin\Admin::class;
			$classes[] = Admin\MetaBox::class;
			$classes[] = Admin\TermFields::class;
			$classes[] = Admin\UserFields::class;
		}

		/**
		 * Filter module classes.
		 *
		 * @param string[] $classes Fully-qualified class names implementing Module.
		 */
		return (array) apply_filters( 'advercio_seo_modules', $classes );
	}
}
