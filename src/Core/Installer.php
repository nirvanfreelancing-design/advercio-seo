<?php
/**
 * Activation, database schema and upgrades.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Creates/updates tables via dbDelta. Schema changes bump ADVERCIO_SEO_DB_VERSION
 * and are documented in ARCHITECTURE.md.
 */
class Installer {

	const DB_OPTION = 'advercio_seo_db_version';

	/**
	 * Table names (unprefixed suffix => full name).
	 *
	 * @return array<string, string>
	 */
	public static function tables() {
		global $wpdb;
		return array(
			'redirects' => $wpdb->prefix . 'advercio_seo_redirects',
			'not_found' => $wpdb->prefix . 'advercio_seo_404',
			'issues'    => $wpdb->prefix . 'advercio_seo_issues',
			'issue_events' => $wpdb->prefix . 'advercio_seo_issue_events',
			'log'       => $wpdb->prefix . 'advercio_seo_log',
			'migration' => $wpdb->prefix . 'advercio_seo_migration',
			'links'     => $wpdb->prefix . 'advercio_seo_links',
			'gsc_totals'  => $wpdb->prefix . 'advercio_seo_gsc_totals',
			'gsc_pages'   => $wpdb->prefix . 'advercio_seo_gsc_pages',
			'gsc_queries' => $wpdb->prefix . 'advercio_seo_gsc_queries',
			'gsc_dims'    => $wpdb->prefix . 'advercio_seo_gsc_dims',
			'ga4_totals'  => $wpdb->prefix . 'advercio_seo_ga4_totals',
			'ga4_pages'   => $wpdb->prefix . 'advercio_seo_ga4_pages',
			'import_sets' => $wpdb->prefix . 'advercio_seo_import_sets',
			'import_gsc'  => $wpdb->prefix . 'advercio_seo_import_gsc',
			'import_ga4'  => $wpdb->prefix . 'advercio_seo_import_ga4',
			'tasks'       => $wpdb->prefix . 'advercio_seo_tasks',
		);
	}

	/**
	 * Table name helper.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	public static function table( $key ) {
		$tables = self::tables();
		return $tables[ $key ];
	}

	/**
	 * Activation hook.
	 *
	 * @param bool $network_wide Network activation.
	 * @return void
	 */
	public static function activate( $network_wide = false ) {
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			) as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::install();
				restore_current_blog();
			}
			return;
		}
		self::install();
	}

	/**
	 * Deactivation: clear scheduled events and rewrite rules. Data is kept.
	 *
	 * @return void
	 */
	public static function deactivate() {
		Cron::unschedule_all();
		delete_option( 'advercio_seo_rewrite_version' );
		flush_rewrite_rules( false );
	}

	/**
	 * Run upgrades when the stored DB version is behind.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		$stored = (string) get_option( self::DB_OPTION );
		if ( $stored !== (string) ADVERCIO_SEO_DB_VERSION ) {
			self::install();
			if ( '' !== $stored && (int) $stored < 7 ) {
				// DB v7 resolves internal link targets: re-index existing links in the hourly batches.
				\Advercio\SEO\Links\LinkMonitor::reset_index();
			}
		}
	}

	/**
	 * Install / upgrade.
	 *
	 * @return void
	 */
	public static function install() {
		self::create_tables();
		Capabilities::install();
		if ( false === get_option( Settings::OPTION ) ) {
			add_option( Settings::OPTION, Settings::defaults(), '', true );
		}
		update_option( self::DB_OPTION, ADVERCIO_SEO_DB_VERSION, true );
		Cron::schedule_all();
		// Sitemaps module flushes rewrite rules on next init when this differs.
		delete_option( 'advercio_seo_rewrite_version' );
	}

	/**
	 * Create tables.
	 *
	 * @return void
	 */
	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$t       = self::tables();

		$sql = array();

		$sql[] = "CREATE TABLE {$t['redirects']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			source varchar(255) NOT NULL,
			match_type varchar(10) NOT NULL DEFAULT 'exact',
			target text NOT NULL,
			status_code smallint(3) unsigned NOT NULL DEFAULT 301,
			query_mode varchar(10) NOT NULL DEFAULT 'ignore',
			enabled tinyint(1) unsigned NOT NULL DEFAULT 1,
			hits bigint(20) unsigned NOT NULL DEFAULT 0,
			last_hit datetime NULL DEFAULT NULL,
			note varchar(255) NOT NULL DEFAULT '',
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY source (source(191)),
			KEY enabled_type (enabled,match_type)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['not_found']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			url_hash char(32) NOT NULL,
			url text NOT NULL,
			referrer text NULL,
			user_agent varchar(255) NOT NULL DEFAULT '',
			hits bigint(20) unsigned NOT NULL DEFAULT 1,
			status varchar(12) NOT NULL DEFAULT 'open',
			first_seen datetime NOT NULL,
			last_seen datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY url_hash (url_hash),
			KEY last_seen (last_seen),
			KEY status (status)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['issues']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			issue_hash char(32) NOT NULL,
			issue_type varchar(64) NOT NULL,
			severity varchar(10) NOT NULL DEFAULT 'warning',
			object_type varchar(20) NOT NULL DEFAULT 'post',
			object_id bigint(20) unsigned NOT NULL DEFAULT 0,
			url text NULL,
			message text NOT NULL,
			suggestion text NULL,
			source varchar(12) NOT NULL DEFAULT 'rule',
			status varchar(10) NOT NULL DEFAULT 'open',
			detected_at datetime NOT NULL,
			last_checked datetime NOT NULL,
			resolved_at datetime NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY issue_hash (issue_hash),
			KEY status_severity (status,severity),
			KEY object (object_type,object_id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['issue_events']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			issue_id bigint(20) unsigned NOT NULL,
			event varchar(12) NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY issue_id (issue_id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['log']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			level varchar(10) NOT NULL DEFAULT 'info',
			channel varchar(40) NOT NULL DEFAULT 'core',
			message text NOT NULL,
			context longtext NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY created_at (created_at),
			KEY channel (channel)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['migration']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			run_id varchar(40) NOT NULL,
			object_type varchar(10) NOT NULL DEFAULT 'post',
			object_id bigint(20) unsigned NOT NULL DEFAULT 0,
			field varchar(64) NOT NULL DEFAULT '',
			old_value longtext NULL,
			new_value longtext NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY run_id (run_id),
			KEY object (object_type,object_id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['links']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			post_id bigint(20) unsigned NOT NULL,
			url_hash char(32) NOT NULL,
			url text NOT NULL,
			host varchar(191) NOT NULL DEFAULT '',
			is_internal tinyint(1) unsigned NOT NULL DEFAULT 0,
			target_id bigint(20) unsigned NOT NULL DEFAULT 0,
			status_code smallint(5) unsigned NOT NULL DEFAULT 0,
			error varchar(255) NOT NULL DEFAULT '',
			checked_at datetime NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY post_url (post_id,url_hash),
			KEY url_hash (url_hash),
			KEY target_id (target_id),
			KEY checked_at (checked_at),
			KEY status_code (status_code)
		) $charset;";

		// Search Console data. property = md5(property id); url/query text lives once in gsc_dims.
		$sql[] = "CREATE TABLE {$t['gsc_totals']} (
			property char(32) NOT NULL,
			date date NOT NULL,
			clicks int(10) unsigned NOT NULL DEFAULT 0,
			impressions int(10) unsigned NOT NULL DEFAULT 0,
			position float NOT NULL DEFAULT 0,
			PRIMARY KEY  (property,date)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['gsc_pages']} (
			property char(32) NOT NULL,
			date date NOT NULL,
			url_hash char(32) NOT NULL,
			clicks int(10) unsigned NOT NULL DEFAULT 0,
			impressions int(10) unsigned NOT NULL DEFAULT 0,
			position float NOT NULL DEFAULT 0,
			PRIMARY KEY  (property,date,url_hash),
			KEY url_date (property,url_hash,date)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['gsc_queries']} (
			property char(32) NOT NULL,
			date date NOT NULL,
			url_hash char(32) NOT NULL,
			query_hash char(32) NOT NULL,
			clicks int(10) unsigned NOT NULL DEFAULT 0,
			impressions int(10) unsigned NOT NULL DEFAULT 0,
			position float NOT NULL DEFAULT 0,
			PRIMARY KEY  (property,date,url_hash,query_hash),
			KEY query_date (property,query_hash,date),
			KEY url_date (property,url_hash,date)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['gsc_dims']} (
			hash char(32) NOT NULL,
			value text NOT NULL,
			PRIMARY KEY  (hash)
		) $charset;";

		// GA4 organic-search figures (channel "Organic Search"); landing-page paths live in gsc_dims.
		$sql[] = "CREATE TABLE {$t['ga4_totals']} (
			property char(32) NOT NULL,
			date date NOT NULL,
			sessions int(10) unsigned NOT NULL DEFAULT 0,
			engaged_sessions int(10) unsigned NOT NULL DEFAULT 0,
			engagement_seconds bigint(20) unsigned NOT NULL DEFAULT 0,
			key_events int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (property,date)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['ga4_pages']} (
			property char(32) NOT NULL,
			date date NOT NULL,
			url_hash char(32) NOT NULL,
			sessions int(10) unsigned NOT NULL DEFAULT 0,
			engaged_sessions int(10) unsigned NOT NULL DEFAULT 0,
			engagement_seconds bigint(20) unsigned NOT NULL DEFAULT 0,
			key_events int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (property,date,url_hash),
			KEY url_hash (url_hash)
		) $charset;";

		// Manually imported CSV datasets (DB v6). Search Console and GA4 rows are kept in
		// separate tables so their metrics can never be mixed; NULL = not in the file.
		$sql[] = "CREATE TABLE {$t['import_sets']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			source varchar(20) NOT NULL,
			dimension varchar(20) NOT NULL,
			period_start date NOT NULL,
			period_end date NOT NULL,
			file_name varchar(190) NOT NULL DEFAULT '',
			file_hash char(64) NOT NULL,
			row_count int(10) unsigned NOT NULL DEFAULT 0,
			metric_columns varchar(255) NOT NULL DEFAULT '',
			imported_by bigint(20) unsigned NOT NULL DEFAULT 0,
			imported_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY source_period (source,period_end),
			KEY file_hash (file_hash)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['import_gsc']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			set_id bigint(20) unsigned NOT NULL,
			key_hash char(32) NOT NULL,
			key_value text NOT NULL,
			clicks int(10) unsigned NOT NULL DEFAULT 0,
			impressions int(10) unsigned NOT NULL DEFAULT 0,
			position float NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY set_key (set_id,key_hash)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['import_ga4']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			set_id bigint(20) unsigned NOT NULL,
			key_hash char(32) NOT NULL,
			key_value text NOT NULL,
			sessions int(10) unsigned NOT NULL DEFAULT 0,
			engaged_sessions int(10) unsigned NULL DEFAULT NULL,
			engagement_rate double NULL DEFAULT NULL,
			key_events double NULL DEFAULT NULL,
			avg_engagement double NULL DEFAULT NULL,
			active_users int(10) unsigned NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY set_key (set_id,key_hash)
		) $charset;";

		// Content planner tasks (DB v7).
		$sql[] = "CREATE TABLE {$t['tasks']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			type varchar(30) NOT NULL DEFAULT 'custom',
			title varchar(255) NOT NULL DEFAULT '',
			note text NULL,
			assignee bigint(20) unsigned NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'open',
			due_date date NULL DEFAULT NULL,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY status_due (status,due_date),
			KEY assignee (assignee,status),
			KEY post_id (post_id)
		) $charset;";

		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}
	}
}
