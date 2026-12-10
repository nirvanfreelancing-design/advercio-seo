<?php
/**
 * Uninstall: removes data only when the administrator opted in (per site).
 *
 * @package Advercio\SEO
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/src/autoload.php';

/**
 * Remove Advercio SEO data from the current site if that site opted in.
 *
 * @return void
 */
function advercio_seo_uninstall_site() {
	global $wpdb;
	foreach ( array( 'advercio_seo_daily', 'advercio_seo_audit', 'advercio_seo_links', 'advercio_seo_gsc_sync', 'advercio_seo_ga4_sync', 'advercio_seo_availability' ) as $advercio_hook ) {
		wp_clear_scheduled_hook( $advercio_hook );
	}
	$advercio_settings = get_option( 'advercio_seo_settings', array() );
	if ( empty( $advercio_settings['delete_data_on_uninstall'] ) ) {
		return; // Default: keep all SEO data so nothing is lost.
	}
	foreach ( array( 'advercio_seo_redirects', 'advercio_seo_404', 'advercio_seo_issues', 'advercio_seo_issue_events', 'advercio_seo_log', 'advercio_seo_migration', 'advercio_seo_links', 'advercio_seo_gsc_totals', 'advercio_seo_gsc_pages', 'advercio_seo_gsc_queries', 'advercio_seo_gsc_dims', 'advercio_seo_ga4_totals', 'advercio_seo_ga4_pages', 'advercio_seo_import_sets', 'advercio_seo_import_gsc', 'advercio_seo_import_ga4' ) as $advercio_table ) {
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$advercio_table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
	}
	// phpcs:disable WordPress.DB.DirectDatabaseQuery
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( 'advercio_seo_' ) . '%', $wpdb->esc_like( '_transient_advercio_seo_' ) . '%', $wpdb->esc_like( '_transient_timeout_advercio_seo_' ) . '%' ) );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_advercio_seo_' ) . '%' ) );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_advercio_seo_' ) . '%' ) );
	// phpcs:enable
	\Advercio\SEO\Core\Capabilities::uninstall();
	wp_cache_flush();
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $advercio_site_id ) {
		switch_to_blog( (int) $advercio_site_id );
		advercio_seo_uninstall_site();
		restore_current_blog();
	}
} else {
	advercio_seo_uninstall_site();
}
