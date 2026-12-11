<?php
/**
 * Admin menu, assets and form handlers.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Admin;

use Advercio\SEO\Ai\Assistant;
use Advercio\SEO\Core\AbstractModule;
use Advercio\SEO\Core\Capabilities;
use Advercio\SEO\Core\Conflicts;
use Advercio\SEO\Core\Cron;
use Advercio\SEO\Core\Logger;
use Advercio\SEO\Frontend\ThemeCompat;
use Advercio\SEO\Ga4\Api as Ga4Api;
use Advercio\SEO\Ga4\Connection as Ga4Connection;
use Advercio\SEO\Ga4\Sync as Ga4Sync;
use Advercio\SEO\Google\Client as GoogleClient;
use Advercio\SEO\Google\Grant;
use Advercio\SEO\Google\OAuth;
use Advercio\SEO\Google\SyncBase;
use Advercio\SEO\Gsc\Api as GscApi;
use Advercio\SEO\Gsc\Connection as GscConnection;
use Advercio\SEO\Gsc\Sync as GscSync;
use Advercio\SEO\Import\Csv;
use Advercio\SEO\Import\Datasets;
use Advercio\SEO\Links\InternalLinks;
use Advercio\SEO\Links\LinkMonitor;
use Advercio\SEO\Meta\Meta;
use Advercio\SEO\Migration\Migrator;
use Advercio\SEO\Monitor\Auditor;
use Advercio\SEO\Monitor\Availability;
use Advercio\SEO\Monitor\Issues;
use Advercio\SEO\Monitor\NotFoundMonitor;
use Advercio\SEO\Planner\Tasks;
use Advercio\SEO\Redirects\Repository;
use Advercio\SEO\SiteKit\SiteKit;
use Advercio\SEO\Sitemaps\Sitemaps;

defined( 'ABSPATH' ) || exit;

/**
 * Admin bootstrap. Loaded only in wp-admin.
 */
class Admin extends AbstractModule {

	/**
	 * Hook suffixes of plugin pages.
	 *
	 * @var string[]
	 */
	private $hooks = array();

	/**
	 * Module id.
	 *
	 * @return string
	 */
	public function id() {
		return 'admin';
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_notices', array( $this, 'conflict_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ADVERCIO_SEO_FILE ), array( $this, 'action_links' ) );

		$actions = array(
			'save_settings'   => 'handle_save_settings',
			'redirect_save'   => 'handle_redirect_save',
			'redirect_delete' => 'handle_redirect_delete',
			'redirect_toggle' => 'handle_redirect_toggle',
			'redirect_export' => 'handle_redirect_export',
			'redirect_import' => 'handle_redirect_import',
			'404_action'      => 'handle_404_action',
			'issue_action'    => 'handle_issue_action',
			'run_audit'       => 'handle_run_audit',
			'check_availability' => 'handle_check_availability',
			'theme_check'     => 'handle_theme_check',
			'run_job'         => 'handle_run_job',
			'bulk_save'       => 'handle_bulk_save',
			'migration_start' => 'handle_migration_start',
			'migration_step'  => 'handle_migration_step',
			'migration_rollback' => 'handle_migration_rollback',
			'migration_backup' => 'handle_migration_backup',
			'link_action'     => 'handle_link_action',
			'link_insert'     => 'handle_link_insert',
			'task_save'       => 'handle_task_save',
			'task_status'     => 'handle_task_status',
			'ai_key'          => 'handle_ai_key',
			'ai_consent'      => 'handle_ai_consent',
			'google_legacy_remove' => 'handle_google_legacy_remove',
			'sitekit_refresh' => 'handle_sitekit_refresh',
			'import_upload'   => 'handle_import_upload',
			'import_confirm'  => 'handle_import_confirm',
			'import_cancel'   => 'handle_import_cancel',
			'import_delete'   => 'handle_import_delete',
			'google_callback' => 'handle_google_callback',
			'gsc_connect'     => 'handle_gsc_connect',
			'gsc_property'    => 'handle_gsc_property',
			'gsc_sync'        => 'handle_gsc_sync',
			'gsc_disconnect'  => 'handle_gsc_disconnect',
			'ga4_connect'     => 'handle_ga4_connect',
			'ga4_property'    => 'handle_ga4_property',
			'ga4_sync'        => 'handle_ga4_sync',
			'ga4_disconnect'  => 'handle_ga4_disconnect',
		);
		foreach ( $actions as $action => $method ) {
			add_action( 'admin_post_advercio_seo_' . $action, array( $this, $method ) );
		}
	}

	/**
	 * Menu definition: slug => [title, capability, renderer]. PHP stores the numeric slug '404' as an int key.
	 *
	 * @return array<int|string, array{0:string,1:string,2:string}>
	 */
	public static function pages() {
		return array(
			''            => array( __( 'Overview', 'advercio-seo' ), Capabilities::VIEW_REPORTS, 'overview' ),
			'settings'    => array( __( 'SEO Settings', 'advercio-seo' ), Capabilities::MANAGE_SETTINGS, 'seo_settings' ),
			'content'     => array( __( 'Content Optimization', 'advercio-seo' ), Capabilities::VIEW_REPORTS, 'content' ),
			'keywords'    => array( __( 'Keyword Intelligence', 'advercio-seo' ), Capabilities::VIEW_REPORTS, 'keywords' ),
			'newsroom'    => array( __( 'Newsroom SEO', 'advercio-seo' ), Capabilities::VIEW_REPORTS, 'newsroom' ),
			'performance' => array( __( 'Search Performance', 'advercio-seo' ), Capabilities::VIEW_REPORTS, 'performance' ),
			'technical'   => array( __( 'Technical SEO', 'advercio-seo' ), Capabilities::VIEW_REPORTS, 'technical' ),
			'sitemaps'    => array( __( 'Sitemaps', 'advercio-seo' ), Capabilities::MANAGE_SETTINGS, 'sitemaps' ),
			'schema'      => array( __( 'Schema Manager', 'advercio-seo' ), Capabilities::MANAGE_SETTINGS, 'schema' ),
			'links'       => array( __( 'Internal Linking', 'advercio-seo' ), Capabilities::VIEW_REPORTS, 'links' ),
			'images'      => array( __( 'Image SEO', 'advercio-seo' ), Capabilities::VIEW_REPORTS, 'images' ),
			'redirects'   => array( __( 'Redirect Manager', 'advercio-seo' ), Capabilities::MANAGE_REDIRECTS, 'redirects' ),
			'404'         => array( __( 'Broken Links & 404s', 'advercio-seo' ), Capabilities::VIEW_REPORTS, 'not_found' ),
			'planner'     => array( __( 'Content Growth Planner', 'advercio-seo' ), Capabilities::VIEW_REPORTS, 'planner' ),
			'ai'          => array( __( 'AI Assistant', 'advercio-seo' ), Capabilities::MANAGE_INTEGRATIONS, 'ai' ),
			'automation'  => array( __( 'Automation Center', 'advercio-seo' ), Capabilities::RUN_AUDITS, 'automation' ),
			'reports'     => array( __( 'Reports & Activity', 'advercio-seo' ), Capabilities::VIEW_REPORTS, 'reports' ),
			'integrations' => array( __( 'Integrations', 'advercio-seo' ), Capabilities::MANAGE_INTEGRATIONS, 'integrations' ),
			'advanced'    => array( __( 'Settings', 'advercio-seo' ), Capabilities::MANAGE_SETTINGS, 'advanced' ),
		);
	}

	/**
	 * Register menu.
	 *
	 * @return void
	 */
	public function menu() {
		$pages = new Pages( $this->settings );
		$this->hooks[] = (string) add_menu_page(
			__( 'Advercio SEO', 'advercio-seo' ),
			__( 'Advercio SEO', 'advercio-seo' ),
			Capabilities::VIEW_REPORTS,
			'advercio-seo',
			array( $pages, 'overview' ),
			'dashicons-chart-area',
			58
		);
		foreach ( self::pages() as $slug => $def ) {
			$slug = (string) $slug;
			$this->hooks[] = (string) add_submenu_page(
				'advercio-seo',
				$def[0] . ' ‹ ' . __( 'Advercio SEO', 'advercio-seo' ),
				$def[0],
				$def[1],
				'advercio-seo' . ( '' !== $slug ? '-' . $slug : '' ),
				array( $pages, $def[2] )
			);
		}
	}

	/**
	 * Enqueue assets only on plugin screens and editors.
	 *
	 * @param string $hook Hook suffix.
	 * @return void
	 */
	public function assets( $hook ) {
		$is_ours   = in_array( $hook, $this->hooks, true );
		$is_editor = in_array( $hook, array( 'post.php', 'post-new.php', 'term.php', 'edit-tags.php' ), true );
		if ( ! $is_ours && ! $is_editor ) {
			return;
		}
		wp_enqueue_style( 'advercio-seo-admin', ADVERCIO_SEO_URL . 'assets/css/admin.css', array(), ADVERCIO_SEO_VERSION );
		wp_enqueue_script( 'advercio-seo-admin', ADVERCIO_SEO_URL . 'assets/js/admin.js', array( 'wp-api-fetch' ), ADVERCIO_SEO_VERSION, true );
		wp_localize_script(
			'advercio-seo-admin',
			'AdvercioSEO',
			array(
				'restNamespace' => 'advercio-seo/v1',
				'siteName'      => wp_strip_all_tags( get_bloginfo( 'name' ) ),
				'separator'     => (string) $this->settings->get( 'title_separator' ),
				'titleFormat'   => (string) $this->settings->get( 'title_format_singular' ),
				'homeUrl'       => home_url( '/' ),
				'i18n'          => array(
					'analyzing' => __( 'Analysing…', 'advercio-seo' ),
					'error'     => __( 'Analysis failed. Your changes are not affected.', 'advercio-seo' ),
					'good'      => __( 'Passed', 'advercio-seo' ),
					'ok'        => __( 'Improvements', 'advercio-seo' ),
					'problem'   => __( 'Problems', 'advercio-seo' ),
					'chars'     => __( 'characters', 'advercio-seo' ),
					'running'   => __( 'Running audit…', 'advercio-seo' ),
					'searchError' => __( 'Search data could not be loaded.', 'advercio-seo' ),
					'aiWorking'   => __( 'Asking the AI provider…', 'advercio-seo' ),
					'aiUse'       => __( 'Use', 'advercio-seo' ),
					/* translators: %s provider and model */
					'aiLabel'     => __( 'AI-generated by %s. Check facts and wording before you use one; nothing is saved until you update the post.', 'advercio-seo' ),
					'aiError'     => __( 'The AI request failed.', 'advercio-seo' ),
				),
			)
		);
		if ( $is_ours ) {
			wp_enqueue_media();
		}
	}

	/**
	 * Notice when another SEO plugin is active.
	 *
	 * @return void
	 */
	public function conflict_notice() {
		$conflicts = Conflicts::active();
		if ( ! $conflicts || ! current_user_can( Capabilities::MANAGE_SETTINGS ) || $this->settings->get( 'force_output' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( $screen && false === strpos( (string) $screen->id, 'advercio-seo' ) && 'plugins' !== $screen->id && 'dashboard' !== $screen->id ) {
			return;
		}
		printf(
			'<div class="notice notice-warning"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: %s plugin list */
					__( 'Advercio SEO detected another active SEO plugin (%s). To prevent duplicate titles, canonicals, schema and sitemaps, Advercio SEO frontend output is paused. Admin tools, redirects and monitoring keep working.', 'advercio-seo' ),
					implode( ', ', $conflicts )
				)
			)
		);
	}

	/**
	 * Plugin list links.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( Ui::url( 'settings' ) ) . '">' . esc_html__( 'Settings', 'advercio-seo' ) . '</a>' );
		return $links;
	}

	/**
	 * Verify capability + nonce, or die.
	 *
	 * @param string $cap    Capability.
	 * @param string $action Nonce action.
	 * @return void
	 */
	private function guard( $cap, $action ) {
		if ( ! current_user_can( $cap ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'advercio-seo' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * Redirect back with a notice.
	 *
	 * @param string               $slug Page slug.
	 * @param string               $text Notice.
	 * @param string               $type Type.
	 * @param array<string, mixed> $args Extra args.
	 * @return void
	 */
	private function back( $slug, $text, $type = 'success', array $args = array() ) {
		wp_safe_redirect( Ui::url( $slug, array_merge( $args, array( 'advercio_notice' => Ui::flash( $text, $type ) ) ) ) );
		exit;
	}

	// phpcs:disable WordPress.Security.NonceVerification -- every handler below calls guard() (capability + check_admin_referer) first.

	/**
	 * Save settings.
	 *
	 * @return void
	 */
	public function handle_save_settings() {
		$this->guard( Capabilities::MANAGE_SETTINGS, 'advercio_seo_save_settings' );
		$raw    = isset( $_POST['settings'] ) && is_array( $_POST['settings'] ) ? wp_unslash( $_POST['settings'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised by Settings::sanitize().
		$return = isset( $_POST['return'] ) ? sanitize_key( wp_unslash( $_POST['return'] ) ) : 'settings';
		$before = $this->settings->all();
		$after  = $this->settings->update( $raw );
		$changed = array_keys( array_diff_assoc( array_map( 'maybe_serialize', $after ), array_map( 'maybe_serialize', $before ) ) );
		if ( $changed ) {
			Logger::log( 'audit', 'settings', 'Settings updated', array( 'changed' => $changed ) );
		}
		Sitemaps::invalidate();
		delete_option( Sitemaps::REWRITE_OK ); // Re-flush rules in case sitemap/news toggled.
		$this->back( $return, __( 'Settings saved.', 'advercio-seo' ) );
	}

	/**
	 * Create/update redirect.
	 *
	 * @return void
	 */
	public function handle_redirect_save() {
		$this->guard( Capabilities::MANAGE_REDIRECTS, 'advercio_seo_redirect_save' );
		$id     = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$data   = array(
			'source'      => isset( $_POST['source'] ) ? (string) wp_unslash( $_POST['source'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Repository::prepare sanitises.
			'target'      => isset( $_POST['target'] ) ? (string) wp_unslash( $_POST['target'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			'status_code' => isset( $_POST['status_code'] ) ? absint( $_POST['status_code'] ) : 301,
			'match_type'  => isset( $_POST['match_type'] ) ? sanitize_key( wp_unslash( $_POST['match_type'] ) ) : 'exact',
			'query_mode'  => isset( $_POST['query_mode'] ) ? sanitize_key( wp_unslash( $_POST['query_mode'] ) ) : 'ignore',
			'note'        => isset( $_POST['note'] ) ? sanitize_text_field( wp_unslash( $_POST['note'] ) ) : '',
			'enabled'     => 1,
		);
		$from_404 = isset( $_POST['from_404'] ) ? absint( $_POST['from_404'] ) : 0;
		$result   = Repository::save( $data, $id );
		if ( is_wp_error( $result ) ) {
			$this->back( 'redirects', $result->get_error_message(), 'error' );
		}
		if ( $from_404 ) {
			NotFoundMonitor::set_status( $from_404, 'redirected' );
		}
		$this->back( 'redirects', __( 'Redirect saved.', 'advercio-seo' ) );
	}

	/**
	 * Delete redirect.
	 *
	 * @return void
	 */
	public function handle_redirect_delete() {
		$this->guard( Capabilities::MANAGE_REDIRECTS, 'advercio_seo_redirect_delete' );
		Repository::delete( isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0 );
		$this->back( 'redirects', __( 'Redirect deleted.', 'advercio-seo' ) );
	}

	/**
	 * Toggle redirect.
	 *
	 * @return void
	 */
	public function handle_redirect_toggle() {
		$this->guard( Capabilities::MANAGE_REDIRECTS, 'advercio_seo_redirect_toggle' );
		$id   = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$rule = Repository::get( $id );
		if ( $rule ) {
			Repository::set_enabled( $id, ! (int) $rule['enabled'] );
		}
		$this->back( 'redirects', __( 'Redirect updated.', 'advercio-seo' ) );
	}

	/**
	 * Export CSV.
	 *
	 * @return void
	 */
	public function handle_redirect_export() {
		$this->guard( Capabilities::MANAGE_REDIRECTS, 'advercio_seo_redirect_export' );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="advercio-redirects-' . gmdate( 'Y-m-d' ) . '.csv"' );
		echo Repository::export_csv(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download.
		exit;
	}

	/**
	 * Import CSV.
	 *
	 * @return void
	 */
	public function handle_redirect_import() {
		$this->guard( Capabilities::MANAGE_REDIRECTS, 'advercio_seo_redirect_import' );
		if ( empty( $_FILES['csv']['tmp_name'] ) || ! is_uploaded_file( $_FILES['csv']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$this->back( 'redirects', __( 'No file uploaded.', 'advercio-seo' ), 'error' );
		}
		if ( (int) $_FILES['csv']['size'] > 2 * MB_IN_BYTES ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$this->back( 'redirects', __( 'File too large (2 MB max).', 'advercio-seo' ), 'error' );
		}
		$csv    = (string) file_get_contents( $_FILES['csv']['tmp_name'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$result = Repository::import_csv( $csv );
		/* translators: 1: imported 2: skipped */
		$msg = sprintf( __( 'Imported %1$d redirect(s), skipped %2$d.', 'advercio-seo' ), $result['imported'], $result['skipped'] );
		if ( $result['errors'] ) {
			$msg .= ' ' . implode( ' ', $result['errors'] );
		}
		$this->back( 'redirects', $msg, $result['skipped'] ? 'warning' : 'success' );
	}

	/**
	 * 404 row actions.
	 *
	 * @return void
	 */
	public function handle_404_action() {
		$this->guard( Capabilities::MANAGE_REDIRECTS, 'advercio_seo_404_action' );
		$do = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
		if ( 'clear' === $do ) {
			NotFoundMonitor::clear();
			Logger::log( 'audit', '404', '404 log cleared' );
			$this->back( '404', __( '404 log cleared.', 'advercio-seo' ) );
		}
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		NotFoundMonitor::set_status( $id, 'ignore' === $do ? 'ignored' : 'open' );
		$this->back( '404', __( '404 entry updated.', 'advercio-seo' ) );
	}

	/**
	 * Issue actions.
	 *
	 * @return void
	 */
	public function handle_issue_action() {
		$this->guard( Capabilities::RUN_AUDITS, 'advercio_seo_issue_action' );
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$do = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
		$map = array(
			'ignore'  => 'ignored',
			'resolve' => 'resolved',
			'reopen'  => 'open',
		);
		if ( isset( $map[ $do ] ) ) {
			Issues::set_status( $id, $map[ $do ] );
		}
		$this->back( 'technical', __( 'Issue updated.', 'advercio-seo' ) );
	}

	/**
	 * Run audit now.
	 *
	 * @return void
	 */
	public function handle_run_audit() {
		$this->guard( Capabilities::RUN_AUDITS, 'advercio_seo_run_audit' );
		$result = null;
		$ran    = Cron::with_lock(
			'audit',
			function () use ( &$result ) {
				$result = ( new Auditor( $this->settings ) )->run();
			}
		);
		if ( ! $ran || ! is_array( $result ) ) {
			$this->back( 'technical', __( 'An audit is already running. Try again in a few minutes.', 'advercio-seo' ), 'warning' );
		}
		Logger::log( 'info', 'audit', 'Manual audit completed', $result );
		/* translators: 1: issues 2: resolved */
		$this->back( 'technical', sprintf( __( 'Audit complete: %1$d open finding(s), %2$d resolved since last run.', 'advercio-seo' ), $result['issues'], $result['resolved'] ) );
	}

	/**
	 * Run the availability monitor now.
	 *
	 * @return void
	 */
	public function handle_check_availability() {
		$this->guard( Capabilities::RUN_AUDITS, 'advercio_seo_check_availability' );
		$result = null;
		$ran    = Cron::with_lock(
			'availability',
			function () use ( &$result ) {
				$result = ( new Availability( $this->settings ) )->run();
			}
		);
		if ( ! $ran || ! is_array( $result ) ) {
			$this->back( 'technical', __( 'An availability check is already running. Try again in a few minutes.', 'advercio-seo' ), 'warning' );
		}
		Logger::log( 'info', 'monitor', 'Manual availability check', $result );
		/* translators: 1: URLs checked 2: findings */
		$this->back( 'technical', sprintf( __( 'Availability check complete: %1$d URL(s) checked, %2$d finding(s).', 'advercio-seo' ), $result['checked'], $result['issues'] ) );
	}

	/**
	 * Fetch sample pages and check the theme's head output for duplicate SEO tags.
	 *
	 * @return void
	 */
	public function handle_theme_check() {
		$this->guard( Capabilities::MANAGE_INTEGRATIONS, 'advercio_seo_theme_check' );
		$result = ThemeCompat::run_check();
		$issues = 0;
		foreach ( $result['pages'] as $page ) {
			$issues += ( '' !== $page['error'] || $page['duplicates'] ) ? 1 : 0;
		}
		Logger::log(
			'info',
			'integrations',
			'Theme output check',
			array(
				'pages' => count( $result['pages'] ),
				'with_findings' => $issues,
			)
		);
		/* translators: 1: pages checked 2: pages with findings */
		$this->back( 'integrations', sprintf( __( 'Theme check complete: %1$d page(s) checked, %2$d with findings.', 'advercio-seo' ), count( $result['pages'] ), $issues ), $issues ? 'warning' : 'success' );
	}

	/**
	 * Manually run a scheduled job.
	 *
	 * @return void
	 */
	public function handle_run_job() {
		$this->guard( Capabilities::RUN_AUDITS, 'advercio_seo_run_job' );
		$job  = isset( $_GET['job'] ) ? sanitize_key( wp_unslash( $_GET['job'] ) ) : '';
		$cron = new Cron( $this->settings );
		if ( 'daily' === $job ) {
			$cron->run_daily();
		} elseif ( 'sitemap' === $job ) {
			Sitemaps::invalidate();
		} elseif ( 'audit' === $job ) {
			$cron->run_audit();
		} elseif ( 'links' === $job ) {
			( new LinkMonitor( $this->settings ) )->run();
		} elseif ( 'availability' === $job ) {
			Cron::with_lock(
				'availability',
				function () {
					( new Availability( $this->settings ) )->run();
				}
			);
		}
		Logger::log( 'info', 'automation', 'Job run manually', array( 'job' => $job ) );
		$this->back( 'automation', __( 'Job executed.', 'advercio-seo' ) );
	}

	/**
	 * Bulk metadata editor save. Only rows whose values changed are written.
	 *
	 * @return void
	 */
	public function handle_bulk_save() {
		$this->guard( Capabilities::EDIT_META, 'advercio_seo_bulk_save' );
		$rows    = isset( $_POST['rows'] ) && is_array( $_POST['rows'] ) ? wp_unslash( $_POST['rows'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value sanitised by Meta::sanitize().
		$return  = isset( $_POST['return_args'] ) ? (string) wp_unslash( $_POST['return_args'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- parsed + whitelisted below.
		$fields  = Meta::post_fields();
		$allowed = array( 'title', 'description', 'focus_keyword', 'robots_index' );
		$saved   = 0;
		$denied  = 0;
		foreach ( array_slice( $rows, 0, 200, true ) as $post_id => $values ) {
			$post_id = absint( $post_id );
			if ( ! $post_id || ! is_array( $values ) ) {
				continue;
			}
			if ( ! Capabilities::can_edit_post_seo( $post_id ) ) {
				++$denied;
				continue;
			}
			$changed = false;
			foreach ( $allowed as $field ) {
				if ( ! isset( $values[ $field ], $values[ $field . '__orig' ] ) || (string) $values[ $field ] === (string) $values[ $field . '__orig' ] ) {
					continue;
				}
				$value = Meta::sanitize( $fields[ $field ][1], $values[ $field ] );
				if ( '' === $value ) {
					delete_post_meta( $post_id, Meta::PREFIX . $field );
				} else {
					update_post_meta( $post_id, Meta::PREFIX . $field, wp_slash( $value ) );
				}
				$changed = true;
			}
			if ( $changed ) {
				++$saved;
			}
		}
		if ( $saved ) {
			Logger::log( 'audit', 'bulk-editor', 'Bulk metadata saved', array( 'posts' => $saved ) );
		}
		parse_str( $return, $args );
		$args = array_intersect_key( (array) $args, array_flip( array( 'view', 'post_type', 's', 'filter', 'paged' ) ) );
		$args = array_map( 'sanitize_text_field', array_map( 'strval', $args ) );
		/* translators: 1: saved 2: denied */
		$msg = sprintf( __( 'Updated %1$d post(s). %2$d skipped (no permission).', 'advercio-seo' ), $saved, $denied );
		$this->back( 'content', $msg, $denied ? 'warning' : 'success', $args );
	}

	/**
	 * Start a migration run.
	 *
	 * @return void
	 */
	public function handle_migration_start() {
		$this->guard( Capabilities::MANAGE_SETTINGS, 'advercio_seo_migration_start' );
		$source = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';
		if ( empty( $_POST['confirm_backup'] ) ) {
			$this->back(
				'advanced',
				__( 'Please confirm that you have downloaded a backup first.', 'advercio-seo' ),
				'error',
				array(
					'tab' => 'migration',
					'preview' => $source,
				)
			);
		}
		$run = Migrator::start(
			$source,
			array(
				'overwrite' => ! empty( $_POST['overwrite'] ),
				'terms'     => ! empty( $_POST['terms'] ),
				'redirects' => ! empty( $_POST['redirects'] ),
			)
		);
		if ( is_wp_error( $run ) ) {
			$this->back( 'advanced', $run->get_error_message(), 'error', array( 'tab' => 'migration' ) );
		}
		$this->migration_continue( (string) $run );
	}

	/**
	 * Continue a migration run.
	 *
	 * @return void
	 */
	public function handle_migration_step() {
		$this->guard( Capabilities::MANAGE_SETTINGS, 'advercio_seo_migration_step' );
		$this->migration_continue( isset( $_POST['run'] ) ? sanitize_text_field( wp_unslash( $_POST['run'] ) ) : '' );
	}

	/**
	 * Process batches for ~15 seconds, then return to the screen.
	 *
	 * @param string $run Run id.
	 * @return void
	 */
	private function migration_continue( $run ) {
		$deadline = microtime( true ) + 15;
		do {
			$state = Migrator::step( $run, 100 );
		} while ( is_array( $state ) && 'running' === $state['status'] && microtime( true ) < $deadline );
		if ( is_wp_error( $state ) ) {
			$this->back( 'advanced', $state->get_error_message(), 'error', array( 'tab' => 'migration' ) );
		}
		$done = 'running' !== $state['status'];
		$this->back(
			'advanced',
			$done ? __( 'Migration complete. Review the verification below.', 'advercio-seo' ) : __( 'Migration in progress…', 'advercio-seo' ),
			'success',
			array(
				'tab' => 'migration',
				'run' => $run,
			)
		);
	}

	/**
	 * Roll back a run.
	 *
	 * @return void
	 */
	public function handle_migration_rollback() {
		$this->guard( Capabilities::MANAGE_SETTINGS, 'advercio_seo_migration_rollback' );
		$run = isset( $_POST['run'] ) ? sanitize_text_field( wp_unslash( $_POST['run'] ) ) : '';
		$res = Migrator::rollback( $run );
		if ( is_wp_error( $res ) ) {
			$this->back( 'advanced', $res->get_error_message(), 'error', array( 'tab' => 'migration' ) );
		}
		/* translators: 1: restored 2: kept */
		$this->back( 'advanced', sprintf( __( 'Rolled back: %1$d value(s) restored, %2$d kept because they were edited after the migration.', 'advercio-seo' ), $res['restored'], $res['skipped'] ), 'success', array( 'tab' => 'migration' ) );
	}

	/**
	 * Download a JSON backup (all data, or one run's journal).
	 *
	 * @return void
	 */
	public function handle_migration_backup() {
		$this->guard( Capabilities::MANAGE_SETTINGS, 'advercio_seo_migration_backup' );
		$run  = isset( $_GET['run'] ) ? sanitize_text_field( wp_unslash( $_GET['run'] ) ) : '';
		$data = '' !== $run ? array(
			'run'     => Migrator::run( $run ),
			'journal' => Migrator::journal_rows( $run ),
		) : Migrator::backup();
		Logger::log( 'audit', 'migration', 'Backup downloaded', array( 'run' => $run ) );
		nocache_headers();
		header( 'Content-Type: application/json; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="advercio-seo-' . ( '' !== $run ? 'journal-' . sanitize_file_name( $run ) : 'backup' ) . '-' . gmdate( 'Y-m-d-His' ) . '.json"' );
		echo wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON download.
		exit;
	}

	/**
	 * Link scanner actions.
	 *
	 * @return void
	 */
	public function handle_link_action() {
		$this->guard( Capabilities::RUN_AUDITS, 'advercio_seo_link_action' );
		$do = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
		if ( 'reindex' === $do ) {
			LinkMonitor::reset_index();
			$n = 0;
			$deadline = microtime( true ) + 15;
			do {
				$batch = LinkMonitor::index_batch( 100 );
				$n    += $batch;
			} while ( $batch > 0 && ! LinkMonitor::state()['complete'] && microtime( true ) < $deadline );
			$return = isset( $_GET['return'] ) && 'links' === $_GET['return'] ? 'links' : '404';
			/* translators: %d posts */
			$this->back( $return, sprintf( __( 'Indexed links in %d post(s). Remaining posts are indexed hourly.', 'advercio-seo' ), $n ) );
		}
		if ( 'check' === $do ) {
			if ( ! $this->settings->get( 'link_check_enabled' ) ) {
				$this->back( '404', __( 'Link checking is turned off.', 'advercio-seo' ), 'warning' );
			}
			$checked = 0;
			Cron::with_lock(
				'links',
				function () use ( &$checked ) {
					$checked = LinkMonitor::check_batch( 15, 3 );
				},
				300
			);
			/* translators: %d urls */
			$this->back( '404', sprintf( __( 'Checked %d URL(s).', 'advercio-seo' ), $checked ) );
		}
		if ( 'recheck' === $do ) {
			LinkMonitor::recheck( isset( $_GET['hash'] ) ? sanitize_key( wp_unslash( $_GET['hash'] ) ) : '' );
			$this->back( '404', __( 'URL queued for re-checking.', 'advercio-seo' ) );
		}
		$this->back( '404', __( 'Unknown action.', 'advercio-seo' ), 'error' );
	}

	/**
	 * Insert one approved internal link (the user must be able to edit the source post).
	 *
	 * @return void
	 */
	public function handle_link_insert() {
		$this->guard( Capabilities::VIEW_REPORTS, 'advercio_seo_link_insert' );
		$source = isset( $_POST['source'] ) ? absint( $_POST['source'] ) : 0;
		$target = isset( $_POST['target'] ) ? absint( $_POST['target'] ) : 0;
		$phrase = isset( $_POST['phrase'] ) ? sanitize_text_field( wp_unslash( $_POST['phrase'] ) ) : '';
		$result = InternalLinks::apply( $source, $target, $phrase );
		$args   = array(
			'view' => 'suggest',
			'post' => $target,
		);
		if ( is_wp_error( $result ) ) {
			$this->back( 'links', $result->get_error_message(), 'error', $args );
		}
		/* translators: 1: anchor phrase, 2: post title */
		$this->back( 'links', sprintf( __( 'Linked "%1$s" in "%2$s".', 'advercio-seo' ), $phrase, get_the_title( $source ) ), 'success', $args );
	}

	/**
	 * Create a planner task.
	 *
	 * @return void
	 */
	public function handle_task_save() {
		$this->guard( Capabilities::EDIT_META, 'advercio_seo_task_save' );
		$data   = isset( $_POST['task'] ) && is_array( $_POST['task'] ) ? wp_unslash( $_POST['task'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised in Tasks::create().
		$view   = isset( $_POST['return_view'] ) && 'recommend' === $_POST['return_view'] ? 'recommend' : 'plan';
		$result = Tasks::create( $data );
		if ( is_wp_error( $result ) ) {
			$this->back( 'planner', $result->get_error_message(), 'error', array( 'view' => $view ) );
		}
		$this->back( 'planner', __( 'Task added to the plan.', 'advercio-seo' ), 'success', array( 'view' => $view ) );
	}

	/**
	 * Update or delete a planner task. Assignees can update their own tasks.
	 *
	 * @return void
	 */
	public function handle_task_status() {
		$this->guard( Capabilities::VIEW_REPORTS, 'advercio_seo_task_status' );
		$id     = isset( $_POST['task'] ) ? absint( $_POST['task'] ) : 0;
		$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
		$result = 'delete' === $status ? Tasks::delete( $id ) : Tasks::set_status( $id, $status );
		if ( is_wp_error( $result ) ) {
			$this->back( 'planner', $result->get_error_message(), 'error' );
		}
		$this->back( 'planner', 'delete' === $status ? __( 'Task deleted.', 'advercio-seo' ) : __( 'Task updated.', 'advercio-seo' ) );
	}

	/**
	 * Save the AI provider, model and key.
	 *
	 * @return void
	 */
	public function handle_ai_key() {
		$this->guard( Capabilities::MANAGE_INTEGRATIONS, 'advercio_seo_ai_key' );
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : 'save';
		if ( 'delete' === $do ) {
			Assistant::set_key( '' );
			Logger::log( 'info', 'ai', 'AI API key deleted' );
			$this->back( 'ai', __( 'API key deleted.', 'advercio-seo' ) );
		}
		$provider = isset( $_POST['ai_provider'] ) ? sanitize_key( wp_unslash( $_POST['ai_provider'] ) ) : 'anthropic';
		if ( ! array_key_exists( $provider, Assistant::provider_classes() ) ) {
			$this->back( 'ai', __( 'Unknown provider.', 'advercio-seo' ), 'error' );
		}
		$model = isset( $_POST['ai_model'] ) ? sanitize_text_field( wp_unslash( $_POST['ai_model'] ) ) : '';
		if ( '' !== $model && ! preg_match( '/^[A-Za-z0-9._:\/-]{1,100}$/', $model ) ) {
			$this->back( 'ai', __( 'That model name is not valid.', 'advercio-seo' ), 'error' );
		}
		$this->settings->update(
			array(
				'ai_provider' => $provider,
				'ai_model'    => $model,
			)
		);
		$key = isset( $_POST['ai_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['ai_key'] ) ) ) : '';
		if ( '' !== $key ) {
			Assistant::set_key( $key );
			Logger::log( 'info', 'ai', 'AI API key stored', array( 'provider' => $provider ) );
		}
		$this->back( 'ai', __( 'AI settings saved.', 'advercio-seo' ) );
	}

	/**
	 * Record or withdraw consent to send content to the AI provider.
	 *
	 * @return void
	 */
	public function handle_ai_consent() {
		$this->guard( Capabilities::MANAGE_INTEGRATIONS, 'advercio_seo_ai_consent' );
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		if ( 'withdraw' === $do ) {
			Assistant::withdraw_consent();
			$this->back( 'ai', __( 'Consent withdrawn. Nothing will be sent to the provider.', 'advercio-seo' ) );
		}
		if ( 'give' === $do && ! empty( $_POST['agree'] ) ) {
			( new Assistant( $this->settings ) )->give_consent();
			$this->back( 'ai', __( 'Consent recorded.', 'advercio-seo' ) );
		}
		$this->back( 'ai', __( 'Tick the box to record consent.', 'advercio-seo' ), 'warning' );
	}

	/**
	 * Remove the v0.2.0 direct Google connection: revoke and delete tokens and the stored
	 * client, optionally delete the data it synced.
	 *
	 * @return void
	 */
	public function handle_google_legacy_remove() {
		$this->guard( Capabilities::MANAGE_INTEGRATIONS, 'advercio_seo_google_legacy_remove' );
		GoogleClient::forget();
		if ( ! empty( $_POST['delete_data'] ) ) {
			GscSync::delete_data();
			Ga4Sync::delete_data();
		}
		$this->back( 'integrations', __( 'The old direct Google connection was removed and its access revoked at Google.', 'advercio-seo' ) );
	}

	/**
	 * Clear the current user's cached Site Kit data.
	 *
	 * @return void
	 */
	public function handle_sitekit_refresh() {
		$this->guard( Capabilities::VIEW_REPORTS, 'advercio_seo_sitekit_refresh' );
		SiteKit::clear_cache();
		$return = isset( $_POST['return'] ) && 'performance' === $_POST['return'] ? 'performance' : 'integrations';
		$this->back( $return, __( 'Site Kit data refreshed.', 'advercio-seo' ) );
	}

	/**
	 * Upload a CSV export and show a preview (nothing is imported yet).
	 *
	 * @return void
	 */
	public function handle_import_upload() {
		$this->guard( Capabilities::MANAGE_INTEGRATIONS, 'advercio_seo_import_upload' );
		if ( empty( $_FILES['csv']['tmp_name'] ) || ! is_uploaded_file( $_FILES['csv']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$this->back( 'integrations', __( 'No file uploaded.', 'advercio-seo' ), 'error', array( 'tab' => 'import' ) );
		}
		if ( (int) $_FILES['csv']['size'] > 5 * MB_IN_BYTES ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$this->back( 'integrations', __( 'File too large (5 MB max).', 'advercio-seo' ), 'error', array( 'tab' => 'import' ) );
		}
		$name = isset( $_FILES['csv']['name'] ) ? sanitize_file_name( wp_unslash( $_FILES['csv']['name'] ) ) : 'import.csv'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( ! preg_match( '/\.(csv|txt|tsv)$/i', $name ) ) {
			$this->back( 'integrations', __( 'Upload a .csv file exported from Search Console or GA4.', 'advercio-seo' ), 'error', array( 'tab' => 'import' ) );
		}
		$type    = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : '';
		$content = (string) file_get_contents( $_FILES['csv']['tmp_name'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$parsed  = Csv::parse(
			$content,
			$type,
			array(
				'start'             => isset( $_POST['start'] ) ? sanitize_text_field( wp_unslash( $_POST['start'] ) ) : '',
				'end'               => isset( $_POST['end'] ) ? sanitize_text_field( wp_unslash( $_POST['end'] ) ) : '',
				'organic_confirmed' => ! empty( $_POST['organic_confirmed'] ),
			)
		);
		$token = Datasets::stash( $parsed, $name, hash( 'sha256', $content ) );
		wp_safe_redirect( Ui::url( 'integrations', array( 'preview' => $token ) ) . '#advercio-import' );
		exit;
	}

	/**
	 * Import a previewed file.
	 *
	 * @return void
	 */
	public function handle_import_confirm() {
		$this->guard( Capabilities::MANAGE_INTEGRATIONS, 'advercio_seo_import_confirm' );
		$token   = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		$preview = Datasets::preview( $token );
		if ( null === $preview ) {
			$this->back( 'integrations', __( 'The preview expired. Upload the file again.', 'advercio-seo' ), 'error' );
		}
		$replace = isset( $_POST['replace'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['replace'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- absint.
		$result  = Datasets::import( $preview, $replace );
		if ( is_wp_error( $result ) ) {
			$this->back( 'integrations', $result->get_error_message(), 'error', array( 'preview' => $token ) );
		}
		Datasets::discard( $token );
		$set = Datasets::get( $result );
		/* translators: 1: rows 2: start 3: end */
		$this->back( 'integrations', sprintf( __( 'Imported %1$d row(s) for %2$s to %3$s. The data is labelled as manually imported.', 'advercio-seo' ), $set ? $set['row_count'] : 0, $set ? $set['period_start'] : '', $set ? $set['period_end'] : '' ) );
	}

	/**
	 * Discard a preview.
	 *
	 * @return void
	 */
	public function handle_import_cancel() {
		$this->guard( Capabilities::MANAGE_INTEGRATIONS, 'advercio_seo_import_cancel' );
		Datasets::discard( isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '' );
		$this->back( 'integrations', __( 'Import cancelled.', 'advercio-seo' ), 'warning' );
	}

	/**
	 * Remove an imported dataset.
	 *
	 * @return void
	 */
	public function handle_import_delete() {
		$this->guard( Capabilities::MANAGE_INTEGRATIONS, 'advercio_seo_import_delete' );
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		if ( ! Datasets::delete( $id ) ) {
			$this->back( 'integrations', __( 'Dataset not found.', 'advercio-seo' ), 'error' );
		}
		$this->back( 'integrations', __( 'Imported dataset removed.', 'advercio-seo' ) );
	}

	/**
	 * Stop direct-connection actions while that connection is switched off.
	 *
	 * @return void
	 */
	private function direct_guard() {
		if ( ! GoogleClient::is_enabled() ) {
			$this->back( 'integrations', __( 'The direct Google connection is not available yet. Use Site Kit or CSV import.', 'advercio-seo' ), 'warning' );
		}
	}

	/**
	 * Send the user to Google's consent screen.
	 *
	 * @param Grant $grant Grant.
	 * @return void
	 */
	private function connect( Grant $grant ) {
		$url = $grant->begin();
		if ( is_wp_error( $url ) ) {
			$this->back( 'integrations', $url->get_error_message(), 'error' );
		}
		add_filter(
			'allowed_redirect_hosts',
			static function ( $hosts ) {
				$hosts[] = 'accounts.google.com';
				return $hosts;
			}
		);
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Connect Search Console.
	 *
	 * @return void
	 */
	public function handle_gsc_connect() {
		$this->guard( Capabilities::MANAGE_INTEGRATIONS, 'advercio_seo_gsc_connect' );
		$this->direct_guard();
		$this->connect( GscConnection::grant() );
	}

	/**
	 * Connect GA4.
	 *
	 * @return void
	 */
	public function handle_ga4_connect() {
		$this->guard( Capabilities::MANAGE_INTEGRATIONS, 'advercio_seo_ga4_connect' );
		$this->direct_guard();
		$this->connect( Ga4Connection::grant() );
	}

	/**
	 * OAuth callback from Google for every service. CSRF protection is the single-use,
	 * user-bound state parameter (a WordPress nonce cannot travel through Google); the
	 * state also tells which service started the request.
	 *
	 * @return void
	 */
	public function handle_google_callback() {
		if ( ! current_user_can( Capabilities::MANAGE_INTEGRATIONS ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'advercio-seo' ), 403 );
		}
		$this->direct_guard();
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		$grant = GscConnection::grant();
		foreach ( Grant::all() as $candidate ) {
			if ( $candidate->has_pending( $state ) ) {
				$grant = $candidate;
				break;
			}
		}
		if ( isset( $_GET['error'] ) ) {
			$err = sanitize_key( wp_unslash( $_GET['error'] ) );
			$grant->complete( $state, '' ); // Consume the state.
			$this->back( 'integrations', 'access_denied' === $err ? __( 'Connection cancelled on Google’s consent screen.', 'advercio-seo' ) : __( 'Google returned an error:', 'advercio-seo' ) . ' ' . $err, 'warning' );
		}
		$code   = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		$result = $grant->complete( $state, $code );
		if ( is_wp_error( $result ) ) {
			$this->back( 'integrations', $result->get_error_message(), 'error' );
		}
		if ( 'ga4' === $grant->id ) {
			$props = Ga4Api::properties();
			if ( ! is_wp_error( $props ) && 1 === count( $props ) ) {
				Ga4Connection::set_property( $props[0]['id'], $props[0]['name'] );
				/* translators: %s property name */
				$this->back( 'integrations', sprintf( __( 'GA4 connected. Property %s was selected because it is the only one available. Data appears after the first sync.', 'advercio-seo' ), $props[0]['name'] ) );
			}
			$this->back( 'integrations', __( 'GA4 connected. Choose the GA4 property for this site.', 'advercio-seo' ) );
		}
		$sites = GscApi::sites();
		if ( ! is_wp_error( $sites ) ) {
			$match = OAuth::match_property( wp_list_pluck( $sites, 'site_url' ), home_url( '/' ) );
			if ( '' !== $match ) {
				GscConnection::set_property( $match );
				/* translators: %s property */
				$this->back( 'integrations', sprintf( __( 'Connected. Property %s was selected because it matches this site. Data appears after the first sync.', 'advercio-seo' ), $match ) );
			}
		}
		$this->back( 'integrations', __( 'Connected. Choose the Search Console property for this site.', 'advercio-seo' ) );
	}

	/**
	 * Select the Search Console property (must be one the account can read).
	 *
	 * @return void
	 */
	public function handle_gsc_property() {
		$this->guard( Capabilities::MANAGE_INTEGRATIONS, 'advercio_seo_gsc_property' );
		$this->direct_guard();
		$property = isset( $_POST['property'] ) ? sanitize_text_field( wp_unslash( $_POST['property'] ) ) : '';
		$sites    = GscApi::sites();
		if ( is_wp_error( $sites ) ) {
			$this->back( 'integrations', $sites->get_error_message(), 'error' );
		}
		if ( ! in_array( $property, wp_list_pluck( $sites, 'site_url' ), true ) ) {
			$this->back( 'integrations', __( 'That property is not available to the connected Google account.', 'advercio-seo' ), 'error' );
		}
		GscConnection::set_property( $property );
		$this->back( 'integrations', __( 'Property saved. Data appears after the first sync.', 'advercio-seo' ) );
	}

	/**
	 * Select the GA4 property (must be one the account can read).
	 *
	 * @return void
	 */
	public function handle_ga4_property() {
		$this->guard( Capabilities::MANAGE_INTEGRATIONS, 'advercio_seo_ga4_property' );
		$this->direct_guard();
		$property = isset( $_POST['property'] ) ? sanitize_text_field( wp_unslash( $_POST['property'] ) ) : '';
		$props    = Ga4Api::properties();
		if ( is_wp_error( $props ) ) {
			$this->back( 'integrations', $props->get_error_message(), 'error' );
		}
		foreach ( $props as $p ) {
			if ( $p['id'] === $property ) {
				Ga4Connection::set_property( $p['id'], $p['name'] );
				delete_transient( 'advercio_seo_ga4_properties' );
				$this->back( 'integrations', __( 'GA4 property saved. Data appears after the first sync.', 'advercio-seo' ) );
			}
		}
		$this->back( 'integrations', __( 'That property is not available to the connected Google account.', 'advercio-seo' ), 'error' );
	}

	/**
	 * Run a time-boxed sync now.
	 *
	 * @param string                 $lock  Lock name.
	 * @param class-string<SyncBase> $sync  Sync class.
	 * @param string                 $label Label for the notice.
	 * @return void
	 */
	private function sync_now( $lock, $sync, $label ) {
		$result = array(
			'days'  => 0,
			'error' => '',
		);
		$ran    = Cron::with_lock(
			$lock,
			function () use ( &$result, $sync ) {
				$deadline = microtime( true ) + 20;
				do {
					$pass            = $sync::run( 3, (int) $this->settings->get( 'gsc_backfill_days', 90 ) );
					$result['days'] += $pass['days'];
					$result['error'] = $pass['error'];
					$state           = $sync::state();
				} while ( $pass['days'] > 0 && '' === $pass['error'] && ! $state['complete'] && microtime( true ) < $deadline );
			},
			300
		);
		$return = isset( $_POST['return'] ) && 'performance' === $_POST['return'] ? 'performance' : 'integrations';
		if ( ! $ran ) {
			$this->back( $return, __( 'A sync is already running.', 'advercio-seo' ), 'warning' );
		}
		if ( '' !== $result['error'] ) {
			$this->back( $return, $result['error'], 'error' );
		}
		/* translators: 1: days 2: service name */
		$msg   = sprintf( __( 'Synced %1$d day(s) of %2$s data.', 'advercio-seo' ), $result['days'], $label );
		$state = $sync::state();
		if ( ! $state['complete'] ) {
			$msg .= ' ' . __( 'Older days continue to sync in the background every hour.', 'advercio-seo' );
		}
		$this->back( $return, $msg );
	}

	/**
	 * Sync Search Console now.
	 *
	 * @return void
	 */
	public function handle_gsc_sync() {
		$this->guard( Capabilities::MANAGE_INTEGRATIONS, 'advercio_seo_gsc_sync' );
		$this->direct_guard();
		$this->sync_now( 'gsc', GscSync::class, __( 'Search Console', 'advercio-seo' ) );
	}

	/**
	 * Sync GA4 now.
	 *
	 * @return void
	 */
	public function handle_ga4_sync() {
		$this->guard( Capabilities::MANAGE_INTEGRATIONS, 'advercio_seo_ga4_sync' );
		$this->direct_guard();
		$this->sync_now( 'ga4', Ga4Sync::class, __( 'GA4', 'advercio-seo' ) );
	}

	/**
	 * Disconnect Search Console (optionally delete its data).
	 *
	 * @return void
	 */
	public function handle_gsc_disconnect() {
		$this->guard( Capabilities::MANAGE_INTEGRATIONS, 'advercio_seo_gsc_disconnect' );
		GscConnection::disconnect();
		if ( ! empty( $_POST['delete_data'] ) ) {
			GscSync::delete_data();
		}
		$this->back( 'integrations', __( 'Search Console disconnected and access revoked at Google.', 'advercio-seo' ) );
	}

	/**
	 * Disconnect GA4 (optionally delete its data).
	 *
	 * @return void
	 */
	public function handle_ga4_disconnect() {
		$this->guard( Capabilities::MANAGE_INTEGRATIONS, 'advercio_seo_ga4_disconnect' );
		Ga4Connection::grant()->disconnect();
		if ( ! empty( $_POST['delete_data'] ) ) {
			Ga4Sync::delete_data();
		}
		$this->back( 'integrations', __( 'GA4 disconnected and access revoked at Google.', 'advercio-seo' ) );
	}
	// phpcs:enable
}
