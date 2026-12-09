<?php
/**
 * Admin screen renderers.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Admin;

use Advercio\SEO\Core\Capabilities;
use Advercio\SEO\Core\Conflicts;
use Advercio\SEO\Core\Cron;
use Advercio\SEO\Core\Logger;
use Advercio\SEO\Core\Settings;
use Advercio\SEO\Links\LinkMonitor;
use Advercio\SEO\Migration\Migrator;
use Advercio\SEO\Meta\Meta;
use Advercio\SEO\Monitor\Auditor;
use Advercio\SEO\Monitor\Issues;
use Advercio\SEO\Monitor\NotFoundMonitor;
use Advercio\SEO\Redirects\Matcher;
use Advercio\SEO\Redirects\Repository;
use Advercio\SEO\Sitemaps\Sitemaps;

defined( 'ABSPATH' ) || exit;

/**
 * Every screen shows real data or an honest empty / not-connected / planned state.
 */
class Pages {

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Post type options.
	 *
	 * @return array<string, string>
	 */
	private function post_type_options() {
		$out = array();
		foreach ( Meta::post_types() as $pt ) {
			$obj        = get_post_type_object( $pt );
			$out[ $pt ] = $obj ? $obj->labels->name : $pt;
		}
		return $out;
	}

	/**
	 * Taxonomy options.
	 *
	 * @return array<string, string>
	 */
	private function taxonomy_options() {
		$out = array();
		foreach ( Meta::taxonomies() as $tax ) {
			$obj         = get_taxonomy( $tax );
			$out[ $tax ] = $obj ? $obj->labels->name : $tax;
		}
		return $out;
	}

	/**
	 * Current page number.
	 *
	 * @return int
	 */
	private function paged() {
		return isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Planned-module screen (honest, no mock data).
	 *
	 * @param string   $title    Title.
	 * @param string   $phase    Roadmap phase.
	 * @param string[] $features Planned features.
	 * @return void
	 */
	private function planned( $title, $phase, array $features ) {
		Ui::header( $title );
		Ui::card( __( 'Not available yet', 'advercio-seo' ), 'planned' );
		/* translators: %s roadmap phase */
		echo '<p>' . esc_html( sprintf( __( 'This module is scheduled for %s of the Advercio SEO roadmap. No data is shown until it is implemented and connected — Advercio SEO never displays placeholder metrics.', 'advercio-seo' ), $phase ) ) . '</p><ul class="advercio-list">';
		foreach ( $features as $f ) {
			echo '<li>' . esc_html( $f ) . '</li>';
		}
		echo '</ul>';
		Ui::card_end();
		Ui::footer();
	}

	// ------------------------------------------------------------------
	// Overview.
	// ------------------------------------------------------------------

	/**
	 * Overview / Organic Growth Command Center.
	 *
	 * @return void
	 */
	public function overview() {
		Ui::header( __( 'Organic Growth Command Center', 'advercio-seo' ), __( 'Real data from this site. Connected-service metrics appear once integrations are connected.', 'advercio-seo' ) );
		$counts    = Issues::counts();
		$last      = get_option( 'advercio_seo_last_audit' );
		$redirects = Repository::query( array( 'per_page' => 1 ) );
		$conflicts = Conflicts::active();

		echo '<div class="advercio-grid advercio-grid--stats">';
		Ui::stat( __( 'Critical issues', 'advercio-seo' ), $counts['critical'], $counts['critical'] ? 'bad' : 'good', Ui::url( 'technical', array( 'severity' => 'critical' ) ) );
		Ui::stat( __( 'Errors', 'advercio-seo' ), $counts['error'], $counts['error'] ? 'bad' : 'good', Ui::url( 'technical', array( 'severity' => 'error' ) ) );
		Ui::stat( __( 'Warnings', 'advercio-seo' ), $counts['warning'], $counts['warning'] ? 'warn' : 'good', Ui::url( 'technical', array( 'severity' => 'warning' ) ) );
		Ui::stat( __( 'Open 404 URLs', 'advercio-seo' ), NotFoundMonitor::count_open(), 'neutral', Ui::url( '404' ) );
		Ui::stat( __( 'Redirects', 'advercio-seo' ), $redirects['total'], 'neutral', Ui::url( 'redirects' ) );
		echo '</div>';

		echo '<div class="advercio-grid advercio-grid--2">';
		Ui::card( __( 'Search performance', 'advercio-seo' ), 'unavailable' );
		Ui::empty_state( __( 'Google Search Console is not connected', 'advercio-seo' ), __( 'Clicks, impressions, CTR and average position will appear here, labelled with their source and reporting date, after connecting Search Console (roadmap Phase 6).', 'advercio-seo' ) );
		Ui::card_end();

		Ui::card( __( 'Technical health', 'advercio-seo' ), 'rule' );
		if ( is_array( $last ) ) {
			/* translators: %s human time diff */
			echo '<p>' . esc_html( sprintf( __( 'Last audit: %s ago.', 'advercio-seo' ), human_time_diff( (int) $last['time'] ) ) ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'No audit has run yet.', 'advercio-seo' ) . '</p>';
		}
		echo '<ul class="advercio-checks">';
		foreach ( ( new Auditor( $this->settings ) )->site_checks() as $c ) {
			echo '<li class="is-' . ( $c['ok'] ? 'good' : esc_attr( $c['severity'] ) ) . '">' . esc_html( $c['message'] ) . '</li>';
		}
		echo '</ul>';
		if ( current_user_can( Capabilities::RUN_AUDITS ) ) {
			echo '<a class="button button-primary" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=advercio_seo_run_audit' ), 'advercio_seo_run_audit' ) ) . '">' . esc_html__( 'Run audit now', 'advercio-seo' ) . '</a>';
		}
		Ui::card_end();
		echo '</div>';

		echo '<div class="advercio-grid advercio-grid--2">';
		Ui::card( __( 'Frontend output', 'advercio-seo' ) );
		if ( Conflicts::should_output( $this->settings ) ) {
			echo '<p class="is-good">' . esc_html__( 'Advercio SEO is generating titles, meta tags, canonical URLs, schema and sitemaps.', 'advercio-seo' ) . '</p>';
		} else {
			/* translators: %s plugin names */
			echo '<p class="is-warning">' . esc_html( sprintf( __( 'Paused because %s is active. Use Settings → Compatibility to force output after migrating.', 'advercio-seo' ), implode( ', ', $conflicts ) ) ) . '</p>';
		}
		echo '<p><a href="' . esc_url( home_url( '/sitemap_index.xml' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'View sitemap index', 'advercio-seo' ) . '</a></p>';
		Ui::card_end();

		Ui::card( __( 'Recent SEO changes', 'advercio-seo' ), 'measured' );
		$rows = Logger::recent( 8 );
		if ( ! $rows ) {
			Ui::empty_state( __( 'No activity yet', 'advercio-seo' ), __( 'Settings changes, redirects and audits are logged here.', 'advercio-seo' ) );
		} else {
			echo '<ul class="advercio-activity">';
			foreach ( $rows as $row ) {
				echo '<li><span>' . esc_html( $row->message ) . '</span><time>' . esc_html( get_date_from_gmt( $row->created_at, 'M j, H:i' ) ) . '</time></li>';
			}
			echo '</ul>';
		}
		Ui::card_end();
		echo '</div>';
		Ui::footer();
	}

	// ------------------------------------------------------------------
	// Settings screens.
	// ------------------------------------------------------------------

	/**
	 * SEO Settings (titles, identity, social, indexing).
	 *
	 * @return void
	 */
	public function seo_settings() {
		$s = $this->settings;
		Ui::header( __( 'SEO Settings', 'advercio-seo' ), __( 'Defaults apply only where a post or term has no manual value. Manual values are never overwritten.', 'advercio-seo' ) );
		Ui::settings_form( 'settings', array( 'auto_description', 'opengraph_enabled', 'twitter_enabled', 'noindex_search', 'noindex_author_archives', 'noindex_date_archives', 'noindex_paginated', 'noindex_attachments', 'max_image_preview_large' ) );

		Ui::card( __( 'Titles & descriptions', 'advercio-seo' ) );
		Ui::field( $s, 'title_separator', __( 'Title separator', 'advercio-seo' ) );
		/* translators: %s: list of template variables */
		$vars_help = __( 'Variables: %s', 'advercio-seo' );
		Ui::field( $s, 'title_format_singular', __( 'Posts & pages title format', 'advercio-seo' ), sprintf( $vars_help, '%title% %sitename% %sep% %tagline% %author% %page%' ) );
		Ui::field( $s, 'title_format_archive', __( 'Archive title format', 'advercio-seo' ), sprintf( $vars_help, '%term% %sitename% %sep% %page%' ) );
		Ui::field( $s, 'home_title', __( 'Homepage title', 'advercio-seo' ), __( 'Leave empty to use the WordPress default.', 'advercio-seo' ) );
		Ui::field( $s, 'home_description', __( 'Homepage meta description', 'advercio-seo' ) );
		Ui::field( $s, 'auto_description', __( 'Generate a description from the excerpt/content when none is set', 'advercio-seo' ) );
		Ui::card_end();

		Ui::card( __( 'Site identity (publisher)', 'advercio-seo' ) );
		Ui::field(
			$s,
			'site_represents',
			__( 'This site represents', 'advercio-seo' ),
			'',
			array(
				'organization' => __( 'An organization', 'advercio-seo' ),
				'person' => __( 'A person', 'advercio-seo' ),
			)
		);
		Ui::field( $s, 'organization_name', __( 'Organization name', 'advercio-seo' ) );
		Ui::field( $s, 'organization_logo', __( 'Organization logo URL', 'advercio-seo' ), __( 'Falls back to the theme custom logo.', 'advercio-seo' ) );
		Ui::field( $s, 'person_name', __( 'Person name', 'advercio-seo' ) );
		Ui::field( $s, 'social_profiles', __( 'Official social profiles (one URL per line)', 'advercio-seo' ) );
		Ui::card_end();

		Ui::card( __( 'Social sharing', 'advercio-seo' ) );
		Ui::field( $s, 'opengraph_enabled', __( 'Output Open Graph tags', 'advercio-seo' ) );
		Ui::field( $s, 'twitter_enabled', __( 'Output Twitter/X card tags', 'advercio-seo' ) );
		Ui::field( $s, 'default_og_image', __( 'Default sharing image URL', 'advercio-seo' ) );
		Ui::field( $s, 'twitter_site', __( 'Twitter/X username', 'advercio-seo' ) );
		Ui::field( $s, 'facebook_app_id', __( 'Facebook App ID', 'advercio-seo' ) );
		Ui::card_end();

		Ui::card( __( 'Indexing defaults', 'advercio-seo' ) );
		Ui::field( $s, 'noindex_search', __( 'noindex internal search results', 'advercio-seo' ) );
		Ui::field( $s, 'noindex_author_archives', __( 'noindex author archives', 'advercio-seo' ) );
		Ui::field( $s, 'noindex_date_archives', __( 'noindex date archives', 'advercio-seo' ) );
		Ui::field( $s, 'noindex_paginated', __( 'noindex paginated archive pages (page 2+)', 'advercio-seo' ), __( 'Usually not recommended; Google can index paginated pages.', 'advercio-seo' ) );
		Ui::field( $s, 'noindex_attachments', __( 'noindex attachment pages', 'advercio-seo' ) );
		Ui::field( $s, 'max_image_preview_large', __( 'Allow large image previews (max-image-preview:large)', 'advercio-seo' ), __( 'Required for large images in Google Discover.', 'advercio-seo' ) );
		Ui::card_end();

		Ui::settings_form_end();
		Ui::footer();
	}

	/**
	 * Bulk metadata editor: inline-edit SEO title, description, focus keyword and indexing.
	 *
	 * @return void
	 */
	private function bulk_editor() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$types     = Meta::post_types();
		$post_type = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : 'any';
		$search    = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$filter    = isset( $_GET['filter'] ) ? sanitize_key( wp_unslash( $_GET['filter'] ) ) : '';
		// phpcs:enable
		if ( 'any' !== $post_type && ! in_array( $post_type, $types, true ) ) {
			$post_type = 'any';
		}
		$args = array(
			'post_type'      => 'any' === $post_type ? $types : $post_type,
			'post_status'    => array( 'publish', 'future', 'draft', 'pending', 'private' ),
			'posts_per_page' => 20,
			'paged'          => $this->paged(),
			's'              => $search,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'no_found_rows'  => false,
		);
		if ( in_array( $filter, array( 'title', 'description', 'focus_keyword' ), true ) ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin-only, paginated.
				'relation' => 'OR',
				array(
					'key'     => Meta::PREFIX . $filter,
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'   => Meta::PREFIX . $filter,
					'value' => '',
				),
			);
		}
		$query = new \WP_Query( $args );

		Ui::card( __( 'Bulk editor', 'advercio-seo' ), 'user' );
		echo '<form method="get" class="advercio-toolbar"><input type="hidden" name="page" value="advercio-seo-content" /><input type="hidden" name="view" value="bulk" />';
		echo '<select name="post_type"><option value="any">' . esc_html__( 'All types', 'advercio-seo' ) . '</option>';
		foreach ( $this->post_type_options() as $pt => $label ) {
			echo '<option value="' . esc_attr( $pt ) . '" ' . selected( $post_type, $pt, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select> <select name="filter"><option value="">' . esc_html__( 'All content', 'advercio-seo' ) . '</option>';
		foreach ( array(
			'title'         => __( 'Missing SEO title', 'advercio-seo' ),
			'description'   => __( 'Missing description', 'advercio-seo' ),
			'focus_keyword' => __( 'Missing focus keyword', 'advercio-seo' ),
		) as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '" ' . selected( $filter, $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select> <input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Search titles', 'advercio-seo' ) . '" /> <button class="button">' . esc_html__( 'Filter', 'advercio-seo' ) . '</button></form>';

		if ( ! $query->posts ) {
			Ui::empty_state( __( 'No matching content', 'advercio-seo' ), __( 'Change the filters to see more posts.', 'advercio-seo' ) );
			Ui::card_end();
			return;
		}
		$return = http_build_query(
			array_filter(
				array(
					'view'      => 'bulk',
					'post_type' => $post_type,
					's'         => $search,
					'filter'    => $filter,
					'paged'     => $this->paged(),
				)
			)
		);
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="advercio_seo_bulk_save" /><input type="hidden" name="return_args" value="' . esc_attr( $return ) . '" />';
		wp_nonce_field( 'advercio_seo_bulk_save' );
		/* translators: %s: list of template variables */
		$bulk_help = __( 'Only fields you change are saved. Titles support variables such as %s. Empty fields fall back to your templates.', 'advercio-seo' );
		echo '<p class="description">' . esc_html( sprintf( $bulk_help, '%title%, %sep%, %sitename%' ) ) . '</p>';
		echo '<table class="widefat striped advercio-table advercio-bulk"><thead><tr><th>' . esc_html__( 'Post', 'advercio-seo' ) . '</th><th>' . esc_html__( 'SEO title', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Meta description', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Focus keyword', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Indexing', 'advercio-seo' ) . '</th></tr></thead><tbody>';
		$robots = array(
			''        => __( 'Default', 'advercio-seo' ),
			'index'   => 'index',
			'noindex' => 'noindex',
		);
		foreach ( $query->posts as $post ) {
			$id       = (int) $post->ID;
			$can_edit = Capabilities::can_edit_post_seo( $id );
			$dis      = $can_edit ? '' : ' disabled';
			$name     = 'rows[' . $id . ']';
			$edit     = get_edit_post_link( $id );
			echo '<tr><td>' . ( $edit ? '<a href="' . esc_url( $edit ) . '">' : '' ) . esc_html( '' !== $post->post_title ? $post->post_title : __( '(no title)', 'advercio-seo' ) ) . ( $edit ? '</a>' : '' ) . '<br /><small>' . esc_html( $post->post_type . ' · ' . $post->post_status ) . '</small></td>';
			foreach ( array( 'title', 'description', 'focus_keyword' ) as $field ) {
				$val = (string) Meta::post( $id, $field );
				echo '<td>';
				if ( 'description' === $field ) {
					echo '<textarea rows="2" name="' . esc_attr( $name . '[' . $field . ']' ) . '"' . esc_attr( $dis ) . '>' . esc_textarea( $val ) . '</textarea>';
				} else {
					echo '<input type="text" name="' . esc_attr( $name . '[' . $field . ']' ) . '" value="' . esc_attr( $val ) . '"' . esc_attr( $dis ) . ' />';
				}
				echo '<input type="hidden" name="' . esc_attr( $name . '[' . $field . '__orig]' ) . '" value="' . esc_attr( $val ) . '" /></td>';
			}
			$cur = (string) Meta::post( $id, 'robots_index' );
			echo '<td><select name="' . esc_attr( $name . '[robots_index]' ) . '"' . esc_attr( $dis ) . '>';
			foreach ( $robots as $v => $label ) {
				echo '<option value="' . esc_attr( $v ) . '" ' . selected( $cur, $v, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select><input type="hidden" name="' . esc_attr( $name . '[robots_index__orig]' ) . '" value="' . esc_attr( $cur ) . '" /></td></tr>';
		}
		echo '</tbody></table>';
		submit_button( __( 'Save changes', 'advercio-seo' ) );
		echo '</form>';
		Ui::pagination( (int) $query->found_posts, 20, $this->paged() );
		Ui::card_end();
	}

	/**
	 * Migration screen: detection, dry-run preview, backup, batched run, verification, rollback.
	 *
	 * @return void
	 */
	private function migration() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view state.
		$preview_id = isset( $_GET['preview'] ) ? sanitize_key( wp_unslash( $_GET['preview'] ) ) : '';
		$run_id     = isset( $_GET['run'] ) ? sanitize_text_field( wp_unslash( $_GET['run'] ) ) : '';
		// phpcs:enable
		$backup_url = wp_nonce_url( admin_url( 'admin-post.php?action=advercio_seo_migration_backup' ), 'advercio_seo_migration_backup' );

		Ui::card( __( 'Backup', 'advercio-seo' ) );
		echo '<p>' . esc_html__( 'Download every Advercio SEO value (post and term SEO fields, redirects and settings) as JSON before importing. Other plugins’ data is never changed by Advercio SEO.', 'advercio-seo' ) . '</p>';
		echo '<p><a class="button" href="' . esc_url( $backup_url ) . '">' . esc_html__( 'Download JSON backup', 'advercio-seo' ) . '</a></p>';
		Ui::card_end();

		// Current / selected run.
		$run = '' !== $run_id ? Migrator::run( $run_id ) : null;
		if ( $run ) {
			Ui::card( __( 'Migration run', 'advercio-seo' ) . ' ' . $run_id, 'measured' );
			echo '<table class="widefat striped"><tbody>';
			$labels = array(
				'posts'            => __( 'Posts with source data', 'advercio-seo' ),
				'written'          => __( 'Values written', 'advercio-seo' ),
				'skipped_existing' => __( 'Kept (already set in Advercio SEO)', 'advercio-seo' ),
				'unchanged'        => __( 'Already identical', 'advercio-seo' ),
				'terms'            => __( 'Terms with source data', 'advercio-seo' ),
				'redirects'        => __( 'Redirects imported', 'advercio-seo' ),
				'redirects_failed' => __( 'Redirects skipped (invalid or duplicate)', 'advercio-seo' ),
				'notes'            => __( 'Values with unsupported variables removed', 'advercio-seo' ),
			);
			foreach ( $run['counts'] as $k => $v ) {
				echo '<tr><th>' . esc_html( isset( $labels[ $k ] ) ? $labels[ $k ] : $k ) . '</th><td>' . (int) $v . '</td></tr>';
			}
			echo '</tbody></table>';
			if ( 'running' === $run['status'] ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="advercio-autosubmit"><input type="hidden" name="action" value="advercio_seo_migration_step" /><input type="hidden" name="run" value="' . esc_attr( $run_id ) . '" />';
				wp_nonce_field( 'advercio_seo_migration_step' );
				/* translators: %s stage */
				echo '<p>' . esc_html( sprintf( __( 'Stage: %s. Continuing automatically…', 'advercio-seo' ), (string) $run['stage'] ) ) . '</p>';
				submit_button( __( 'Continue migration', 'advercio-seo' ), 'primary', 'submit', false );
				echo '</form>';
			} else {
				$verify = Migrator::verify( $run_id );
				/* translators: 1: intact 2: total 3: changed */
				echo '<p>' . esc_html( sprintf( __( 'Verification: %1$d of %2$d written values are in place; %3$d changed since.', 'advercio-seo' ), $verify['intact'], $verify['total'], $verify['changed'] ) ) . '</p>';
			}
			Ui::card_end();
		}

		Ui::card( __( 'Import from another SEO plugin', 'advercio-seo' ), 'measured' );
		echo '<p>' . esc_html__( 'Start with a dry run. It reads the other plugin’s data and shows what would be imported without writing anything. Existing Advercio SEO values are kept unless you choose to overwrite them.', 'advercio-seo' ) . '</p>';
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Source', 'advercio-seo' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( Migrator::sources() as $id => $source ) {
			echo '<tr><td>' . esc_html( $source->label() ) . '</td><td><a class="button" href="' . esc_url(
				Ui::url(
					'advanced',
					array(
						'tab' => 'migration',
						'preview' => $id,
					)
				)
			) . '">' . esc_html__( 'Dry run', 'advercio-seo' ) . '</a></td></tr>';
		}
		echo '</tbody></table>';
		Ui::card_end();

		$source = '' !== $preview_id ? Migrator::source( $preview_id ) : null;
		if ( $source ) {
			$p = Migrator::preview( $source, 10 );
			/* translators: %s plugin */
			Ui::card( sprintf( __( 'Dry run: %s', 'advercio-seo' ), $source->label() ), 'measured' );
			if ( ! $p['posts'] && ! $p['terms'] && ! $p['redirects'] ) {
				/* translators: %s plugin */
				$none = __( 'No %s data was found in this site’s database.', 'advercio-seo' );
				Ui::empty_state( __( 'Nothing to import', 'advercio-seo' ), sprintf( $none, $source->label() ) );
			} else {
				/* translators: 1: posts 2: with existing values 3: terms 4: redirects */
				echo '<p>' . esc_html( sprintf( __( '%1$d post(s) with data (%2$d already have some Advercio values), %3$d term(s), %4$d redirect(s).', 'advercio-seo' ), $p['posts'], $p['posts_existing'], $p['terms'], $p['redirects'] ) ) . '</p>';
				echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Field', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Posts with a value', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Already set in Advercio SEO', 'advercio-seo' ) . '</th></tr></thead><tbody>';
				foreach ( $p['fields'] as $field => $c ) {
					echo '<tr><td><code>' . esc_html( $field ) . '</code></td><td>' . (int) $c['found'] . '</td><td>' . (int) $c['existing'] . '</td></tr>';
				}
				echo '</tbody></table>';
				if ( $p['notes'] ) {
					/* translators: %d notes */
					echo '<p class="is-warning">' . esc_html( sprintf( __( '%d value(s) use template variables Advercio SEO does not support; those variables will be removed.', 'advercio-seo' ), $p['notes'] ) ) . '</p>';
				}
				if ( $p['samples'] ) {
					echo '<h3>' . esc_html__( 'Sample of converted values', 'advercio-seo' ) . '</h3><table class="widefat striped"><tbody>';
					foreach ( $p['samples'] as $sample ) {
						echo '<tr><th>' . esc_html( (string) $sample['title'] ) . '</th><td>';
						foreach ( $sample['values'] as $k => $v ) {
							echo '<code>' . esc_html( $k ) . '</code> ' . esc_html( $v ) . '<br />';
						}
						echo '</td></tr>';
					}
					echo '</tbody></table>';
				}
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="advercio-form"><input type="hidden" name="action" value="advercio_seo_migration_start" /><input type="hidden" name="source" value="' . esc_attr( $source->id() ) . '" />';
				wp_nonce_field( 'advercio_seo_migration_start' );
				echo '<p><label><input type="checkbox" name="terms" value="1" checked /> ' . esc_html__( 'Import category and tag SEO data', 'advercio-seo' ) . '</label><br />';
				echo '<label><input type="checkbox" name="redirects" value="1" checked /> ' . esc_html__( 'Import redirects (invalid or duplicate rules are skipped)', 'advercio-seo' ) . '</label><br />';
				echo '<label><input type="checkbox" name="overwrite" value="1" /> ' . esc_html__( 'Overwrite values already set in Advercio SEO', 'advercio-seo' ) . '</label><br />';
				echo '<label><input type="checkbox" name="confirm_backup" value="1" required /> ' . esc_html__( 'I have downloaded a backup', 'advercio-seo' ) . '</label></p>';
				submit_button( __( 'Start migration', 'advercio-seo' ), 'primary', 'submit', false );
				echo '</form>';
				echo '<p class="description">' . esc_html__( 'After migrating, check a few posts, then deactivate the other plugin. Advercio SEO keeps its own frontend output paused while another SEO plugin is active.', 'advercio-seo' ) . '</p>';
			}
			Ui::card_end();
		}

		$runs = Migrator::runs();
		Ui::card( __( 'Migration history', 'advercio-seo' ), 'measured' );
		if ( ! $runs ) {
			Ui::empty_state( __( 'No migrations yet', 'advercio-seo' ), __( 'Runs appear here with verification, a change journal and rollback.', 'advercio-seo' ) );
		} else {
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Run', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Source', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Status', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Values written', 'advercio-seo' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( array_slice( $runs, 0, 20, true ) as $id => $r ) {
				echo '<tr><td><a href="' . esc_url(
					Ui::url(
						'advanced',
						array(
							'tab' => 'migration',
							'run' => $id,
						)
					)
				) . '">' . esc_html( (string) $id ) . '</a></td><td>' . esc_html( (string) $r['source'] ) . '</td><td>' . esc_html( (string) $r['status'] ) . '</td><td>' . (int) $r['counts']['written'] . ' + ' . (int) $r['counts']['redirects'] . ' ' . esc_html__( 'redirects', 'advercio-seo' ) . '</td><td class="advercio-actions">';
				echo '<a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=advercio_seo_migration_backup&run=' . rawurlencode( (string) $id ) ), 'advercio_seo_migration_backup' ) ) . '">' . esc_html__( 'Journal (JSON)', 'advercio-seo' ) . '</a> ';
				if ( 'rolled_back' !== $r['status'] ) {
					echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline"><input type="hidden" name="action" value="advercio_seo_migration_rollback" /><input type="hidden" name="run" value="' . esc_attr( (string) $id ) . '" />';
					wp_nonce_field( 'advercio_seo_migration_rollback' );
					echo '<button class="button-link advercio-danger" data-confirm="' . esc_attr__( 'Roll back this migration? Values edited since the migration are kept.', 'advercio-seo' ) . '">' . esc_html__( 'Roll back', 'advercio-seo' ) . '</button></form>';
				}
				echo '</td></tr>';
			}
			echo '</tbody></table>';
		}
		Ui::card_end();
	}

	/**
	 * Advanced settings.
	 *
	 * @return void
	 */
	public function advanced() {
		$s   = $this->settings;
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		Ui::header( __( 'Settings', 'advercio-seo' ) );
		echo '<h2 class="nav-tab-wrapper"><a class="nav-tab ' . ( 'migration' !== $tab ? 'nav-tab-active' : '' ) . '" href="' . esc_url( Ui::url( 'advanced' ) ) . '">' . esc_html__( 'General', 'advercio-seo' ) . '</a><a class="nav-tab ' . ( 'migration' === $tab ? 'nav-tab-active' : '' ) . '" href="' . esc_url( Ui::url( 'advanced', array( 'tab' => 'migration' ) ) ) . '">' . esc_html__( 'Import, backup & migration', 'advercio-seo' ) . '</a></h2>';
		if ( 'migration' === $tab ) {
			$this->migration();
			Ui::footer();
			return;
		}
		Ui::settings_form( 'advanced', array( 'force_output', 'delete_data_on_uninstall', 'breadcrumbs_enabled', 'audit_enabled' ) );
		Ui::card( __( 'Compatibility', 'advercio-seo' ) );
		$conf = Conflicts::active();
		/* translators: %s plugins */
		echo '<p>' . esc_html( $conf ? sprintf( __( 'Detected SEO plugins: %s', 'advercio-seo' ), implode( ', ', $conf ) ) : __( 'No other SEO plugin detected.', 'advercio-seo' ) ) . '</p>';
		Ui::field( $s, 'force_output', __( 'Force Advercio SEO frontend output even when another SEO plugin is active', 'advercio-seo' ), __( 'Only enable after migrating and disabling the other plugin’s output, otherwise pages get duplicate tags.', 'advercio-seo' ) );
		Ui::card_end();
		Ui::card( __( 'Breadcrumbs', 'advercio-seo' ) );
		Ui::field( $s, 'breadcrumbs_enabled', __( 'Enable breadcrumbs (template tag, shortcode and BreadcrumbList schema)', 'advercio-seo' ) );
		Ui::field( $s, 'breadcrumbs_separator', __( 'Separator', 'advercio-seo' ) );
		Ui::field( $s, 'breadcrumbs_home_label', __( 'Home label', 'advercio-seo' ) );
		echo '<p class="description"><code>&lt;?php advercio_seo_breadcrumbs(); ?&gt;</code> · <code>[advercio_breadcrumbs]</code></p>';
		Ui::card_end();
		Ui::card( __( 'Monitoring', 'advercio-seo' ) );
		Ui::field( $s, 'audit_enabled', __( 'Run the technical audit daily', 'advercio-seo' ) );
		Ui::field( $s, 'log_404_retention_days', __( '404 log retention (days)', 'advercio-seo' ) );
		Ui::card_end();
		Ui::card( __( 'Data', 'advercio-seo' ) );
		Ui::field( $s, 'delete_data_on_uninstall', __( 'Delete all Advercio SEO data when the plugin is uninstalled', 'advercio-seo' ), __( 'Off by default. Post SEO metadata is kept unless this is enabled.', 'advercio-seo' ) );
		Ui::card_end();
		Ui::card( __( 'Roles & permissions', 'advercio-seo' ) );
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Role', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Capabilities', 'advercio-seo' ) . '</th></tr></thead><tbody>';
		foreach ( Capabilities::role_map() as $role => $caps ) {
			$obj = get_role( $role );
			echo '<tr><td>' . esc_html( $role ) . '</td><td><code>' . esc_html( implode( ', ', $obj ? array_values( array_filter( $caps, array( $obj, 'has_cap' ) ) ) : array() ) ) . '</code></td></tr>';
		}
		echo '</tbody></table>';
		Ui::card_end();
		Ui::settings_form_end();
		Ui::footer();
	}

	// ------------------------------------------------------------------
	// Content optimisation.
	// ------------------------------------------------------------------

	/**
	 * Content Optimization: posts missing metadata.
	 *
	 * @return void
	 */
	public function content() {
		global $wpdb;
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		Ui::header( __( 'Content Optimization', 'advercio-seo' ), __( 'Published content missing SEO metadata. Open a post to see its full rule-based analysis.', 'advercio-seo' ) );
		echo '<h2 class="nav-tab-wrapper"><a class="nav-tab ' . ( 'bulk' !== $view ? 'nav-tab-active' : '' ) . '" href="' . esc_url( Ui::url( 'content' ) ) . '">' . esc_html__( 'Missing metadata', 'advercio-seo' ) . '</a><a class="nav-tab ' . ( 'bulk' === $view ? 'nav-tab-active' : '' ) . '" href="' . esc_url( Ui::url( 'content', array( 'view' => 'bulk' ) ) ) . '">' . esc_html__( 'Bulk editor', 'advercio-seo' ) . '</a></h2>';
		if ( 'bulk' === $view ) {
			$this->bulk_editor();
			Ui::footer();
			return;
		}
		$filter = isset( $_GET['filter'] ) ? sanitize_key( wp_unslash( $_GET['filter'] ) ) : 'description'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$fields = array(
			'description'   => __( 'No meta description', 'advercio-seo' ),
			'focus_keyword' => __( 'No focus keyword', 'advercio-seo' ),
			'title'         => __( 'No custom SEO title', 'advercio-seo' ),
		);
		if ( ! isset( $fields[ $filter ] ) ) {
			$filter = 'description';
		}
		echo '<ul class="subsubsub">';
		foreach ( $fields as $k => $label ) {
			echo '<li><a class="' . ( $k === $filter ? 'current' : '' ) . '" href="' . esc_url( Ui::url( 'content', array( 'filter' => $k ) ) ) . '">' . esc_html( $label ) . '</a> | </li>';
		}
		echo '</ul><br class="clear" />';

		$types = Meta::post_types();
		$per   = 30;
		$page  = $this->paged();
		$place = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$key   = Meta::PREFIX . $filter;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
		$sql_where = $wpdb->prepare( "FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.post_status = 'publish' AND p.post_type IN ($place) AND ( m.meta_value IS NULL OR m.meta_value = '' )", array_merge( array( $key ), $types ) );
		$total     = (int) $wpdb->get_var( "SELECT COUNT(*) {$sql_where}" );
		$rows      = $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, p.post_title, p.post_type, p.post_modified {$sql_where} ORDER BY p.post_date DESC LIMIT %d OFFSET %d", $per, ( $page - 1 ) * $per ) );
		// phpcs:enable
		Ui::card( sprintf( '%s (%d)', $fields[ $filter ], $total ), 'measured' );
		if ( ! $rows ) {
			Ui::empty_state( __( 'Nothing to fix here', 'advercio-seo' ), __( 'All published content has this field set.', 'advercio-seo' ) );
		} else {
			echo '<table class="widefat striped advercio-table"><thead><tr><th>' . esc_html__( 'Title', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Type', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Modified', 'advercio-seo' ) . '</th></tr></thead><tbody>';
			foreach ( $rows as $r ) {
				$edit = get_edit_post_link( (int) $r->ID );
				echo '<tr><td>' . ( $edit ? '<a href="' . esc_url( $edit ) . '">' . esc_html( $r->post_title ? $r->post_title : __( '(no title)', 'advercio-seo' ) ) . '</a>' : esc_html( $r->post_title ) ) . '</td><td>' . esc_html( $r->post_type ) . '</td><td>' . esc_html( mysql2date( get_option( 'date_format' ), $r->post_modified ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
			Ui::pagination( $total, $per, $page );
		}
		Ui::card_end();
		Ui::footer();
	}

	/**
	 * Keyword Intelligence: focus-keyword map and cannibalisation (rule-based, from site data).
	 *
	 * @return void
	 */
	public function keywords() {
		global $wpdb;
		Ui::header( __( 'Keyword Intelligence', 'advercio-seo' ), __( 'Built from focus keywords editors assigned. Search volume and difficulty require a licensed data provider and are never estimated.', 'advercio-seo' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT LOWER(TRIM(m.meta_value)) AS kw, COUNT(*) AS n, GROUP_CONCAT(p.ID ORDER BY p.post_date DESC) AS ids FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND m.meta_value <> '' AND p.post_status = 'publish' GROUP BY kw ORDER BY n DESC, kw ASC LIMIT 200",
				Meta::PREFIX . 'focus_keyword'
			)
		);
		$cannibal = array_filter(
			(array) $rows,
			static function ( $r ) {
				return (int) $r->n > 1;
			}
		);
		echo '<div class="advercio-grid advercio-grid--2">';
		Ui::card( __( 'Possible keyword cannibalisation', 'advercio-seo' ), 'rule' );
		if ( ! $cannibal ) {
			Ui::empty_state( __( 'No overlaps found', 'advercio-seo' ), __( 'No two published items share the same focus keyword.', 'advercio-seo' ) );
		} else {
			echo '<p class="description">' . esc_html__( 'These published items target the same focus keyword and may compete with each other. Consider consolidating or differentiating intent.', 'advercio-seo' ) . '</p><table class="widefat striped"><tbody>';
			foreach ( $cannibal as $r ) {
				$links = array();
				foreach ( array_slice( array_map( 'intval', explode( ',', (string) $r->ids ) ), 0, 5 ) as $id ) {
					$links[] = '<a href="' . esc_url( (string) get_edit_post_link( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a>';
				}
				echo '<tr><td><strong>' . esc_html( $r->kw ) . '</strong> <span class="advercio-pill">' . (int) $r->n . '</span></td><td>' . wp_kses_post( implode( '<br>', $links ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		Ui::card_end();
		Ui::card( __( 'Keyword map', 'advercio-seo' ), 'user' );
		if ( ! $rows ) {
			Ui::empty_state( __( 'No focus keywords yet', 'advercio-seo' ), __( 'Set a focus keyword in the Advercio SEO box when editing content.', 'advercio-seo' ) );
		} else {
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Focus keyword', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Items', 'advercio-seo' ) . '</th></tr></thead><tbody>';
			foreach ( $rows as $r ) {
				echo '<tr><td>' . esc_html( $r->kw ) . '</td><td>' . (int) $r->n . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		Ui::card_end();
		echo '</div>';
		Ui::card( __( 'Search volume, difficulty & trends', 'advercio-seo' ), 'unavailable' );
		Ui::empty_state( __( 'No keyword data provider connected', 'advercio-seo' ), __( 'Search Console queries (Phase 6) and licensed providers / Keyword Planner (Phase 5) will populate verified metrics here. Advercio SEO never invents volumes.', 'advercio-seo' ) );
		Ui::card_end();
		Ui::footer();
	}

	// ------------------------------------------------------------------
	// Newsroom.
	// ------------------------------------------------------------------

	/**
	 * Newsroom SEO.
	 *
	 * @return void
	 */
	public function newsroom() {
		$s = $this->settings;
		Ui::header( __( 'Newsroom SEO', 'advercio-seo' ), __( 'Google News sitemap, NewsArticle schema, editorial checklist and freshness tracking.', 'advercio-seo' ) );

		if ( current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			Ui::settings_form( 'newsroom', array( 'news_enabled', 'news_post_types', 'news_schema_post_types' ) );
			Ui::card( __( 'Newsroom configuration', 'advercio-seo' ) );
			Ui::field( $s, 'news_enabled', __( 'Enable newsroom features (News sitemap + NewsArticle schema)', 'advercio-seo' ) );
			Ui::field( $s, 'news_publication_name', __( 'Publication name', 'advercio-seo' ), __( 'Must match the publication name used in Google News.', 'advercio-seo' ) );
			Ui::field( $s, 'news_language', __( 'Publication language (ISO 639, e.g. hi, en)', 'advercio-seo' ), __( 'Empty = derived from the site language.', 'advercio-seo' ) );
			Ui::field( $s, 'news_post_types', __( 'Post types in the News sitemap', 'advercio-seo' ), '', $this->post_type_options() );
			Ui::field( $s, 'news_schema_post_types', __( 'Post types using NewsArticle schema', 'advercio-seo' ), '', $this->post_type_options() );
			if ( $s->get( 'news_enabled' ) ) {
				echo '<p><a href="' . esc_url( home_url( '/news-sitemap.xml' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'View News sitemap', 'advercio-seo' ) . '</a> — ' . esc_html__( 'contains articles published in the last 48 hours.', 'advercio-seo' ) . '</p>';
			}
			Ui::card_end();
			Ui::settings_form_end();
		}

		Ui::card( __( 'Freshness: latest articles', 'advercio-seo' ), 'measured' );
		$q = new \WP_Query(
			array(
				'post_type'      => (array) $s->get( 'news_post_types' ),
				'post_status'    => 'publish',
				'posts_per_page' => 25,
				'no_found_rows'  => true,
			)
		);
		if ( ! $q->posts ) {
			Ui::empty_state( __( 'No published articles', 'advercio-seo' ), __( 'Articles of the selected post types will be listed here.', 'advercio-seo' ) );
		} else {
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Headline', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Published', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Last updated', 'advercio-seo' ) . '</th><th>' . esc_html__( 'In News sitemap', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Image', 'advercio-seo' ) . '</th></tr></thead><tbody>';
			$cutoff = time() - 2 * DAY_IN_SECONDS;
			foreach ( $q->posts as $p ) {
				$in = $s->get( 'news_enabled' ) && strtotime( $p->post_date_gmt . ' UTC' ) >= $cutoff && ! Meta::post( $p->ID, 'news_exclude' );
				echo '<tr><td><a href="' . esc_url( (string) get_edit_post_link( $p->ID ) ) . '">' . esc_html( get_the_title( $p ) ) . '</a></td>';
				echo '<td>' . esc_html( human_time_diff( (int) get_post_time( 'U', true, $p ) ) ) . '</td>';
				echo '<td>' . esc_html( $p->post_modified_gmt !== $p->post_date_gmt ? human_time_diff( (int) get_post_modified_time( 'U', true, $p ) ) : '—' ) . '</td>';
				echo '<td>' . ( $in ? '✓' : '—' ) . '</td><td>' . ( has_post_thumbnail( $p ) ? '✓' : '<span class="is-warning">' . esc_html__( 'missing', 'advercio-seo' ) . '</span>' ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		Ui::card_end();

		Ui::card( __( 'Discover readiness guidance', 'advercio-seo' ), 'google-doc' );
		echo '<p>' . esc_html__( 'Google does not guarantee Discover visibility. These items reflect Google’s published Discover guidance; the per-article checklist in the editor marks each item as documented guidance or general best practice.', 'advercio-seo' ) . '</p><ul class="advercio-list">';
		foreach ( array(
			__( 'Use compelling, high-quality images at least 1200px wide and allow max-image-preview:large.', 'advercio-seo' ),
			__( 'Use page titles that capture the essence of the content, avoiding clickbait or exaggeration.', 'advercio-seo' ),
			__( 'Provide timely, original content and clear author/publisher information.', 'advercio-seo' ),
			__( 'Avoid misleading previews and intrusive interstitials.', 'advercio-seo' ),
		) as $item ) {
			echo '<li>' . esc_html( $item ) . '</li>';
		}
		echo '</ul>';
		Ui::card_end();
		Ui::footer();
	}

	// ------------------------------------------------------------------
	// Technical.
	// ------------------------------------------------------------------

	/**
	 * Technical SEO: diagnostics, issues, URL inspector, robots.txt.
	 *
	 * @return void
	 */
	public function technical() {
		Ui::header( __( 'Technical SEO', 'advercio-seo' ), __( 'Site diagnostics, audit findings and a live URL inspector.', 'advercio-seo' ) );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$status   = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'open';
		$severity = isset( $_GET['severity'] ) ? sanitize_key( wp_unslash( $_GET['severity'] ) ) : '';
		$inspect  = isset( $_GET['inspect'] ) ? esc_url_raw( wp_unslash( $_GET['inspect'] ) ) : '';
		// phpcs:enable

		Ui::card( __( 'URL inspector', 'advercio-seo' ), 'measured' );
		echo '<form method="get" class="advercio-inline-form"><input type="hidden" name="page" value="advercio-seo-technical" /><input type="url" name="inspect" class="regular-text" placeholder="' . esc_attr( home_url( '/' ) ) . '" value="' . esc_attr( $inspect ) . '" required /> <button class="button">' . esc_html__( 'Inspect', 'advercio-seo' ) . '</button></form>';
		if ( '' !== $inspect ) {
			$this->render_inspection( Inspector::inspect( $inspect ) );
		}
		Ui::card_end();

		$counts = Issues::counts();
		Ui::card( __( 'Audit findings', 'advercio-seo' ), 'rule' );
		echo '<p>';
		if ( current_user_can( Capabilities::RUN_AUDITS ) ) {
			echo '<a class="button button-primary" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=advercio_seo_run_audit' ), 'advercio_seo_run_audit' ) ) . '">' . esc_html__( 'Run audit now', 'advercio-seo' ) . '</a> ';
		}
		foreach ( array( 'open', 'resolved', 'ignored' ) as $st ) {
			echo '<a class="button ' . ( $st === $status ? 'button-secondary active' : '' ) . '" href="' . esc_url( Ui::url( 'technical', array( 'status' => $st ) ) ) . '">' . esc_html( ucfirst( $st ) ) . '</a> ';
		}
		echo '</p><p class="advercio-severity-filter">';
		foreach ( $counts as $sev => $n ) {
			echo '<a class="advercio-sev advercio-sev--' . esc_attr( $sev ) . '" href="' . esc_url( Ui::url( 'technical', array( 'severity' => $sev ) ) ) . '">' . esc_html( ucfirst( $sev ) ) . ' <b>' . (int) $n . '</b></a> ';
		}
		echo '</p>';
		$page   = $this->paged();
		$result = Issues::query(
			array(
				'status'   => $status,
				'severity' => $severity,
				'page'     => $page,
			)
		);
		if ( ! $result['items'] ) {
			Ui::empty_state( __( 'No findings', 'advercio-seo' ), get_option( 'advercio_seo_last_audit' ) ? __( 'Nothing matches this filter.', 'advercio-seo' ) : __( 'Run the first audit to populate this list.', 'advercio-seo' ) );
		} else {
			echo '<table class="widefat striped advercio-table"><thead><tr><th>' . esc_html__( 'Severity', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Issue', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Suggested fix', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Detected', 'advercio-seo' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $result['items'] as $i ) {
				$url = (string) $i['url'];
				echo '<tr><td><span class="advercio-sev advercio-sev--' . esc_attr( $i['severity'] ) . '">' . esc_html( $i['severity'] ) . '</span></td><td>' . esc_html( $i['message'] );
				if ( 'post' === $i['object_type'] && $i['object_id'] ) {
					echo '<br><a href="' . esc_url( (string) get_edit_post_link( (int) $i['object_id'] ) ) . '">' . esc_html__( 'Edit', 'advercio-seo' ) . '</a> · <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'View', 'advercio-seo' ) . '</a>';
				}
				echo '</td><td>' . esc_html( (string) $i['suggestion'] ) . '</td><td>' . esc_html( get_date_from_gmt( $i['detected_at'], 'Y-m-d' ) ) . '</td><td>';
				if ( current_user_can( Capabilities::RUN_AUDITS ) ) {
					$actions = 'open' === $i['status'] ? array( 'ignore' => __( 'Ignore', 'advercio-seo' ) ) : array( 'reopen' => __( 'Reopen', 'advercio-seo' ) );
					foreach ( $actions as $do => $label ) {
						echo '<a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=advercio_seo_issue_action&do=' . $do . '&id=' . (int) $i['id'] ), 'advercio_seo_issue_action' ) ) . '">' . esc_html( $label ) . '</a>';
					}
				}
				echo '</td></tr>';
			}
			echo '</tbody></table>';
			Ui::pagination( $result['total'], 50, $page );
		}
		Ui::card_end();

		if ( current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			Ui::settings_form( 'technical', array() );
			Ui::card( __( 'robots.txt', 'advercio-seo' ) );
			Ui::field( $this->settings, 'robots_txt_custom', __( 'Additional robots.txt rules', 'advercio-seo' ), __( 'Appended to the WordPress virtual robots.txt. Only User-agent, Allow, Disallow, Crawl-delay, Sitemap and Host lines are kept.', 'advercio-seo' ) );
			echo '<p><a href="' . esc_url( home_url( '/robots.txt' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'View robots.txt', 'advercio-seo' ) . '</a></p>';
			Ui::card_end();
			Ui::settings_form_end();
		}
		Ui::footer();
	}

	/**
	 * Render inspector output.
	 *
	 * @param array<string, mixed>|\WP_Error $r Result.
	 * @return void
	 */
	private function render_inspection( $r ) {
		if ( is_wp_error( $r ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $r->get_error_message() ) . '</p></div>';
			return;
		}
		$rows = array(
			__( 'HTTP status', 'advercio-seo' )        => (string) $r['status'] . ( $r['location'] ? ' → ' . $r['location'] : '' ),
			__( 'Title', 'advercio-seo' )              => $r['title'],
			__( 'Meta description', 'advercio-seo' )   => implode( ' | ', $r['description'] ),
			__( 'Canonical', 'advercio-seo' )          => implode( ' | ', $r['canonical'] ),
			__( 'Meta robots', 'advercio-seo' )        => implode( ' | ', $r['robots'] ),
			__( 'X-Robots-Tag', 'advercio-seo' )       => $r['x_robots_tag'],
			__( 'H1 elements', 'advercio-seo' )        => (string) $r['h1'],
			__( 'Structured data types', 'advercio-seo' ) => implode( ', ', $r['schema'] ),
		);
		echo '<table class="widefat striped advercio-kv"><tbody>';
		foreach ( $rows as $k => $v ) {
			echo '<tr><th>' . esc_html( $k ) . '</th><td>' . ( '' !== $v ? esc_html( $v ) : '<em>' . esc_html__( 'none', 'advercio-seo' ) . '</em>' ) . '</td></tr>';
		}
		echo '</tbody></table>';
		$warnings = array();
		if ( count( $r['canonical'] ) > 1 ) {
			$warnings[] = __( 'Multiple canonical tags found.', 'advercio-seo' );
		}
		if ( count( $r['description'] ) > 1 ) {
			$warnings[] = __( 'Multiple meta descriptions found.', 'advercio-seo' );
		}
		if ( 1 !== (int) $r['h1'] ) {
			/* translators: %d count */
			$warnings[] = sprintf( __( 'Page has %d H1 elements.', 'advercio-seo' ), (int) $r['h1'] );
		}
		foreach ( $r['schema_issues'] as $issue ) {
			$warnings[] = '[' . $issue['severity'] . '] ' . $issue['type'] . ': ' . $issue['message'];
		}
		if ( $warnings ) {
			echo '<ul class="advercio-checks">';
			foreach ( $warnings as $w ) {
				echo '<li class="is-warning">' . esc_html( $w ) . '</li>';
			}
			echo '</ul>';
		}
		/* translators: %s time */
		echo '<p class="description">' . esc_html( sprintf( __( 'Source: live fetch of this URL at %s (UTC).', 'advercio-seo' ), $r['checked_at'] ) ) . '</p>';
	}

	/**
	 * Sitemaps.
	 *
	 * @return void
	 */
	public function sitemaps() {
		$s = $this->settings;
		Ui::header( __( 'Sitemaps', 'advercio-seo' ) );
		Ui::settings_form( 'sitemaps', array( 'sitemap_enabled', 'sitemap_post_types', 'sitemap_taxonomies', 'sitemap_images' ) );
		Ui::card( __( 'XML sitemaps', 'advercio-seo' ) );
		Ui::field( $s, 'sitemap_enabled', __( 'Enable XML sitemaps (replaces the WordPress core sitemap)', 'advercio-seo' ) );
		Ui::field( $s, 'sitemap_post_types', __( 'Post types', 'advercio-seo' ), '', $this->post_type_options() );
		Ui::field( $s, 'sitemap_taxonomies', __( 'Taxonomies', 'advercio-seo' ), '', $this->taxonomy_options() );
		Ui::field( $s, 'sitemap_images', __( 'Include images (image sitemap extension)', 'advercio-seo' ) );
		Ui::field( $s, 'sitemap_max_entries', __( 'URLs per sitemap file', 'advercio-seo' ) );
		echo '<p class="description">' . esc_html__( 'Posts set to noindex, password-protected posts and posts canonicalised to another URL are excluded automatically.', 'advercio-seo' ) . '</p>';
		Ui::card_end();
		Ui::settings_form_end();

		Ui::card( __( 'Sitemap files', 'advercio-seo' ) );
		if ( ! Conflicts::should_output( $s ) ) {
			Ui::empty_state( __( 'Sitemaps paused', 'advercio-seo' ), __( 'Another SEO plugin is active and manages sitemaps.', 'advercio-seo' ) );
		} elseif ( ! $s->get( 'sitemap_enabled' ) ) {
			Ui::empty_state( __( 'Sitemaps disabled', 'advercio-seo' ), __( 'Enable sitemaps above.', 'advercio-seo' ) );
		} elseif ( '' === (string) get_option( 'permalink_structure' ) ) {
			Ui::empty_state( __( 'Pretty permalinks required', 'advercio-seo' ), __( 'Choose a permalink structure under Settings → Permalinks.', 'advercio-seo' ) );
		} else {
			echo '<ul class="advercio-list"><li><a href="' . esc_url( home_url( '/sitemap_index.xml' ) ) . '" target="_blank" rel="noopener">sitemap_index.xml</a></li>';
			foreach ( (array) $s->get( 'sitemap_post_types' ) as $pt ) {
				echo '<li><a href="' . esc_url( Sitemaps::url( 'pt', $pt ) ) . '" target="_blank" rel="noopener">' . esc_html( basename( Sitemaps::url( 'pt', $pt ) ) ) . '</a></li>';
			}
			if ( $s->get( 'news_enabled' ) ) {
				echo '<li><a href="' . esc_url( home_url( '/news-sitemap.xml' ) ) . '" target="_blank" rel="noopener">news-sitemap.xml</a></li>';
			}
			echo '</ul>';
		}
		Ui::card_end();
		Ui::footer();
	}

	/**
	 * Schema Manager.
	 *
	 * @return void
	 */
	public function schema() {
		$s = $this->settings;
		Ui::header( __( 'Schema Manager', 'advercio-seo' ), __( 'One connected JSON-LD graph per page. Article schema is only emitted for published content with a headline.', 'advercio-seo' ) );
		Ui::settings_form( 'schema', array( 'schema_enabled' ) );
		Ui::card( __( 'Structured data', 'advercio-seo' ) );
		Ui::field( $s, 'schema_enabled', __( 'Output JSON-LD structured data', 'advercio-seo' ) );
		Ui::field( $s, 'schema_article_type', __( 'Default schema type for posts', 'advercio-seo' ), __( 'Newsroom post types use NewsArticle when newsroom features are enabled. Each post can override this.', 'advercio-seo' ) );
		Ui::card_end();
		Ui::settings_form_end();
		Ui::card( __( 'Output per page type', 'advercio-seo' ) );
		echo '<table class="widefat striped"><tbody>';
		foreach ( array(
			__( 'All pages', 'advercio-seo' )     => 'Organization/Person (publisher), WebSite',
			__( 'Homepage', 'advercio-seo' )      => 'WebSite + SearchAction, WebPage',
			__( 'Posts', 'advercio-seo' )         => 'WebPage, ImageObject, BreadcrumbList, Person (author), Article | NewsArticle | BlogPosting',
			__( 'Pages', 'advercio-seo' )         => 'WebPage, ImageObject, BreadcrumbList',
			__( 'Archives', 'advercio-seo' )      => 'CollectionPage, BreadcrumbList',
		) as $k => $v ) {
			echo '<tr><th>' . esc_html( $k ) . '</th><td>' . esc_html( $v ) . '</td></tr>';
		}
		echo '</tbody></table><p class="description">' . esc_html__( 'Validate any URL with the URL inspector on the Technical SEO screen. Developers can add pieces with the advercio_seo_schema_pieces filter.', 'advercio-seo' ) . '</p>';
		Ui::card_end();
		Ui::footer();
	}

	// ------------------------------------------------------------------
	// Redirects & 404.
	// ------------------------------------------------------------------

	/**
	 * Redirect Manager.
	 *
	 * @return void
	 */
	public function redirects() {
		Ui::header( __( 'Redirect Manager', 'advercio-seo' ), __( '301, 302, 307, 308 and 410 rules with chain and loop detection.', 'advercio-seo' ) );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$edit_id  = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0;
		$from_404 = isset( $_GET['from_404'] ) ? absint( $_GET['from_404'] ) : 0;
		$search   = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:enable
		$rule = $edit_id ? Repository::get( $edit_id ) : null;
		if ( ! $rule ) {
			$rule = array(
				'id'          => 0,
				'source'      => '',
				'target'      => '',
				'status_code' => 301,
				'match_type'  => 'exact',
				'query_mode'  => 'ignore',
				'note'        => '',
			);
			if ( $from_404 ) {
				$nf = NotFoundMonitor::get( $from_404 );
				if ( $nf ) {
					$rule['source'] = (string) $nf['url'];
				}
			}
		}

		Ui::card( $rule['id'] ? __( 'Edit redirect', 'advercio-seo' ) : __( 'Add redirect', 'advercio-seo' ) );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="advercio-redirect-form">';
		wp_nonce_field( 'advercio_seo_redirect_save' );
		echo '<input type="hidden" name="action" value="advercio_seo_redirect_save" /><input type="hidden" name="id" value="' . (int) $rule['id'] . '" /><input type="hidden" name="from_404" value="' . (int) $from_404 . '" />';
		echo '<div class="advercio-form-row"><label>' . esc_html__( 'Source', 'advercio-seo' ) . '<input type="text" name="source" required value="' . esc_attr( (string) $rule['source'] ) . '" placeholder="/old-url" /></label>';
		echo '<label>' . esc_html__( 'Target', 'advercio-seo' ) . '<input type="text" name="target" value="' . esc_attr( (string) $rule['target'] ) . '" placeholder="/new-url or https://…" /></label>';
		echo '<label>' . esc_html__( 'Type', 'advercio-seo' ) . '<select name="status_code">';
		foreach ( array(
			301 => '301 Moved Permanently',
			302 => '302 Found',
			307 => '307 Temporary Redirect',
			308 => '308 Permanent Redirect',
			410 => '410 Content Deleted',
		) as $code => $label ) {
			echo '<option value="' . (int) $code . '" ' . selected( (int) $rule['status_code'], $code, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label>';
		echo '<label>' . esc_html__( 'Match', 'advercio-seo' ) . '<select name="match_type">';
		foreach ( array(
			'exact' => __( 'Exact path', 'advercio-seo' ),
			'prefix' => __( 'Path prefix', 'advercio-seo' ),
			'regex' => __( 'Regular expression', 'advercio-seo' ),
		) as $v => $label ) {
			echo '<option value="' . esc_attr( $v ) . '" ' . selected( (string) $rule['match_type'], $v, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label>';
		echo '<label>' . esc_html__( 'Query string', 'advercio-seo' ) . '<select name="query_mode">';
		foreach ( array(
			'ignore' => __( 'Ignore', 'advercio-seo' ),
			'exact' => __( 'Must match exactly', 'advercio-seo' ),
			'pass' => __( 'Pass through to target', 'advercio-seo' ),
		) as $v => $label ) {
			echo '<option value="' . esc_attr( $v ) . '" ' . selected( (string) $rule['query_mode'], $v, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label>';
		echo '<label>' . esc_html__( 'Note', 'advercio-seo' ) . '<input type="text" name="note" value="' . esc_attr( (string) $rule['note'] ) . '" /></label></div>';
		echo '<p class="description">' . esc_html__( 'Regex example: ^/news/(\d+)/(.*)$ → /story/$2. Captured groups cannot change the target host.', 'advercio-seo' ) . '</p>';
		submit_button( $rule['id'] ? __( 'Update redirect', 'advercio-seo' ) : __( 'Add redirect', 'advercio-seo' ), 'primary', 'submit', false );
		echo '</form>';
		Ui::card_end();

		$all      = Repository::all();
		$analysis = Matcher::analyze( $all, (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		if ( $analysis['loops'] || $analysis['chains'] ) {
			Ui::card( __( 'Analysis', 'advercio-seo' ), 'rule' );
			echo '<ul class="advercio-checks">';
			foreach ( $analysis['loops'] as $loop ) {
				/* translators: %s rule ids */
				echo '<li class="is-error">' . esc_html( sprintf( __( 'Loop: rules #%s', 'advercio-seo' ), implode( ' → #', $loop ) ) ) . '</li>';
			}
			foreach ( $analysis['chains'] as $chain ) {
				/* translators: %s rule ids */
				echo '<li class="is-warning">' . esc_html( sprintf( __( 'Chain: rules #%s', 'advercio-seo' ), implode( ' → #', $chain ) ) ) . '</li>';
			}
			echo '</ul>';
			Ui::card_end();
		}

		$page   = $this->paged();
		$result = Repository::query(
			array(
				'search' => $search,
				'page'   => $page,
			)
		);
		Ui::card( sprintf( /* translators: %d total */ __( 'Redirects (%d)', 'advercio-seo' ), $result['total'] ) );
		echo '<div class="advercio-toolbar"><form method="get"><input type="hidden" name="page" value="advercio-seo-redirects" /><input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Search redirects', 'advercio-seo' ) . '" /> <button class="button">' . esc_html__( 'Search', 'advercio-seo' ) . '</button></form>';
		echo '<a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=advercio_seo_redirect_export' ), 'advercio_seo_redirect_export' ) ) . '">' . esc_html__( 'Export CSV', 'advercio-seo' ) . '</a>';
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'advercio_seo_redirect_import' );
		echo '<input type="hidden" name="action" value="advercio_seo_redirect_import" /><input type="file" name="csv" accept=".csv,text/csv" required /> <button class="button">' . esc_html__( 'Import CSV', 'advercio-seo' ) . '</button></form></div>';
		if ( ! $result['items'] ) {
			Ui::empty_state( __( 'No redirects', 'advercio-seo' ), __( 'Add a rule above, import a CSV, or create one from the 404 log.', 'advercio-seo' ) );
		} else {
			echo '<table class="widefat striped advercio-table"><thead><tr><th>' . esc_html__( 'Source', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Target', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Code', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Match', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Hits', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Last hit', 'advercio-seo' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $result['items'] as $r ) {
				echo '<tr class="' . ( $r['enabled'] ? '' : 'is-disabled' ) . '"><td><code>' . esc_html( $r['source'] ) . '</code>' . ( $r['note'] ? '<br><small>' . esc_html( $r['note'] ) . '</small>' : '' ) . '</td><td>' . esc_html( $r['target'] ) . '</td><td>' . (int) $r['status_code'] . '</td><td>' . esc_html( $r['match_type'] ) . '</td><td>' . (int) $r['hits'] . '</td><td>' . esc_html( $r['last_hit'] ? get_date_from_gmt( $r['last_hit'], 'Y-m-d H:i' ) : '—' ) . '</td><td class="advercio-actions">';
				echo '<a href="' . esc_url( Ui::url( 'redirects', array( 'edit' => (int) $r['id'] ) ) ) . '">' . esc_html__( 'Edit', 'advercio-seo' ) . '</a> ';
				echo '<a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=advercio_seo_redirect_toggle&id=' . (int) $r['id'] ), 'advercio_seo_redirect_toggle' ) ) . '">' . esc_html( $r['enabled'] ? __( 'Disable', 'advercio-seo' ) : __( 'Enable', 'advercio-seo' ) ) . '</a> ';
				echo '<a class="advercio-danger" data-confirm="' . esc_attr__( 'Delete this redirect?', 'advercio-seo' ) . '" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=advercio_seo_redirect_delete&id=' . (int) $r['id'] ), 'advercio_seo_redirect_delete' ) ) . '">' . esc_html__( 'Delete', 'advercio-seo' ) . '</a>';
				echo '</td></tr>';
			}
			echo '</tbody></table>';
			Ui::pagination( $result['total'], 50, $page );
		}
		Ui::card_end();
		if ( current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			Ui::settings_form( 'redirects', array( 'redirects_enabled', 'log_404' ) );
			Ui::card( __( 'Options', 'advercio-seo' ) );
			Ui::field( $this->settings, 'redirects_enabled', __( 'Execute redirects', 'advercio-seo' ) );
			Ui::field( $this->settings, 'log_404', __( 'Log 404 errors', 'advercio-seo' ) );
			Ui::card_end();
			Ui::settings_form_end();
		}
		Ui::footer();
	}

	/**
	 * 404 log.
	 *
	 * @return void
	 */
	public function not_found() {
		Ui::header( __( 'Broken Links & 404s', 'advercio-seo' ), __( 'URLs visitors and crawlers requested that do not exist.', 'advercio-seo' ) );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'open';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:enable
		$page   = $this->paged();
		$result = NotFoundMonitor::query(
			array(
				'status' => $status,
				'page'   => $page,
				'search' => $search,
			)
		);
		Ui::card( sprintf( /* translators: %d total */ __( '404 log (%d)', 'advercio-seo' ), $result['total'] ), 'measured' );
		echo '<div class="advercio-toolbar">';
		foreach ( array( 'open', 'ignored', 'redirected' ) as $st ) {
			echo '<a class="button ' . ( $st === $status ? 'active' : '' ) . '" href="' . esc_url( Ui::url( '404', array( 'status' => $st ) ) ) . '">' . esc_html( ucfirst( $st ) ) . '</a> ';
		}
		echo '<form method="get"><input type="hidden" name="page" value="advercio-seo-404" /><input type="search" name="s" value="' . esc_attr( $search ) . '" /> <button class="button">' . esc_html__( 'Search', 'advercio-seo' ) . '</button></form>';
		if ( current_user_can( Capabilities::MANAGE_REDIRECTS ) ) {
			echo '<a class="button advercio-danger" data-confirm="' . esc_attr__( 'Clear the entire 404 log?', 'advercio-seo' ) . '" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=advercio_seo_404_action&do=clear' ), 'advercio_seo_404_action' ) ) . '">' . esc_html__( 'Clear log', 'advercio-seo' ) . '</a>';
		}
		echo '</div>';
		if ( ! $this->settings->get( 'log_404' ) ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( '404 logging is disabled (Redirect Manager → Options).', 'advercio-seo' ) . '</p></div>';
		}
		if ( ! $result['items'] ) {
			Ui::empty_state( __( 'No 404s recorded', 'advercio-seo' ), __( 'New 404 requests will appear here.', 'advercio-seo' ) );
		} else {
			echo '<table class="widefat striped advercio-table"><thead><tr><th>URL</th><th>' . esc_html__( 'Hits', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Last referrer', 'advercio-seo' ) . '</th><th>' . esc_html__( 'First seen', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Last seen', 'advercio-seo' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $result['items'] as $r ) {
				echo '<tr><td><code>' . esc_html( $r['url'] ) . '</code></td><td>' . (int) $r['hits'] . '</td><td>' . esc_html( (string) $r['referrer'] ) . '</td><td>' . esc_html( get_date_from_gmt( $r['first_seen'], 'Y-m-d' ) ) . '</td><td>' . esc_html( get_date_from_gmt( $r['last_seen'], 'Y-m-d H:i' ) ) . '</td><td class="advercio-actions">';
				if ( current_user_can( Capabilities::MANAGE_REDIRECTS ) ) {
					echo '<a href="' . esc_url( Ui::url( 'redirects', array( 'from_404' => (int) $r['id'] ) ) ) . '">' . esc_html__( 'Redirect', 'advercio-seo' ) . '</a> ';
					$do = 'ignored' === $r['status'] ? 'open' : 'ignore';
					echo '<a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=advercio_seo_404_action&do=' . $do . '&id=' . (int) $r['id'] ), 'advercio_seo_404_action' ) ) . '">' . esc_html( 'ignore' === $do ? __( 'Ignore', 'advercio-seo' ) : __( 'Reopen', 'advercio-seo' ) ) . '</a>';
				}
				echo '</td></tr>';
			}
			echo '</tbody></table>';
			Ui::pagination( $result['total'], 50, $page );
		}
		Ui::card_end();
		$this->link_scanner();
		Ui::footer();
	}

	/**
	 * Outgoing broken-link scanner card.
	 *
	 * @return void
	 */
	private function link_scanner() {
		$counts = LinkMonitor::counts();
		$state  = LinkMonitor::state();
		$on     = (bool) $this->settings->get( 'link_check_enabled' );
		Ui::card( __( 'Broken links in your content', 'advercio-seo' ), 'measured' );
		echo '<div class="advercio-grid advercio-grid--stats">';
		Ui::stat( __( 'Links indexed', 'advercio-seo' ), $counts['links'] );
		Ui::stat( __( 'Unique URLs', 'advercio-seo' ), $counts['urls'] );
		Ui::stat( __( 'URLs checked', 'advercio-seo' ), $counts['checked'] );
		Ui::stat( __( 'Broken URLs', 'advercio-seo' ), $counts['broken'], $counts['broken'] ? 'bad' : 'good' );
		echo '</div>';
		/* translators: %s date */
		$done_text = __( 'Full index completed %s. Posts are re-indexed whenever they are saved.', 'advercio-seo' );
		echo '<p class="description">' . esc_html(
			$state['complete']
				? sprintf( $done_text, $state['last_full'] ? wp_date( 'Y-m-d H:i', $state['last_full'] ) : '—' )
				: __( 'Indexing is in progress (hourly batches).', 'advercio-seo' )
		) . ' ' . esc_html__( 'Status codes come from HTTP requests made by this site. A link can fail here and still work for visitors (for example sites that block automated requests), so check before editing.', 'advercio-seo' ) . '</p>';
		Ui::settings_form( '404', array( 'link_check_enabled' ) );
		Ui::field( $this->settings, 'link_check_enabled', __( 'Check links over HTTP (up to 25 URLs per hour, 3 per host, every URL re-checked weekly)', 'advercio-seo' ), __( 'Off by default because it sends requests to the sites you link to.', 'advercio-seo' ) );
		Ui::settings_form_end();
		if ( current_user_can( Capabilities::RUN_AUDITS ) ) {
			echo '<p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=advercio_seo_link_action&do=reindex' ), 'advercio_seo_link_action' ) ) . '">' . esc_html__( 'Re-index links now', 'advercio-seo' ) . '</a> ';
			if ( $on ) {
				echo '<a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=advercio_seo_link_action&do=check' ), 'advercio_seo_link_action' ) ) . '">' . esc_html__( 'Check a batch now', 'advercio-seo' ) . '</a>';
			}
			echo '</p>';
		}
		$page   = isset( $_GET['lpaged'] ) ? max( 1, absint( $_GET['lpaged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$broken = LinkMonitor::broken( $page, 30 );
		if ( ! $broken['items'] ) {
			Ui::empty_state( __( 'No broken links found', 'advercio-seo' ), $on ? __( 'Checked links that fail will appear here.', 'advercio-seo' ) : __( 'Turn on link checking to test indexed links.', 'advercio-seo' ) );
		} else {
			echo '<table class="widefat striped advercio-table"><thead><tr><th>URL</th><th>' . esc_html__( 'Result', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Found in', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Checked', 'advercio-seo' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $broken['items'] as $row ) {
				$result = (int) $row['status_code'] ? 'HTTP ' . (int) $row['status_code'] : ( '' !== (string) $row['error'] ? (string) $row['error'] : __( 'No response', 'advercio-seo' ) );
				echo '<tr><td><code>' . esc_html( (string) $row['url'] ) . '</code>' . ( (int) $row['is_internal'] ? ' <span class="advercio-badge">' . esc_html__( 'Internal', 'advercio-seo' ) . '</span>' : '' ) . '</td><td>' . esc_html( $result ) . '</td><td>';
				$links = array();
				foreach ( $row['posts'] as $post_id ) {
					$edit    = get_edit_post_link( $post_id );
					$title   = get_the_title( $post_id );
					$links[] = $edit ? '<a href="' . esc_url( $edit ) . '">' . esc_html( '' !== $title ? $title : '#' . $post_id ) . '</a>' : esc_html( $title );
				}
				echo implode( ', ', $links ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
				echo '</td><td>' . esc_html( get_date_from_gmt( (string) $row['checked_at'], 'Y-m-d H:i' ) ) . '</td><td>';
				if ( current_user_can( Capabilities::RUN_AUDITS ) ) {
					echo '<a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=advercio_seo_link_action&do=recheck&hash=' . rawurlencode( (string) $row['url_hash'] ) ), 'advercio_seo_link_action' ) ) . '">' . esc_html__( 'Re-check', 'advercio-seo' ) . '</a>';
				}
				echo '</td></tr>';
			}
			echo '</tbody></table>';
			$pages = (int) ceil( $broken['total'] / 30 );
			if ( $pages > 1 ) {
				echo '<p>';
				$last = min( $pages, 20 );
				for ( $i = 1; $i <= $last; $i++ ) {
					echo $i === $page ? '<strong>' . (int) $i . '</strong> ' : '<a href="' . esc_url( Ui::url( '404', array( 'lpaged' => $i ) ) ) . '">' . (int) $i . '</a> ';
				}
				echo '</p>';
			}
		}
		Ui::card_end();
	}

	// ------------------------------------------------------------------
	// Images.
	// ------------------------------------------------------------------

	/**
	 * Image SEO: media missing alt text.
	 *
	 * @return void
	 */
	public function images() {
		global $wpdb;
		Ui::header( __( 'Image SEO', 'advercio-seo' ), __( 'Advercio SEO never invents image descriptions or modifies media files.', 'advercio-seo' ) );
		$per  = 40;
		$page = $this->paged();
		$from = "FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_attachment_image_alt' WHERE p.post_type = 'attachment' AND p.post_mime_type LIKE 'image/%' AND ( m.meta_value IS NULL OR TRIM(m.meta_value) = '' )";
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) {$from}" );
		$all   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type LIKE 'image/%'" );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, p.post_title, p.post_parent {$from} ORDER BY p.ID DESC LIMIT %d OFFSET %d", $per, ( $page - 1 ) * $per ) );
		// phpcs:enable
		echo '<div class="advercio-grid advercio-grid--stats">';
		Ui::stat( __( 'Images in library', 'advercio-seo' ), $all );
		Ui::stat( __( 'Missing alt text', 'advercio-seo' ), $total, $total ? 'warn' : 'good' );
		echo '</div>';
		Ui::card( __( 'Images without alt text', 'advercio-seo' ), 'measured' );
		if ( ! $rows ) {
			Ui::empty_state( __( 'All images have alt text', 'advercio-seo' ), __( 'Nice work.', 'advercio-seo' ) );
		} else {
			echo '<div class="advercio-media-grid">';
			foreach ( $rows as $r ) {
				echo '<a class="advercio-media" href="' . esc_url( (string) get_edit_post_link( (int) $r->ID ) ) . '">' . wp_get_attachment_image( (int) $r->ID, array( 120, 120 ) ) . '<span>' . esc_html( $r->post_title ) . '</span></a>';
			}
			echo '</div>';
			Ui::pagination( $total, $per, $page );
		}
		Ui::card_end();
		Ui::footer();
	}

	// ------------------------------------------------------------------
	// Automation, reports, integrations and planned modules.
	// ------------------------------------------------------------------

	/**
	 * Automation Center.
	 *
	 * @return void
	 */
	public function automation() {
		Ui::header( __( 'Automation Center', 'advercio-seo' ), __( 'Scheduled jobs never change published content, redirects or indexing settings.', 'advercio-seo' ) );
		$jobs = array(
			'audit'   => array( __( 'Technical audit', 'advercio-seo' ), Cron::AUDIT, __( 'Site checks + content checks; resolves findings that disappeared.', 'advercio-seo' ) ),
			'daily'   => array( __( 'Maintenance', 'advercio-seo' ), Cron::DAILY, __( 'Prunes the 404 log and activity log by retention settings.', 'advercio-seo' ) ),
			'sitemap' => array( __( 'Sitemap cache refresh', 'advercio-seo' ), '', __( 'Sitemaps rebuild automatically when content changes; run to force a refresh.', 'advercio-seo' ) ),
			'links'   => array( __( 'Link index and check', 'advercio-seo' ), Cron::LINKS, __( 'Indexes links in published content; checks them when link checking is enabled. Never edits content.', 'advercio-seo' ) ),
		);
		Ui::card( __( 'Jobs', 'advercio-seo' ) );
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Job', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Next run', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Description', 'advercio-seo' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $jobs as $key => $job ) {
			$next = $job[1] ? wp_next_scheduled( $job[1] ) : false;
			echo '<tr><td>' . esc_html( $job[0] ) . '</td><td>' . esc_html( $next ? get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $next ), 'Y-m-d H:i' ) : ( $job[1] ? __( 'Not scheduled', 'advercio-seo' ) : __( 'On change', 'advercio-seo' ) ) ) . '</td><td>' . esc_html( $job[2] ) . '</td><td><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=advercio_seo_run_job&job=' . $key ), 'advercio_seo_run_job' ) ) . '">' . esc_html__( 'Run now', 'advercio-seo' ) . '</a></td></tr>';
		}
		echo '</tbody></table>';
		if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) {
			echo '<p class="is-warning">' . esc_html__( 'DISABLE_WP_CRON is set: make sure a server cron calls wp-cron.php.', 'advercio-seo' ) . '</p>';
		}
		Ui::card_end();
		Ui::card( __( 'Execution history', 'advercio-seo' ), 'measured' );
		$rows = array_merge( Logger::recent( 10, 'audit' ), Logger::recent( 10, 'automation' ), Logger::recent( 5, 'cron' ) );
		usort(
			$rows,
			static function ( $a, $b ) {
				return (int) $b->id - (int) $a->id;
			}
		);
		if ( ! $rows ) {
			Ui::empty_state( __( 'No runs yet', 'advercio-seo' ), __( 'Job executions are logged here.', 'advercio-seo' ) );
		} else {
			echo '<ul class="advercio-activity">';
			foreach ( array_slice( $rows, 0, 15 ) as $row ) {
				echo '<li><span>[' . esc_html( $row->level ) . '] ' . esc_html( $row->message ) . '</span><time>' . esc_html( get_date_from_gmt( $row->created_at, 'Y-m-d H:i' ) ) . '</time></li>';
			}
			echo '</ul>';
		}
		Ui::card_end();
		Ui::footer();
	}

	/**
	 * Reports & activity log.
	 *
	 * @return void
	 */
	public function reports() {
		Ui::header( __( 'Reports & Activity', 'advercio-seo' ) );
		Ui::card( __( 'Activity log', 'advercio-seo' ), 'measured' );
		$rows = Logger::recent( 100 );
		if ( ! $rows ) {
			Ui::empty_state( __( 'No activity yet', 'advercio-seo' ), __( 'Settings changes, redirect edits and audits are recorded here.', 'advercio-seo' ) );
		} else {
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Time', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Level', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Channel', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Message', 'advercio-seo' ) . '</th><th>' . esc_html__( 'User', 'advercio-seo' ) . '</th></tr></thead><tbody>';
			foreach ( $rows as $row ) {
				$user = $row->user_id ? get_userdata( (int) $row->user_id ) : null;
				echo '<tr><td>' . esc_html( get_date_from_gmt( $row->created_at, 'Y-m-d H:i' ) ) . '</td><td>' . esc_html( $row->level ) . '</td><td>' . esc_html( $row->channel ) . '</td><td>' . esc_html( $row->message ) . ( $row->context ? '<br><code class="advercio-context">' . esc_html( $row->context ) . '</code>' : '' ) . '</td><td>' . esc_html( $user ? $user->display_name : '—' ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		Ui::card_end();
		Ui::card( __( 'Scheduled SEO reports', 'advercio-seo' ), 'planned' );
		echo '<p>' . esc_html__( 'Email/PDF performance summaries depend on Search Console integration (Phase 6) and the automation center expansion (Phase 8).', 'advercio-seo' ) . '</p>';
		Ui::card_end();
		Ui::footer();
	}

	/**
	 * Integrations status.
	 *
	 * @return void
	 */
	public function integrations() {
		Ui::header( __( 'Integrations', 'advercio-seo' ), __( 'All integrations are optional. Core SEO features work without any connected service.', 'advercio-seo' ) );
		$rows = array(
			array( 'Google Search Console', 'unavailable', __( 'OAuth connection, property selection and performance sync — Phase 6.', 'advercio-seo' ) ),
			array( 'Google Analytics 4', 'unavailable', __( 'Optional organic traffic and engagement metrics — Phase 6.', 'advercio-seo' ) ),
			array( __( 'AI providers', 'advercio-seo' ), 'unavailable', __( 'Provider-independent, opt-in AI suggestions — Phase 5.', 'advercio-seo' ) ),
			array( __( 'Keyword data providers', 'advercio-seo' ), 'unavailable', __( 'Licensed keyword metrics — Phase 5.', 'advercio-seo' ) ),
		);
		$theme = wp_get_theme();
		Ui::card( __( 'Services', 'advercio-seo' ) );
		echo '<table class="widefat striped"><tbody>';
		foreach ( $rows as $r ) {
			echo '<tr><th>' . esc_html( $r[0] ) . '</th><td>';
			Ui::badge( $r[1] );
			echo '</td><td>' . esc_html( $r[2] ) . '</td></tr>';
		}
		echo '</tbody></table>';
		Ui::card_end();
		Ui::card( __( 'Advercio ecosystem', 'advercio-seo' ) );
		/* translators: %s theme name */
		echo '<p>' . esc_html( sprintf( __( 'Active theme: %s. Advercio SEO has no hard dependency on any theme; output is preserved when themes change.', 'advercio-seo' ), $theme->get( 'Name' ) ) ) . '</p>';
		echo '<p class="description">' . esc_html__( 'Advercio products integrate through the advercio_seo_loaded action and documented filters (see docs/INTEGRATIONS.md).', 'advercio-seo' ) . '</p>';
		Ui::card_end();
		Ui::footer();
	}

	/**
	 * Search performance (not connected yet).
	 *
	 * @return void
	 */
	public function performance() {
		$this->planned(
			__( 'Search Performance', 'advercio-seo' ),
			__( 'Phase 6', 'advercio-seo' ),
			array(
				__( 'Google Search Console OAuth connection with token refresh and disconnection', 'advercio-seo' ),
				__( 'Clicks, impressions, CTR and average position by query, page, device and country', 'advercio-seo' ),
				__( 'Date ranges and period comparison; every metric labelled with source and reporting date', 'advercio-seo' ),
				__( 'High-impression / low-CTR opportunities and underperforming content', 'advercio-seo' ),
				__( 'Optional GA4 organic sessions and engagement, kept separate from Search Console data', 'advercio-seo' ),
			)
		);
	}

	/**
	 * Internal linking.
	 *
	 * @return void
	 */
	public function links() {
		$this->planned(
			__( 'Internal Linking', 'advercio-seo' ),
			__( 'Phase 8', 'advercio-seo' ),
			array(
				__( 'Link index with incoming/outgoing counts and orphan-page detection', 'advercio-seo' ),
				__( 'Related-article and anchor-text suggestions with preview', 'advercio-seo' ),
				__( 'Manual approval and selective insertion — never automatic edits to published content', 'advercio-seo' ),
			)
		);
	}

	/**
	 * Planner.
	 *
	 * @return void
	 */
	public function planner() {
		$this->planned(
			__( 'Content Growth Planner', 'advercio-seo' ),
			__( 'Phase 8', 'advercio-seo' ),
			array(
				__( 'Editorial tasks with assignment based on WordPress permissions', 'advercio-seo' ),
				__( 'Content calendar, topic clusters and update recommendations from connected data', 'advercio-seo' ),
			)
		);
	}

	/**
	 * AI assistant.
	 *
	 * @return void
	 */
	public function ai() {
		$this->planned(
			__( 'AI Assistant', 'advercio-seo' ),
			__( 'Phase 5', 'advercio-seo' ),
			array(
				__( 'Provider-independent architecture with encrypted credentials and usage limits', 'advercio-seo' ),
				__( 'Title, description, keyword, entity and Hindi SEO suggestions — clearly labelled AI-generated', 'advercio-seo' ),
				__( 'Explicit consent before any content is sent to a provider; approval before any change is applied', 'advercio-seo' ),
			)
		);
	}
}
