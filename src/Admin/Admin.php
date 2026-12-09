<?php
/**
 * Admin menu, assets and form handlers.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Admin;

use Advercio\SEO\Core\AbstractModule;
use Advercio\SEO\Core\Capabilities;
use Advercio\SEO\Core\Conflicts;
use Advercio\SEO\Core\Cron;
use Advercio\SEO\Core\Logger;
use Advercio\SEO\Monitor\Auditor;
use Advercio\SEO\Monitor\Issues;
use Advercio\SEO\Monitor\NotFoundMonitor;
use Advercio\SEO\Redirects\Repository;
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
			'run_job'         => 'handle_run_job',
		);
		foreach ( $actions as $action => $method ) {
			add_action( 'admin_post_advercio_seo_' . $action, array( $this, $method ) );
		}
	}

	/**
	 * Menu definition: slug => [title, capability, renderer].
	 *
	 * @return array<string, array{0:string,1:string,2:string}>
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
		}
		Logger::log( 'info', 'automation', 'Job run manually', array( 'job' => $job ) );
		$this->back( 'automation', __( 'Job executed.', 'advercio-seo' ) );
	}
	// phpcs:enable
}
