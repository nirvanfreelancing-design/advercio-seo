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
use Advercio\SEO\Gsc\Api as GscApi;
use Advercio\SEO\Gsc\Connection as GscConnection;
use Advercio\SEO\Gsc\Sync as GscSync;
use Advercio\SEO\Links\LinkMonitor;
use Advercio\SEO\Meta\Meta;
use Advercio\SEO\Migration\Migrator;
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
			'bulk_save'       => 'handle_bulk_save',
			'migration_start' => 'handle_migration_start',
			'migration_step'  => 'handle_migration_step',
			'migration_rollback' => 'handle_migration_rollback',
			'migration_backup' => 'handle_migration_backup',
			'link_action'     => 'handle_link_action',
			'gsc_save_client' => 'handle_gsc_save_client',
			'gsc_connect'     => 'handle_gsc_connect',
			'gsc_callback'    => 'handle_gsc_callback',
			'gsc_property'    => 'handle_gsc_property',
			'gsc_sync'        => 'handle_gsc_sync',
			'gsc_disconnect'  => 'handle_gsc_disconnect',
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
		} elseif ( 'links' === $job ) {
			( new LinkMonitor( $this->settings ) )->run();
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
			/* translators: %d posts */
			$this->back( '404', sprintf( __( 'Indexed links in %d post(s). Remaining posts are indexed hourly.', 'advercio-seo' ), $n ) );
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
	 * Save the Search Console OAuth client.
	 *
	 * @return void
	 */
	public function handle_gsc_save_client() {
		$this->guard( Capabilities::MANAGE_INTEGRATIONS, 'advercio_seo_gsc_save_client' );
		if ( GscConnection::uses_constants() ) {
			$this->back( 'integrations', __( 'The OAuth client is defined in wp-config.php.', 'advercio-seo' ), 'warning' );
		}
		$id     = isset( $_POST['client_id'] ) ? sanitize_text_field( wp_unslash( $_POST['client_id'] ) ) : '';
		$secret = isset( $_POST['client_secret'] ) ? trim( (string) wp_unslash( $_POST['client_secret'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- secret is stored encrypted verbatim, never output.
		$result = GscConnection::save_client( $id, $secret );
		if ( is_wp_error( $result ) ) {
			$this->back( 'integrations', $result->get_error_message(), 'error' );
		}
		$this->back( 'integrations', __( 'OAuth client saved. Now connect your Google account.', 'advercio-seo' ) );
	}

	/**
	 * Send the user to Google's consent screen.
	 *
	 * @return void
	 */
	public function handle_gsc_connect() {
		$this->guard( Capabilities::MANAGE_INTEGRATIONS, 'advercio_seo_gsc_connect' );
		$url = GscConnection::begin();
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
	 * OAuth callback from Google. CSRF protection is the single-use, user-bound state
	 * parameter (a WordPress nonce cannot travel through Google).
	 *
	 * @return void
	 */
	public function handle_gsc_callback() {
		if ( ! current_user_can( Capabilities::MANAGE_INTEGRATIONS ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'advercio-seo' ), 403 );
		}
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		if ( isset( $_GET['error'] ) ) {
			$err = sanitize_key( wp_unslash( $_GET['error'] ) );
			GscConnection::complete( $state, '' ); // Consume the state.
			$this->back( 'integrations', 'access_denied' === $err ? __( 'Connection cancelled on Google’s consent screen.', 'advercio-seo' ) : __( 'Google returned an error:', 'advercio-seo' ) . ' ' . $err, 'warning' );
		}
		$code   = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		$result = GscConnection::complete( $state, $code );
		if ( is_wp_error( $result ) ) {
			$this->back( 'integrations', $result->get_error_message(), 'error' );
		}
		$sites = GscApi::sites();
		if ( ! is_wp_error( $sites ) ) {
			$match = \Advercio\SEO\Gsc\OAuth::match_property( wp_list_pluck( $sites, 'site_url' ), home_url( '/' ) );
			if ( '' !== $match ) {
				GscConnection::set_property( $match );
				/* translators: %s property */
				$this->back( 'integrations', sprintf( __( 'Connected. Property %s was selected because it matches this site. Data appears after the first sync.', 'advercio-seo' ), $match ) );
			}
		}
		$this->back( 'integrations', __( 'Connected. Choose the Search Console property for this site.', 'advercio-seo' ) );
	}

	/**
	 * Select the property (must be one the account can read).
	 *
	 * @return void
	 */
	public function handle_gsc_property() {
		$this->guard( Capabilities::MANAGE_INTEGRATIONS, 'advercio_seo_gsc_property' );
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
	 * Manual sync (time-boxed).
	 *
	 * @return void
	 */
	public function handle_gsc_sync() {
		$this->guard( Capabilities::MANAGE_INTEGRATIONS, 'advercio_seo_gsc_sync' );
		$result = array(
			'days'  => 0,
			'error' => '',
		);
		$ran    = Cron::with_lock(
			'gsc',
			function () use ( &$result ) {
				$deadline = microtime( true ) + 20;
				do {
					$pass            = GscSync::run( 3, (int) $this->settings->get( 'gsc_backfill_days', 90 ) );
					$result['days'] += $pass['days'];
					$result['error'] = $pass['error'];
				} while ( $pass['days'] > 0 && '' === $pass['error'] && ! GscSync::state()['complete'] && microtime( true ) < $deadline );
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
		/* translators: %d days */
		$msg = sprintf( __( 'Synced %d day(s) of Search Console data.', 'advercio-seo' ), $result['days'] );
		if ( ! GscSync::state()['complete'] ) {
			$msg .= ' ' . __( 'Older days continue to sync in the background every hour.', 'advercio-seo' );
		}
		$this->back( $return, $msg );
	}

	/**
	 * Disconnect (optionally delete data and the client).
	 *
	 * @return void
	 */
	public function handle_gsc_disconnect() {
		$this->guard( Capabilities::MANAGE_INTEGRATIONS, 'advercio_seo_gsc_disconnect' );
		if ( ! empty( $_POST['forget_client'] ) ) {
			GscConnection::forget_client();
		} else {
			GscConnection::disconnect();
		}
		if ( ! empty( $_POST['delete_data'] ) ) {
			GscSync::delete_data();
		}
		$this->back( 'integrations', __( 'Search Console disconnected and access revoked at Google.', 'advercio-seo' ) );
	}
	// phpcs:enable
}
