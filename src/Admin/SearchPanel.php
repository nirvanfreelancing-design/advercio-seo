<?php
/**
 * "Search" tab of the post editor meta box: per-URL Google data.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Admin;

use Advercio\SEO\Ga4\Connection as Ga4Connection;
use Advercio\SEO\Ga4\Report as Ga4Report;
use Advercio\SEO\Ga4\Reports as Ga4Reports;
use Advercio\SEO\Google\Client as GoogleClient;
use Advercio\SEO\Gsc\Connection as GscConnection;
use Advercio\SEO\Gsc\Metrics as GscMetrics;
use Advercio\SEO\Gsc\Reports as GscReports;
use Advercio\SEO\Import\Datasets;
use Advercio\SEO\SiteKit\SiteKit;

defined( 'ABSPATH' ) || exit;

/**
 * Source order per service: live data through Site Kit; the direct connection when it
 * is switched on; otherwise the newest imported page-level dataset that contains the
 * URL. Each block names its source and period. Rendered on demand through the REST API.
 */
class SearchPanel {

	/**
	 * Direct connection ready for a service?
	 *
	 * @param string $service gsc|ga4.
	 * @return bool
	 */
	private static function direct( $service ) {
		if ( ! GoogleClient::is_enabled() ) {
			return false;
		}
		return 'gsc' === $service ? GscConnection::is_connected() && '' !== GscConnection::property() : Ga4Connection::is_ready();
	}

	/**
	 * Is any per-URL source available (decides whether the tab is shown)?
	 *
	 * @return bool
	 */
	public static function available() {
		return SiteKit::ready( 'gsc' ) || SiteKit::ready( 'ga4' ) || self::direct( 'gsc' ) || self::direct( 'ga4' ) || (bool) Datasets::all();
	}

	/**
	 * Render the panel HTML.
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	public static function render( $post ) {
		ob_start();
		$url = (string) get_permalink( $post );
		if ( SiteKit::ready( 'gsc' ) ) {
			self::live_gsc( $url );
		} elseif ( self::direct( 'gsc' ) ) {
			self::direct_gsc( $post );
		} else {
			self::imported( 'gsc', $url );
		}
		if ( SiteKit::ready( 'ga4' ) ) {
			self::live_ga4( $url );
		} elseif ( self::direct( 'ga4' ) ) {
			self::direct_ga4( $post );
		} elseif ( ! self::imported( 'ga4_organic', $url, false ) ) {
			self::imported( 'ga4_landing', $url );
		}
		return (string) ob_get_clean();
	}

	/**
	 * Live Search Console block.
	 *
	 * @param string $url URL.
	 * @return void
	 */
	private static function live_gsc( $url ) {
		$r = SiteKit::window( 28 );
		echo '<h4>' . esc_html__( 'Google Search Console', 'advercio-seo' ) . '</h4><p class="advercio-source">';
		Ui::badge( 'live' );
		/* translators: 1: start date 2: end date */
		echo ' ' . esc_html( sprintf( __( 'Google Search Console via Site Kit, %1$s to %2$s.', 'advercio-seo' ), $r['start'], $r['end'] ) ) . '</p>';
		$t = SiteKit::gsc_totals( $r['start'], $r['end'], $url );
		if ( is_wp_error( $t ) ) {
			echo '<p class="is-warning">' . esc_html( GoogleScreens::error_text( $t ) ) . '</p>';
			return;
		}
		if ( 0 === $t['impressions'] ) {
			echo '<p>' . esc_html__( 'Google reported no impressions for this URL in this period.', 'advercio-seo' ) . '</p>';
			return;
		}
		self::gsc_totals_table( $t );
		$q = SiteKit::gsc_rows( 'query', $r['start'], $r['end'], 10, $url );
		if ( is_array( $q ) && $q ) {
			echo '<h4>' . esc_html__( 'Top queries', 'advercio-seo' ) . '</h4>';
			GoogleScreens::gsc_rows_table( $q, __( 'Query', 'advercio-seo' ), false );
		}
	}

	/**
	 * Live GA4 block (sessions that started on this page).
	 *
	 * @param string $url URL.
	 * @return void
	 */
	private static function live_ga4( $url ) {
		$r    = SiteKit::window( 28 );
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		echo '<h4>' . esc_html__( 'Google Analytics 4 · Organic Search', 'advercio-seo' ) . '</h4><p class="advercio-source">';
		Ui::badge( 'live' );
		/* translators: 1: start date 2: end date */
		echo ' ' . esc_html( sprintf( __( 'GA4 via Site Kit: Organic Search sessions that started on this page, %1$s to %2$s.', 'advercio-seo' ), $r['start'], $r['end'] ) ) . '</p>';
		$t = SiteKit::ga4_totals( $r['start'], $r['end'], '' !== $path ? $path : '/' );
		if ( is_wp_error( $t ) ) {
			echo '<p class="is-warning">' . esc_html( GoogleScreens::error_text( $t ) ) . '</p>';
			return;
		}
		if ( 0 === $t['sessions'] ) {
			echo '<p>' . esc_html__( 'GA4 recorded no Organic Search sessions starting on this page in this period.', 'advercio-seo' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped"><tbody>';
		echo '<tr><th>' . esc_html__( 'Organic sessions', 'advercio-seo' ) . '</th><td>' . esc_html( GoogleScreens::num( $t['sessions'] ) ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Engagement rate', 'advercio-seo' ) . '</th><td>' . esc_html( GoogleScreens::pct( $t['engagement_rate'] ) ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Key events', 'advercio-seo' ) . '</th><td>' . esc_html( GoogleScreens::num( $t['key_events'] ) ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Average session duration', 'advercio-seo' ) . '</th><td>' . esc_html( GoogleScreens::dur( $t['avg_session_duration'] ) ) . '</td></tr>';
		echo '</tbody></table>';
	}

	/**
	 * Search Console totals table.
	 *
	 * @param array<string, mixed> $t Totals.
	 * @return void
	 */
	private static function gsc_totals_table( array $t ) {
		echo '<table class="widefat striped"><tbody>';
		echo '<tr><th>' . esc_html__( 'Clicks', 'advercio-seo' ) . '</th><td>' . esc_html( GoogleScreens::num( $t['clicks'] ) ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Impressions', 'advercio-seo' ) . '</th><td>' . esc_html( GoogleScreens::num( $t['impressions'] ) ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'CTR', 'advercio-seo' ) . '</th><td>' . esc_html( GoogleScreens::pct( $t['ctr'] ) ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Average position', 'advercio-seo' ) . '</th><td>' . esc_html( GoogleScreens::num( $t['position'], 1 ) ) . '</td></tr>';
		echo '</tbody></table>';
	}

	/**
	 * Imported block for a source.
	 *
	 * @param string $source     Source.
	 * @param string $url        URL.
	 * @param bool   $show_empty Print a message when nothing matches.
	 * @return bool Whether a row was found.
	 */
	private static function imported( $source, $url, $show_empty = true ) {
		$hit     = Datasets::for_url( $source, $url );
		$sources = Datasets::sources();
		if ( null === $hit ) {
			if ( $show_empty ) {
				echo '<h4>' . esc_html( Datasets::is_gsc( $source ) ? __( 'Google Search Console', 'advercio-seo' ) : __( 'Google Analytics 4', 'advercio-seo' ) ) . '</h4>';
				echo '<p>' . esc_html__( 'No live connection, and no imported page-level dataset contains this URL.', 'advercio-seo' ) . '</p>';
			}
			return false;
		}
		echo '<h4>' . esc_html( $sources[ $source ] ) . '</h4><p class="advercio-source">';
		Ui::badge( 'imported' );
		/* translators: 1: start 2: end 3: file */
		echo ' ' . esc_html( sprintf( __( '%1$s to %2$s, from %3$s.', 'advercio-seo' ), $hit['set']['period_start'], $hit['set']['period_end'], $hit['set']['file_name'] ) ) . '</p>';
		$row = $hit['row'];
		if ( Datasets::is_gsc( $source ) ) {
			self::gsc_totals_table( $row );
			return true;
		}
		echo '<table class="widefat striped"><tbody>';
		echo '<tr><th>' . esc_html( 'ga4_organic' === $source ? __( 'Organic sessions', 'advercio-seo' ) : __( 'Sessions', 'advercio-seo' ) ) . '</th><td>' . esc_html( GoogleScreens::num( $row['sessions'] ) ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Engagement rate', 'advercio-seo' ) . '</th><td>' . esc_html( GoogleScreens::pct( $row['engagement_rate'] ) ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Key events', 'advercio-seo' ) . '</th><td>' . esc_html( GoogleScreens::num( $row['key_events'] ) ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Average engagement time per session', 'advercio-seo' ) . '</th><td>' . esc_html( GoogleScreens::dur( $row['avg_engagement'] ) ) . '</td></tr>';
		echo '</tbody></table>';
		return true;
	}

	/**
	 * Search Console block (direct connection, synced data).
	 *
	 * @param \WP_Post $post Post.
	 * @return void
	 */
	private static function direct_gsc( $post ) {
		echo '<h4>' . esc_html__( 'Google Search Console', 'advercio-seo' ) . '</h4>';
		$coverage = GscReports::coverage();
		if ( ! $coverage['days'] ) {
			echo '<p>' . esc_html__( 'No Search Console data has been synced yet.', 'advercio-seo' ) . '</p>';
			return;
		}
		$r    = GscMetrics::ranges( $coverage['latest'], 28 );
		$data = GscReports::for_url( (string) get_permalink( $post ), $r['start'], $r['end'] );
		echo '<p class="advercio-source">';
		Ui::badge( 'measured' );
		/* translators: 1: start date 2: end date */
		echo ' ' . esc_html( sprintf( __( 'Google Search Console, %1$s to %2$s.', 'advercio-seo' ), $r['start'], $r['end'] ) ) . '</p>';
		if ( null === $data ) {
			echo '<p>' . esc_html__( 'Google reported no impressions for this URL in this period.', 'advercio-seo' ) . '</p>';
			return;
		}
		$t = $data['totals'];
		echo '<table class="widefat striped"><tbody>';
		echo '<tr><th>' . esc_html__( 'Clicks', 'advercio-seo' ) . '</th><td>' . esc_html( number_format_i18n( (int) $t['clicks'] ) ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Impressions', 'advercio-seo' ) . '</th><td>' . esc_html( number_format_i18n( (int) $t['impressions'] ) ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'CTR', 'advercio-seo' ) . '</th><td>' . esc_html( number_format_i18n( 100 * (float) $t['ctr'], 1 ) . '%' ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Average position', 'advercio-seo' ) . '</th><td>' . esc_html( number_format_i18n( (float) $t['position'], 1 ) ) . '</td></tr>';
		echo '</tbody></table>';
		if ( $data['queries'] ) {
			echo '<h4>' . esc_html__( 'Top queries', 'advercio-seo' ) . '</h4><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Query', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Clicks', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Impressions', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Position', 'advercio-seo' ) . '</th></tr></thead><tbody>';
			foreach ( $data['queries'] as $q ) {
				echo '<tr><td>' . esc_html( $q['label'] ) . '</td><td>' . esc_html( number_format_i18n( $q['clicks'] ) ) . '</td><td>' . esc_html( number_format_i18n( $q['impressions'] ) ) . '</td><td>' . esc_html( number_format_i18n( $q['position'], 1 ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
	}

	/**
	 * GA4 organic-search block (direct connection, synced data) (landing page = this post's path).
	 *
	 * @param \WP_Post $post Post.
	 * @return void
	 */
	private static function direct_ga4( $post ) {
		echo '<h4>' . esc_html__( 'Google Analytics 4 · Organic Search', 'advercio-seo' ) . '</h4>';
		$coverage = Ga4Reports::coverage();
		if ( ! $coverage['days'] ) {
			echo '<p>' . esc_html__( 'No GA4 data has been synced yet.', 'advercio-seo' ) . '</p>';
			return;
		}
		$r    = GscMetrics::ranges( $coverage['latest'], 28 );
		$path = (string) wp_parse_url( (string) get_permalink( $post ), PHP_URL_PATH );
		$rows = '' !== $path ? Ga4Reports::pages( $r['start'], $r['end'], 1, $path ) : array();
		echo '<p class="advercio-source">';
		Ui::badge( 'measured' );
		/* translators: 1: start date 2: end date */
		echo ' ' . esc_html( sprintf( __( 'GA4 sessions from organic search (all search engines), %1$s to %2$s.', 'advercio-seo' ), $r['start'], $r['end'] ) ) . '</p>';
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'GA4 recorded no organic-search sessions starting on this page in this period.', 'advercio-seo' ) . '</p>';
			return;
		}
		$t = $rows[0];
		echo '<table class="widefat striped"><tbody>';
		echo '<tr><th>' . esc_html__( 'Organic sessions', 'advercio-seo' ) . '</th><td>' . esc_html( number_format_i18n( $t['sessions'] ) ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Engagement rate', 'advercio-seo' ) . '</th><td>' . esc_html( number_format_i18n( 100 * $t['engagement_rate'], 1 ) . '%' ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Average engagement time per session', 'advercio-seo' ) . '</th><td>' . esc_html( Ga4Report::duration( $t['avg_engagement'] ) ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Key events', 'advercio-seo' ) . '</th><td>' . esc_html( number_format_i18n( $t['key_events'] ) ) . '</td></tr>';
		echo '</tbody></table>';
	}
}
