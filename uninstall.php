<?php
/**
 * Uninstall: removes data only when the administrator opted in.
 *
 * @package Advercio\SEO
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$advercio_settings = get_option( 'advercio_seo_settings', array() );
if ( empty( $advercio_settings['delete_data_on_uninstall'] ) ) {
	return; // Default: keep all SEO data so nothing is lost.
}

global $wpdb;
foreach ( array( 'advercio_seo_redirects', 'advercio_seo_404', 'advercio_seo_issues', 'advercio_seo_log' ) as $advercio_table ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$advercio_table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
}
foreach ( array( 'advercio_seo_settings', 'advercio_seo_db_version', 'advercio_seo_last_audit', 'advercio_seo_rewrite_version', 'advercio_seo_sitemap_cache_ver' ) as $advercio_option ) {
	delete_option( $advercio_option );
}
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_advercio_seo_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_advercio_seo_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

require_once __DIR__ . '/src/autoload.php';
\Advercio\SEO\Core\Capabilities::uninstall();
wp_clear_scheduled_hook( 'advercio_seo_daily' );
wp_clear_scheduled_hook( 'advercio_seo_audit' );
