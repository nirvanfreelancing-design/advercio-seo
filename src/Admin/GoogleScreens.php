<?php
/**
 * Google data screens: Site Kit status and live data, CSV import, imported datasets.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Admin;

use Advercio\SEO\Core\Capabilities;
use Advercio\SEO\Ga4\Report as Ga4Report;
use Advercio\SEO\Google\Client as GoogleClient;
use Advercio\SEO\Gsc\Metrics as GscMetrics;
use Advercio\SEO\Import\Datasets;
use Advercio\SEO\SiteKit\SiteKit;
use Advercio\SEO\SiteKit\Status;

defined( 'ABSPATH' ) || exit;

/**
 * Live Site Kit figures carry the "Live · via Site Kit" badge; imported figures carry
 * "Manually imported" with their file and reporting period. The two are never combined.
 */
class GoogleScreens {

	/**
	 * Service names.
	 *
	 * @param string $service gsc|ga4.
	 * @return string
	 */
	private static function name( $service ) {
		return 'gsc' === $service ? 'Google Search Console' : 'Google Analytics 4';
	}

	/**
	 * Hidden-field POST form with a nonce.
	 *
	 * @param string               $action Action suffix.
	 * @param string               $label  Button label.
	 * @param array<string,string> $fields Hidden fields.
	 * @param string               $css    Button class.
	 * @param string               $extra  Extra trusted HTML inside the form.
	 * @return void
	 */
	public static function post_button( $action, $label, array $fields = array(), $css = 'button', $extra = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="advercio-inline-form"><input type="hidden" name="action" value="' . esc_attr( 'advercio_seo_' . $action ) . '" />';
		foreach ( $fields as $k => $v ) {
			echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '" />';
		}
		wp_nonce_field( 'advercio_seo_' . $action );
		echo $extra; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- callers pass escaped markup.
		echo '<button type="submit" class="' . esc_attr( $css ) . '">' . esc_html( $label ) . '</button></form>';
	}

	/**
	 * Number or "—" when unavailable.
	 *
	 * @param int|float|null $v        Value.
	 * @param int            $decimals Decimals.
	 * @return string
	 */
	public static function num( $v, $decimals = 0 ) {
		return null === $v ? '—' : number_format_i18n( (float) $v, $decimals );
	}

	/**
	 * Percentage or "—".
	 *
	 * @param float|null $v Ratio.
	 * @return string
	 */
	public static function pct( $v ) {
		return null === $v ? '—' : number_format_i18n( 100 * (float) $v, 1 ) . '%';
	}

	/**
	 * Duration m:ss or "—".
	 *
	 * @param float|null $v Seconds.
	 * @return string
	 */
	public static function dur( $v ) {
		return null === $v ? '—' : Ga4Report::duration( (float) $v );
	}

	/**
	 * Status label.
	 *
	 * @param string $state State.
	 * @return string
	 */
	public static function state_label( $state ) {
		$labels = array(
			Status::MISSING          => __( 'Site Kit is not installed', 'advercio-seo' ),
			Status::INACTIVE         => __( 'Site Kit is installed but not active', 'advercio-seo' ),
			Status::UNSUPPORTED      => __( 'This Site Kit version does not provide the data Advercio SEO reads', 'advercio-seo' ),
			Status::NO_ACCESS        => __( 'Your account cannot view Site Kit data', 'advercio-seo' ),
			Status::SETUP_INCOMPLETE => __( 'Site Kit setup is not finished', 'advercio-seo' ),
			Status::MODULE_INACTIVE  => __( 'Not connected in Site Kit', 'advercio-seo' ),
			Status::NOT_CONNECTED    => __( 'Active in Site Kit, but no property is connected', 'advercio-seo' ),
			Status::NEEDS_REAUTH     => __( 'Site Kit needs you to sign in to Google again', 'advercio-seo' ),
			Status::ERROR            => __( 'Site Kit status could not be read', 'advercio-seo' ),
			Status::CONNECTED        => __( 'Connected through Site Kit', 'advercio-seo' ),
		);
		return isset( $labels[ $state ] ) ? $labels[ $state ] : $state;
	}

	/**
	 * Message for a data error from Site Kit.
	 *
	 * @param \WP_Error $error Error.
	 * @return string
	 */
	public static function error_text( \WP_Error $error ) {
		$kind = SiteKit::kind( $error );
		$map  = array(
			'forbidden'     => __( 'Site Kit did not allow your account to read this data. Sign in to Site Kit, or ask a Site Kit admin to share this service with your role.', 'advercio-seo' ),
			'no_route'      => __( 'This Site Kit version does not provide this data. Update Site Kit, or use CSV import.', 'advercio-seo' ),
			'not_connected' => __( 'Site Kit has no property connected for this service.', 'advercio-seo' ),
			'reauth'        => __( 'Site Kit needs the account owner to sign in to Google again.', 'advercio-seo' ),
		);
		$text = isset( $map[ $kind ] ) ? $map[ $kind ] : __( 'Site Kit could not load this data.', 'advercio-seo' );
		$msg  = trim( wp_strip_all_tags( $error->get_error_message() ) );
		return '' !== $msg ? $text . ' (' . $msg . ')' : $text;
	}

	/**
	 * Site Kit admin URL.
	 *
	 * @param string $page   dashboard|splash|settings.
	 * @param string $anchor Anchor.
	 * @return string
	 */
	private static function sk_url( $page, $anchor = '' ) {
		return admin_url( 'admin.php?page=googlesitekit-' . $page ) . $anchor;
	}

	/**
	 * Setup guidance for a state.
	 *
	 * @param string               $service gsc|ga4.
	 * @param array<string, mixed> $status  Status.
	 * @return void
	 */
	public static function guidance( $service, array $status ) {
		$name  = self::name( $service );
		$steps = array();
		$link  = array();
		switch ( $status['state'] ) {
			case Status::MISSING:
				$steps = array(
					__( 'Install and activate “Site Kit by Google”, the official WordPress plugin from Google.', 'advercio-seo' ),
					__( 'Open Site Kit and complete its setup by signing in with the Google account that can access your Search Console property (and GA4, if you use it).', 'advercio-seo' ),
					__( 'Come back to this screen. Advercio SEO detects the connection automatically. No Google Cloud project, API key or billing account is needed.', 'advercio-seo' ),
				);
				if ( current_user_can( 'install_plugins' ) ) {
					$link = array( admin_url( 'plugin-install.php?s=google-site-kit&tab=search&type=term' ), __( 'Install Site Kit', 'advercio-seo' ) );
				}
				break;
			case Status::INACTIVE:
				$steps = array( __( 'Activate Site Kit on the Plugins screen, then complete its setup.', 'advercio-seo' ) );
				if ( current_user_can( 'activate_plugins' ) ) {
					$link = array( wp_nonce_url( admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( SiteKit::PLUGIN_FILE ) ), 'activate-plugin_' . SiteKit::PLUGIN_FILE ), __( 'Activate Site Kit', 'advercio-seo' ) );
				}
				break;
			case Status::SETUP_INCOMPLETE:
				$steps = array( __( 'Finish Site Kit’s setup: sign in with Google and verify the site.', 'advercio-seo' ) );
				$link  = array( self::sk_url( 'splash' ), __( 'Open Site Kit setup', 'advercio-seo' ) );
				break;
			case Status::NO_ACCESS:
				$steps = array(
					__( 'Sign in to Site Kit with your own Google account from the Site Kit dashboard, or', 'advercio-seo' ),
					/* translators: %s service name */
					sprintf( __( 'ask a Site Kit admin to share %s with your user role (Site Kit dashboard → Share).', 'advercio-seo' ), $name ),
				);
				$link = array( self::sk_url( 'dashboard' ), __( 'Open Site Kit', 'advercio-seo' ) );
				break;
			case Status::MODULE_INACTIVE:
				/* translators: %s service name */
				$steps = array( sprintf( __( 'In Site Kit → Settings → Connect more services, connect %s.', 'advercio-seo' ), $name ) );
				$link  = array( self::sk_url( 'settings', '#/connect-more-services' ), __( 'Open Site Kit settings', 'advercio-seo' ) );
				break;
			case Status::NOT_CONNECTED:
				/* translators: %s service name */
				$steps = array( sprintf( __( 'In Site Kit → Settings, finish setting up %s and select the property for this site.', 'advercio-seo' ), $name ) );
				$link  = array( self::sk_url( 'settings' ), __( 'Open Site Kit settings', 'advercio-seo' ) );
				break;
			case Status::NEEDS_REAUTH:
				$steps = array( __( 'Open Site Kit and sign in to Google again when prompted.', 'advercio-seo' ) );
				$link  = array( self::sk_url( 'dashboard' ), __( 'Open Site Kit', 'advercio-seo' ) );
				break;
			case Status::UNSUPPORTED:
			case Status::ERROR:
				$steps = array( __( 'Update Site Kit to its latest version. If the problem continues, use CSV import below.', 'advercio-seo' ) );
				break;
		}
		if ( ! $steps ) {
			return;
		}
		echo '<ol class="advercio-steps">';
		foreach ( $steps as $step ) {
			echo '<li>' . esc_html( $step ) . '</li>';
		}
		echo '</ol>';
		if ( $link ) {
			echo '<p><a class="button button-primary" href="' . esc_url( $link[0] ) . '">' . esc_html( $link[1] ) . '</a></p>';
		}
		echo '<p class="advercio-muted-note">' . esc_html__( 'Prefer not to use Site Kit? Import a CSV export from Google instead (see “Alternative data import”).', 'advercio-seo' ) . '</p>';
	}

	/**
	 * Status table for a service.
	 *
	 * @param string               $service gsc|ga4.
	 * @param array<string, mixed> $status  Status.
	 * @return void
	 */
	private static function status_table( $service, array $status ) {
		$env = SiteKit::environment();
		if ( $env['active'] ) {
			/* translators: %s version */
			$plugin = '' !== $env['version'] ? sprintf( __( 'Active (version %s)', 'advercio-seo' ), $env['version'] ) : __( 'Active', 'advercio-seo' );
		} else {
			$plugin = $env['installed'] ? __( 'Installed, not active', 'advercio-seo' ) : __( 'Not installed', 'advercio-seo' );
		}
		if ( '' !== $status['property'] ) {
			$property = (string) $status['property'];
		} elseif ( Status::CONNECTED === $status['state'] ) {
			$property = __( 'Selected in Site Kit (only Site Kit admins can see which one)', 'advercio-seo' );
		} else {
			$property = __( 'None', 'advercio-seo' );
		}
		if ( true === $status['authenticated'] ) {
			$access = __( 'You are signed in to Site Kit', 'advercio-seo' );
		} elseif ( false === $status['authenticated'] ) {
			$access = $status['shareable'] ? __( 'Not signed in to Site Kit; data is shown only if a Site Kit admin shared this service with your role', 'advercio-seo' ) : __( 'Not signed in to Site Kit', 'advercio-seo' );
		} else {
			$access = '—';
		}
		echo '<table class="widefat striped"><tbody>';
		echo '<tr><th>' . esc_html__( 'Site Kit plugin', 'advercio-seo' ) . '</th><td>' . esc_html( $plugin ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Connection', 'advercio-seo' ) . '</th><td>' . esc_html( self::state_label( $status['state'] ) ) . '</td></tr>';
		if ( $env['active'] ) {
			echo '<tr><th>' . esc_html__( 'Property', 'advercio-seo' ) . '</th><td>' . esc_html( $property ) . '</td></tr>';
			echo '<tr><th>' . esc_html__( 'Your access', 'advercio-seo' ) . '</th><td>' . esc_html( $access ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Integrations card for one service.
	 *
	 * @param string $service gsc|ga4.
	 * @return void
	 */
	public static function service_card( $service ) {
		$status = SiteKit::status( $service );
		$ready  = $status['can_fetch'];
		Ui::card( self::name( $service ), $ready ? 'live' : 'unavailable' );
		if ( 'gsc' === $service ) {
			echo '<p>' . esc_html__( 'Clicks, impressions, CTR and average position from Google Search, read through Site Kit by Google. No Google Cloud project or OAuth credentials are needed.', 'advercio-seo' ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'Organic Search sessions, engagement and key events from GA4, read through Site Kit by Google and shown separately from Search Console figures.', 'advercio-seo' ) . '</p>';
		}
		self::status_table( $service, $status );
		if ( $ready ) {
			$r = SiteKit::window( 28 );
			echo '<h4>' . esc_html__( 'Last 28 days', 'advercio-seo' ) . '</h4>';
			if ( 'gsc' === $service ) {
				self::gsc_summary( $r, false );
			} else {
				self::ga4_summary( $r, false );
			}
		} else {
			self::guidance( $service, $status );
		}
		Ui::card_end();
	}

	/**
	 * Search Console totals table (live).
	 *
	 * @param array{start:string, end:string, prev_start:string, prev_end:string} $r       Ranges.
	 * @param bool                                                                $compare Compare with previous period.
	 * @return bool Whether data was shown.
	 */
	public static function gsc_summary( array $r, $compare = true ) {
		$cur = SiteKit::gsc_totals( $r['start'], $r['end'] );
		if ( is_wp_error( $cur ) ) {
			echo '<p class="is-warning">' . esc_html( self::error_text( $cur ) ) . '</p>';
			return false;
		}
		$prev = $compare ? SiteKit::gsc_totals( $r['prev_start'], $r['prev_end'] ) : null;
		$prev = is_array( $prev ) ? $prev : null;
		/* translators: 1: start 2: end */
		echo '<p class="advercio-source">' . esc_html( sprintf( __( 'Live from Google Search Console via Site Kit, %1$s to %2$s (the latest days can still change). Fetched for your account and cached for up to an hour.', 'advercio-seo' ), $r['start'], $r['end'] ) ) . '</p>';
		if ( 0 === $cur['impressions'] ) {
			echo '<p>' . esc_html__( 'Search Console reported no impressions in this period. New properties can take a few days to show data.', 'advercio-seo' ) . '</p>';
			return true;
		}
		$rows = array(
			array( __( 'Clicks', 'advercio-seo' ), self::num( $cur['clicks'] ), $prev ? GscMetrics::change( $cur['clicks'], $prev['clicks'] ) : null, false ),
			array( __( 'Impressions', 'advercio-seo' ), self::num( $cur['impressions'] ), $prev ? GscMetrics::change( $cur['impressions'], $prev['impressions'] ) : null, false ),
			array( __( 'Average CTR', 'advercio-seo' ), self::pct( $cur['ctr'] ), $prev ? GscMetrics::change( $cur['ctr'], $prev['ctr'] ) : null, false ),
			array( __( 'Average position', 'advercio-seo' ), self::num( $cur['position'], 1 ), $prev ? GscMetrics::change( $cur['position'], $prev['position'] ) : null, true ),
		);
		self::metric_table( $rows, $compare );
		return true;
	}

	/**
	 * GA4 Organic Search totals table (live).
	 *
	 * @param array{start:string, end:string, prev_start:string, prev_end:string} $r       Ranges.
	 * @param bool                                                                $compare Compare with previous period.
	 * @return bool Whether data was shown.
	 */
	public static function ga4_summary( array $r, $compare = true ) {
		$cur = SiteKit::ga4_totals( $r['start'], $r['end'] );
		if ( is_wp_error( $cur ) ) {
			echo '<p class="is-warning">' . esc_html( self::error_text( $cur ) ) . '</p>';
			return false;
		}
		$prev = $compare ? SiteKit::ga4_totals( $r['prev_start'], $r['prev_end'] ) : null;
		$prev = is_array( $prev ) ? $prev : null;
		/* translators: 1: start 2: end */
		echo '<p class="advercio-source">' . esc_html( sprintf( __( 'Live from GA4 via Site Kit, channel “Organic Search” (all search engines), %1$s to %2$s. Fetched for your account and cached for up to an hour.', 'advercio-seo' ), $r['start'], $r['end'] ) ) . '</p>';
		if ( 0 === $cur['sessions'] ) {
			echo '<p>' . esc_html__( 'GA4 recorded no Organic Search sessions in this period.', 'advercio-seo' ) . '</p>';
			return true;
		}
		$chg  = static function ( $key ) use ( $cur, $prev ) {
			return $prev && null !== $cur[ $key ] && null !== $prev[ $key ] ? GscMetrics::change( $cur[ $key ], $prev[ $key ] ) : null;
		};
		$rows = array(
			array( __( 'Organic Search sessions', 'advercio-seo' ), self::num( $cur['sessions'] ), $chg( 'sessions' ), false ),
			array( __( 'Engaged sessions', 'advercio-seo' ), self::num( $cur['engaged_sessions'] ), $chg( 'engaged_sessions' ), false ),
			array( __( 'Engagement rate', 'advercio-seo' ), self::pct( $cur['engagement_rate'] ), $chg( 'engagement_rate' ), false ),
			array( __( 'Key events', 'advercio-seo' ), null === $cur['key_events'] ? __( 'Not available from this Site Kit version', 'advercio-seo' ) : self::num( $cur['key_events'] ), $chg( 'key_events' ), false ),
			array( __( 'Average session duration', 'advercio-seo' ), self::dur( $cur['avg_session_duration'] ), $chg( 'avg_session_duration' ), false ),
		);
		self::metric_table( $rows, $compare );
		return true;
	}

	/**
	 * Metric rows with optional change column.
	 *
	 * @param array<int, array{0:string, 1:string, 2:float|null, 3:bool}> $rows    Rows.
	 * @param bool                                                        $compare Show change.
	 * @return void
	 */
	private static function metric_table( array $rows, $compare ) {
		echo '<table class="widefat striped"><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr><th>' . esc_html( $row[0] ) . '</th><td>' . esc_html( $row[1] ) . '</td>';
			if ( $compare ) {
				echo '<td>' . self::change_html( $row[2], $row[3] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- change_html escapes.
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
		if ( $compare ) {
			echo '<p class="advercio-muted-note">' . esc_html__( 'Change compared with the previous period of the same length.', 'advercio-seo' ) . '</p>';
		}
	}

	/**
	 * Relative change HTML.
	 *
	 * @param float|null $change     Change.
	 * @param bool       $lower_good Lower is better.
	 * @return string Escaped HTML.
	 */
	public static function change_html( $change, $lower_good = false ) {
		if ( null === $change ) {
			return '<span class="description">—</span>';
		}
		$good = $lower_good ? $change < 0 : $change > 0;
		$cls  = abs( $change ) < 0.005 ? '' : ( $good ? 'advercio-change--good' : 'advercio-change--bad' );
		return '<span class="' . esc_attr( $cls ) . '">' . esc_html( ( $change > 0 ? '+' : '' ) . number_format_i18n( 100 * $change, 1 ) . '%' ) . '</span>';
	}

	/**
	 * Readable label for a URL or path.
	 *
	 * @param string $url URL or path.
	 * @return string Escaped HTML.
	 */
	private static function page_cell( $url ) {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$full = 0 === strpos( $url, '/' ) ? home_url( $url ) : $url;
		return '<a href="' . esc_url( $full ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( '' !== $path ? rawurldecode( $path ) : $url ) . '</a>';
	}

	/**
	 * Live sections of the Search Performance screen.
	 *
	 * @param int $days Period length.
	 * @return void
	 */
	public static function live_performance( $days ) {
		$r = SiteKit::window( $days );
		foreach ( array( 'gsc', 'ga4' ) as $service ) {
			$status = SiteKit::status( $service );
			Ui::card( self::name( $service ), $status['can_fetch'] ? 'live' : 'unavailable' );
			if ( ! $status['can_fetch'] ) {
				echo '<p>' . esc_html( self::state_label( $status['state'] ) ) . '.</p>';
				if ( current_user_can( Capabilities::MANAGE_INTEGRATIONS ) ) {
					echo '<p><a href="' . esc_url( Ui::url( 'integrations' ) ) . '">' . esc_html__( 'How to connect', 'advercio-seo' ) . ' →</a></p>';
				}
				Ui::card_end();
				continue;
			}
			if ( 'gsc' === $service ) {
				if ( self::gsc_summary( $r ) ) {
					self::gsc_table( __( 'Top pages', 'advercio-seo' ), 'page', $r );
					self::gsc_table( __( 'Top queries', 'advercio-seo' ), 'query', $r );
				}
			} elseif ( self::ga4_summary( $r ) ) {
				self::ga4_pages_table( $r );
			}
			Ui::card_end();
		}
	}

	/**
	 * Live Search Console rows table.
	 *
	 * @param string                          $title Title.
	 * @param string                          $kind  page|query.
	 * @param array{start:string, end:string} $r     Range.
	 * @return void
	 */
	private static function gsc_table( $title, $kind, array $r ) {
		$rows = SiteKit::gsc_rows( $kind, $r['start'], $r['end'], 25 );
		echo '<h4>' . esc_html( $title ) . '</h4>';
		if ( is_wp_error( $rows ) ) {
			echo '<p class="is-warning">' . esc_html( self::error_text( $rows ) ) . '</p>';
			return;
		}
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No rows for this period.', 'advercio-seo' ) . '</p>';
			return;
		}
		self::gsc_rows_table( $rows, 'page' === $kind ? __( 'Page', 'advercio-seo' ) : __( 'Query', 'advercio-seo' ), 'page' === $kind );
	}

	/**
	 * Table of Search Console rows (live or imported).
	 *
	 * @param array<int, array<string, mixed>> $rows    Rows with key|keys, clicks, impressions, ctr, position.
	 * @param string                           $heading Dimension heading.
	 * @param bool                             $is_page Link keys as pages.
	 * @return void
	 */
	public static function gsc_rows_table( array $rows, $heading, $is_page ) {
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html( $heading ) . '</th><th>' . esc_html__( 'Clicks', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Impressions', 'advercio-seo' ) . '</th><th>' . esc_html__( 'CTR', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Position', 'advercio-seo' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$key = isset( $row['key'] ) ? (string) $row['key'] : ( isset( $row['keys'][0] ) ? (string) $row['keys'][0] : '' );
			echo '<tr><td>' . ( $is_page ? self::page_cell( $key ) : esc_html( $key ) ) . '</td><td>' . esc_html( self::num( $row['clicks'] ) ) . '</td><td>' . esc_html( self::num( $row['impressions'] ) ) . '</td><td>' . esc_html( self::pct( $row['ctr'] ) ) . '</td><td>' . esc_html( self::num( $row['position'], 1 ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- page_cell escapes.
		}
		echo '</tbody></table>';
	}

	/**
	 * Live GA4 landing pages table.
	 *
	 * @param array{start:string, end:string} $r Range.
	 * @return void
	 */
	private static function ga4_pages_table( array $r ) {
		$rows = SiteKit::ga4_pages( $r['start'], $r['end'], 25 );
		echo '<h4>' . esc_html__( 'Top landing pages (Organic Search)', 'advercio-seo' ) . '</h4>';
		if ( is_wp_error( $rows ) ) {
			echo '<p class="is-warning">' . esc_html( self::error_text( $rows ) ) . '</p>';
			return;
		}
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No rows for this period.', 'advercio-seo' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Landing page', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Sessions', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Engagement rate', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Key events', 'advercio-seo' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr><td>' . self::page_cell( (string) $row['key'] ) . '</td><td>' . esc_html( self::num( $row['sessions'] ) ) . '</td><td>' . esc_html( self::pct( $row['engagement_rate'] ) ) . '</td><td>' . esc_html( self::num( $row['key_events'] ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- page_cell escapes.
		}
		echo '</tbody></table>';
	}

	/**
	 * Imported data section of the Search Performance screen.
	 *
	 * @return void
	 */
	public static function imported_performance() {
		$sets = Datasets::all();
		Ui::card( __( 'Manually imported data', 'advercio-seo' ), $sets ? 'imported' : '' );
		if ( ! $sets ) {
			echo '<p>' . esc_html__( 'No CSV exports imported. Without Site Kit you can import Search Console and GA4 exports on the Integrations screen.', 'advercio-seo' ) . '</p>';
			Ui::card_end();
			return;
		}
		$selected = isset( $_GET['dataset'] ) ? absint( $_GET['dataset'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$set      = $selected ? Datasets::get( $selected ) : null;
		$set      = $set ? $set : $sets[0];
		echo '<form method="get" class="advercio-toolbar"><input type="hidden" name="page" value="advercio-seo-performance" /><label for="advercio-dataset">' . esc_html__( 'Dataset', 'advercio-seo' ) . '</label> <select id="advercio-dataset" name="dataset">';
		foreach ( $sets as $s ) {
			echo '<option value="' . (int) $s['id'] . '" ' . selected( $set['id'], $s['id'], false ) . '>' . esc_html( self::set_label( $s ) ) . '</option>';
		}
		echo '</select> <button class="button" type="submit">' . esc_html__( 'Show', 'advercio-seo' ) . '</button></form>';
		self::dataset_view( $set );
		Ui::card_end();
	}

	/**
	 * Short dataset label.
	 *
	 * @param array<string, mixed> $set Dataset.
	 * @return string
	 */
	public static function set_label( array $set ) {
		$sources = Datasets::sources();
		$dims    = Datasets::dimensions();
		return sprintf( '%1$s · %2$s · %3$s – %4$s', isset( $sources[ $set['source'] ] ) ? $sources[ $set['source'] ] : $set['source'], isset( $dims[ $set['dimension'] ] ) ? $dims[ $set['dimension'] ] : $set['dimension'], $set['period_start'], $set['period_end'] );
	}

	/**
	 * One dataset: provenance, totals and rows.
	 *
	 * @param array<string, mixed> $set Dataset.
	 * @return void
	 */
	public static function dataset_view( array $set ) {
		$user = get_userdata( $set['imported_by'] );
		echo '<p class="advercio-source">';
		Ui::badge( 'imported' );
		/* translators: 1: dataset label 2: file name 3: date 4: user */
		echo ' ' . esc_html( sprintf( __( '%1$s. From file %2$s, imported %3$s by %4$s. Not live data.', 'advercio-seo' ), self::set_label( $set ), $set['file_name'], get_date_from_gmt( $set['imported_at'], 'Y-m-d H:i' ), $user ? $user->display_name : '—' ) ) . '</p>';
		$totals = Datasets::totals( $set['id'] );
		$rows   = Datasets::rows( $set['id'], 100 );
		if ( Datasets::is_gsc( $set['source'] ) ) {
			$note = 'date' === $set['dimension'] ? '' : ' ' . __( '(sum of exported rows; Search Console exports omit anonymised queries and rows beyond 1,000)', 'advercio-seo' );
			self::metric_table(
				array(
					array( __( 'Clicks', 'advercio-seo' ) . $note, self::num( $totals['clicks'] ), null, false ),
					array( __( 'Impressions', 'advercio-seo' ), self::num( $totals['impressions'] ), null, false ),
					array( __( 'Average CTR', 'advercio-seo' ), self::pct( $totals['ctr'] ), null, false ),
					array( __( 'Average position', 'advercio-seo' ), self::num( $totals['position'], 1 ), null, false ),
				),
				false
			);
			$dims = Datasets::dimensions();
			self::gsc_rows_table( $rows, isset( $dims[ $set['dimension'] ] ) ? $dims[ $set['dimension'] ] : $set['dimension'], 'page' === $set['dimension'] );
		} else {
			self::metric_table(
				array(
					array( 'ga4_organic' === $set['source'] ? __( 'Organic Search sessions', 'advercio-seo' ) : __( 'Sessions (all channels unless the export was filtered)', 'advercio-seo' ), self::num( $totals['sessions'] ), null, false ),
					array( __( 'Engaged sessions', 'advercio-seo' ), self::num( $totals['engaged_sessions'] ), null, false ),
					array( __( 'Engagement rate', 'advercio-seo' ), self::pct( $totals['engagement_rate'] ), null, false ),
					array( __( 'Key events', 'advercio-seo' ), self::num( $totals['key_events'] ), null, false ),
					array( __( 'Average engagement time per session', 'advercio-seo' ), self::dur( $totals['avg_engagement'] ), null, false ),
				),
				false
			);
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Row', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Sessions', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Engaged sessions', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Engagement rate', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Key events', 'advercio-seo' ) . '</th></tr></thead><tbody>';
			foreach ( $rows as $row ) {
				$cell = 'landing_page' === $set['dimension'] ? self::page_cell( $row['key'] ) : esc_html( $row['key'] );
				echo '<tr><td>' . $cell . '</td><td>' . esc_html( self::num( $row['sessions'] ) ) . '</td><td>' . esc_html( self::num( $row['engaged_sessions'] ) ) . '</td><td>' . esc_html( self::pct( $row['engagement_rate'] ) ) . '</td><td>' . esc_html( self::num( $row['key_events'] ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			}
			echo '</tbody></table>';
		}
		if ( $set['row_count'] > count( $rows ) ) {
			/* translators: 1: shown 2: total */
			echo '<p class="advercio-muted-note">' . esc_html( sprintf( __( 'Showing %1$d of %2$d rows.', 'advercio-seo' ), count( $rows ), $set['row_count'] ) ) . '</p>';
		}
	}

	/**
	 * Alternative data import card: upload, preview, history.
	 *
	 * @return void
	 */
	public static function import_card() {
		Ui::card( __( 'Alternative data import', 'advercio-seo' ), 'imported', 'advercio-import' );
		echo '<p id="advercio-import">' . esc_html__( 'No Site Kit? Export a report from Search Console or GA4 as CSV and import it here. Imported figures are labelled “Manually imported”, keep their file and reporting period, and are never combined with live data or with each other.', 'advercio-seo' ) . '</p>';
		$token   = isset( $_GET['preview'] ) ? sanitize_text_field( wp_unslash( $_GET['preview'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$preview = '' !== $token ? Datasets::preview( $token ) : null;
		if ( null !== $preview ) {
			self::preview( $token, $preview );
		} elseif ( '' !== $token ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The preview expired. Upload the file again.', 'advercio-seo' ) . '</p></div>';
		}
		if ( null === $preview ) {
			self::upload_form();
		}
		self::history();
		Ui::card_end();
	}

	/**
	 * Upload form.
	 *
	 * @return void
	 */
	private static function upload_form() {
		echo '<details class="advercio-gsc-block"><summary>' . esc_html__( 'How to export the reports', 'advercio-seo' ) . '</summary><ul class="advercio-list">';
		echo '<li>' . esc_html__( 'Search Console: Performance → Search results → choose the date range → Export → Download CSV. Import Queries.csv, Pages.csv, Dates.csv, Countries.csv or Devices.csv, one at a time, with the same date range you exported.', 'advercio-seo' ) . '</li>';
		echo '<li>' . esc_html__( 'GA4 landing pages: Reports → Engagement → Landing page → Share this report → Download File → CSV.', 'advercio-seo' ) . '</li>';
		echo '<li>' . esc_html__( 'GA4 Organic Search: Reports → Acquisition → Traffic acquisition → Download CSV (only the “Organic Search” row is imported). Or add a filter “Session default channel group = Organic Search” to the Landing page report, export it and tick the confirmation below.', 'advercio-seo' ) . '</li>';
		echo '</ul></details>';
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="advercio-form advercio-import-form"><input type="hidden" name="action" value="advercio_seo_import_upload" />';
		wp_nonce_field( 'advercio_seo_import_upload' );
		echo '<div class="advercio-field"><label for="advercio-import-type">' . esc_html__( 'Report type', 'advercio-seo' ) . '</label><select id="advercio-import-type" name="type">';
		foreach ( Datasets::sources() as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select></div>';
		echo '<div class="advercio-field"><label>' . esc_html__( 'Reporting period', 'advercio-seo' ) . '</label><input type="date" name="start" aria-label="' . esc_attr__( 'Start date', 'advercio-seo' ) . '" /> – <input type="date" name="end" aria-label="' . esc_attr__( 'End date', 'advercio-seo' ) . '" /><span class="description">' . esc_html__( 'Required for Search Console exports. GA4 exports state their own period; leave empty or enter the same dates. For daily reports, rows outside the selected range are left out.', 'advercio-seo' ) . '</span></div>';
		echo '<div class="advercio-field"><label for="advercio-import-file">' . esc_html__( 'CSV file', 'advercio-seo' ) . '</label><input id="advercio-import-file" type="file" name="csv" accept=".csv,.txt,.tsv,text/csv" required /></div>';
		echo '<div class="advercio-field"><label><input type="checkbox" name="organic_confirmed" value="1" /> ' . esc_html__( 'GA4 Organic Search only: I filtered this report to “Organic Search” in GA4 (not needed for the Traffic acquisition report).', 'advercio-seo' ) . '</label></div>';
		submit_button( __( 'Upload and preview', 'advercio-seo' ), 'secondary', 'submit', false );
		echo '</form>';
	}

	/**
	 * Preview of an uploaded file.
	 *
	 * @param string               $token   Token.
	 * @param array<string, mixed> $preview Preview.
	 * @return void
	 */
	private static function preview( $token, array $preview ) {
		$p       = $preview['parsed'];
		$sources = Datasets::sources();
		$dims    = Datasets::dimensions();
		echo '<h4>' . esc_html__( 'Preview', 'advercio-seo' ) . ' · ' . esc_html( (string) $preview['file_name'] ) . '</h4>';
		echo '<table class="widefat striped"><tbody>';
		echo '<tr><th>' . esc_html__( 'Report type', 'advercio-seo' ) . '</th><td>' . esc_html( isset( $sources[ $p['type'] ] ) ? $sources[ $p['type'] ] : $p['type'] ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Dimension', 'advercio-seo' ) . '</th><td>' . esc_html( isset( $dims[ $p['dimension'] ] ) ? $dims[ $p['dimension'] ] : '—' ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Reporting period', 'advercio-seo' ) . '</th><td>' . esc_html( '' !== $p['period']['start'] ? $p['period']['start'] . ' – ' . $p['period']['end'] : '—' ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Rows to import', 'advercio-seo' ) . '</th><td>' . esc_html( number_format_i18n( count( $p['rows'] ) ) ) . ( $p['skipped'] ? ' · ' . esc_html( sprintf( /* translators: %d rows */ __( '%d skipped (other channels, totals or outside the period)', 'advercio-seo' ), $p['skipped'] ) ) : '' ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Columns found', 'advercio-seo' ) . '</th><td>' . esc_html( implode( ', ', (array) $p['columns'] ) ) . '</td></tr>';
		echo '</tbody></table>';
		foreach ( (array) $p['warnings'] as $w ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html( $w ) . '</p></div>';
		}
		if ( $p['errors'] ) {
			echo '<div class="notice notice-error inline"><p><strong>' . esc_html__( 'This file cannot be imported:', 'advercio-seo' ) . '</strong></p><ul class="advercio-list">';
			foreach ( array_slice( (array) $p['errors'], 0, 20 ) as $e ) {
				echo '<li>' . esc_html( $e ) . '</li>';
			}
			if ( count( $p['errors'] ) > 20 ) {
				/* translators: %d errors */
				echo '<li>' . esc_html( sprintf( __( '…and %d more.', 'advercio-seo' ), count( $p['errors'] ) - 20 ) ) . '</li>';
			}
			echo '</ul></div>';
		}
		if ( $p['rows'] ) {
			echo '<div class="advercio-preview-table">';
			$sample = array_slice( $p['rows'], 0, 20 );
			if ( Datasets::is_gsc( $p['type'] ) ) {
				self::gsc_rows_table( $sample, isset( $dims[ $p['dimension'] ] ) ? $dims[ $p['dimension'] ] : '', false );
			} else {
				echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Row', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Sessions', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Engaged sessions', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Engagement rate', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Key events', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Avg. engagement time per session', 'advercio-seo' ) . '</th></tr></thead><tbody>';
				foreach ( $sample as $row ) {
					echo '<tr><td>' . esc_html( $row['key'] ) . '</td><td>' . esc_html( self::num( $row['sessions'] ) ) . '</td><td>' . esc_html( self::num( $row['engaged_sessions'] ) ) . '</td><td>' . esc_html( self::pct( $row['engagement_rate'] ) ) . '</td><td>' . esc_html( self::num( $row['key_events'] ) ) . '</td><td>' . esc_html( self::dur( $row['avg_engagement'] ) ) . '</td></tr>';
				}
				echo '</tbody></table>';
			}
			echo '</div>';
			if ( count( $p['rows'] ) > 20 ) {
				/* translators: %d rows */
				echo '<p class="advercio-muted-note">' . esc_html( sprintf( __( 'First 20 of %d rows.', 'advercio-seo' ), count( $p['rows'] ) ) ) . '</p>';
			}
		}
		echo '<div class="advercio-gsc-actions">';
		if ( ! $p['errors'] && $p['rows'] ) {
			$conflicts = Datasets::conflicts( $p['type'], $p['dimension'], $p['period']['start'], $p['period']['end'], (string) $preview['hash'] );
			$extra     = '';
			foreach ( $conflicts['same_file'] as $set ) {
				/* translators: %s dataset */
				$extra .= '<p class="is-warning"><label><input type="checkbox" name="replace[]" value="' . (int) $set['id'] . '" required /> ' . esc_html( sprintf( __( 'This exact file was already imported (%s). Replace that dataset.', 'advercio-seo' ), self::set_label( $set ) ) ) . '</label></p>';
			}
			foreach ( $conflicts['overlapping'] as $set ) {
				/* translators: %s dataset */
				$extra .= '<p><label><input type="checkbox" name="replace[]" value="' . (int) $set['id'] . '" checked /> ' . esc_html( sprintf( __( 'Overlaps an existing dataset (%s). Replace it (untick to keep both as separate datasets; they are never added together).', 'advercio-seo' ), self::set_label( $set ) ) ) . '</label></p>';
			}
			self::post_button( 'import_confirm', __( 'Import', 'advercio-seo' ), array( 'token' => $token ), 'button button-primary', $extra );
		}
		self::post_button( 'import_cancel', __( 'Cancel', 'advercio-seo' ), array( 'token' => $token ), 'button' );
		echo '</div>';
	}

	/**
	 * Import history with remove / replace.
	 *
	 * @return void
	 */
	private static function history() {
		$sets = Datasets::all();
		echo '<h4>' . esc_html__( 'Import history', 'advercio-seo' ) . '</h4>';
		if ( ! $sets ) {
			echo '<p>' . esc_html__( 'Nothing imported yet.', 'advercio-seo' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Dataset', 'advercio-seo' ) . '</th><th>' . esc_html__( 'File', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Rows', 'advercio-seo' ) . '</th><th>' . esc_html__( 'Imported', 'advercio-seo' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $sets as $set ) {
			$user = get_userdata( $set['imported_by'] );
			echo '<tr><td><a href="' . esc_url( Ui::url( 'performance', array( 'dataset' => $set['id'] ) ) ) . '">' . esc_html( self::set_label( $set ) ) . '</a></td><td>' . esc_html( $set['file_name'] ) . '</td><td>' . esc_html( number_format_i18n( $set['row_count'] ) ) . '</td><td>' . esc_html( get_date_from_gmt( $set['imported_at'], 'Y-m-d H:i' ) . ' · ' . ( $user ? $user->display_name : '—' ) ) . '</td><td>';
			self::post_button( 'import_delete', __( 'Remove', 'advercio-seo' ), array( 'id' => (string) $set['id'] ), 'button-link advercio-danger' );
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="advercio-muted-note">' . esc_html__( 'To replace a dataset, upload the new export for the same report and period: the preview offers to replace the overlapping dataset.', 'advercio-seo' ) . '</p>';
	}

	/**
	 * Direct connection card: legacy cleanup, and the disabled future option.
	 *
	 * @return void
	 */
	public static function direct_card() {
		if ( GoogleClient::is_enabled() ) {
			return; // The enabled direct connection renders its own cards.
		}
		Ui::card( __( 'Direct Google connection', 'advercio-seo' ), 'planned' );
		echo '<p>' . esc_html__( 'A one-click “Connect Google” option managed by Advercio is planned. It is switched off until Advercio’s own Google OAuth application is production-ready. You do not need to create a Google Cloud project or enter OAuth credentials.', 'advercio-seo' ) . '</p>';
		if ( GoogleClient::has_legacy() ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'This site still stores a Google connection from an earlier version (your own OAuth client). It is no longer used. Remove it to revoke its access at Google and delete the stored credentials.', 'advercio-seo' ) . '</p></div>';
			$extra = '<label><input type="checkbox" name="delete_data" value="1" /> ' . esc_html__( 'Also delete the data it synced', 'advercio-seo' ) . '</label> ';
			self::post_button( 'google_legacy_remove', __( 'Remove old connection', 'advercio-seo' ), array(), 'button advercio-danger', $extra );
		}
		Ui::card_end();
	}

	/**
	 * Overview card: live Search Console totals, else the latest imported Search Console
	 * dataset, else how to connect.
	 *
	 * @return void
	 */
	public static function overview_card() {
		if ( SiteKit::ready( 'gsc' ) ) {
			Ui::card( __( 'Search performance', 'advercio-seo' ), 'live' );
			self::gsc_summary( SiteKit::window( 28 ) );
		} else {
			$sets = Datasets::all( 'gsc' );
			if ( $sets ) {
				Ui::card( __( 'Search performance', 'advercio-seo' ), 'imported' );
				$t = Datasets::totals( $sets[0]['id'] );
				echo '<p class="advercio-source">' . esc_html( self::set_label( $sets[0] ) ) . '</p>';
				self::metric_table(
					array(
						array( __( 'Clicks', 'advercio-seo' ), self::num( $t['clicks'] ), null, false ),
						array( __( 'Impressions', 'advercio-seo' ), self::num( $t['impressions'] ), null, false ),
						array( __( 'Average CTR', 'advercio-seo' ), self::pct( $t['ctr'] ), null, false ),
						array( __( 'Average position', 'advercio-seo' ), self::num( $t['position'], 1 ), null, false ),
					),
					false
				);
			} else {
				Ui::card( __( 'Search performance', 'advercio-seo' ), 'unavailable' );
				Ui::empty_state( __( 'No Search Console data yet', 'advercio-seo' ), __( 'Connect Search Console through Site Kit by Google, or import a Search Console CSV export. Figures appear here labelled with their source and dates.', 'advercio-seo' ) );
				if ( current_user_can( Capabilities::MANAGE_INTEGRATIONS ) ) {
					echo '<p><a class="button" href="' . esc_url( Ui::url( 'integrations' ) ) . '">' . esc_html__( 'Set up Google data', 'advercio-seo' ) . '</a></p>';
				}
				Ui::card_end();
				return;
			}
		}
		if ( current_user_can( Capabilities::VIEW_REPORTS ) ) {
			echo '<p><a href="' . esc_url( Ui::url( 'performance' ) ) . '">' . esc_html__( 'Open Search Performance', 'advercio-seo' ) . ' →</a></p>';
		}
		Ui::card_end();
	}
}
