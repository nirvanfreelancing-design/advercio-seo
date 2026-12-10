<?php
/**
 * Admin UI helpers (escaped renderers).
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Admin;

use Advercio\SEO\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Small, escaped building blocks shared by admin screens.
 */
class Ui {

	/**
	 * Page header.
	 *
	 * @param string $title    Title.
	 * @param string $subtitle Subtitle.
	 * @return void
	 */
	public static function header( $title, $subtitle = '' ) {
		echo '<div class="wrap advercio-wrap"><header class="advercio-header"><div class="advercio-brand"><span class="advercio-logo" aria-hidden="true">A</span><div><h1>' . esc_html( $title ) . '</h1>';
		if ( '' !== $subtitle ) {
			echo '<p class="advercio-subtitle">' . esc_html( $subtitle ) . '</p>';
		}
		echo '</div></div><span class="advercio-version">v' . esc_html( ADVERCIO_SEO_VERSION ) . '</span></header>';
		self::notices();
	}

	/**
	 * Footer.
	 *
	 * @return void
	 */
	public static function footer() {
		echo '</div>';
	}

	/**
	 * Flash notices from redirect query args.
	 *
	 * @return void
	 */
	private static function notices() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		if ( isset( $_GET['advercio_notice'] ) ) {
			$key = get_current_user_id() . '_' . sanitize_key( wp_unslash( $_GET['advercio_notice'] ) );
			$msg = get_transient( 'advercio_seo_notice_' . $key );
			if ( is_array( $msg ) ) {
				delete_transient( 'advercio_seo_notice_' . $key );
				printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $msg['type'] ), esc_html( $msg['text'] ) );
			}
		}
		// phpcs:enable
	}

	/**
	 * Queue a notice and return the query arg value.
	 *
	 * @param string $text Text.
	 * @param string $type success|error|warning|info.
	 * @return string
	 */
	public static function flash( $text, $type = 'success' ) {
		$id = wp_generate_password( 8, false );
		set_transient(
			'advercio_seo_notice_' . get_current_user_id() . '_' . strtolower( $id ),
			array(
				'text' => $text,
				'type' => $type,
			),
			120
		);
		return strtolower( $id );
	}

	/**
	 * Card open.
	 *
	 * @param string $title Title.
	 * @param string $badge Optional source badge.
	 * @param string $css_class Extra class.
	 * @return void
	 */
	public static function card( $title, $badge = '', $css_class = '' ) {
		echo '<section class="advercio-card ' . esc_attr( $css_class ) . '"><header class="advercio-card__head"><h2>' . esc_html( $title ) . '</h2>';
		if ( '' !== $badge ) {
			self::badge( $badge );
		}
		echo '</header><div class="advercio-card__body">';
	}

	/**
	 * Card close.
	 *
	 * @return void
	 */
	public static function card_end() {
		echo '</div></section>';
	}

	/**
	 * Data-source badge: measured | rule | ai | user | unavailable | planned.
	 *
	 * @param string $kind Kind.
	 * @return void
	 */
	public static function badge( $kind ) {
		$labels = array(
			'measured'    => __( 'Measured', 'advercio-seo' ),
			'rule'        => __( 'Rule-based', 'advercio-seo' ),
			'ai'          => __( 'AI-generated', 'advercio-seo' ),
			'user'        => __( 'User-provided', 'advercio-seo' ),
			'unavailable' => __( 'Not connected', 'advercio-seo' ),
			'planned'     => __( 'Planned', 'advercio-seo' ),
			'google-doc'  => __( 'Google documentation', 'advercio-seo' ),
			'best-practice' => __( 'Best practice', 'advercio-seo' ),
			'live'        => __( 'Live · via Site Kit', 'advercio-seo' ),
			'imported'    => __( 'Manually imported', 'advercio-seo' ),
			'warning'     => __( 'Needs attention', 'advercio-seo' ),
		);
		$label = isset( $labels[ $kind ] ) ? $labels[ $kind ] : $kind;
		echo '<span class="advercio-badge advercio-badge--' . esc_attr( $kind ) . '">' . esc_html( $label ) . '</span>';
	}

	/**
	 * Stat tile.
	 *
	 * @param string     $label Label.
	 * @param int|string $value Value.
	 * @param string     $tone  neutral|good|warn|bad.
	 * @param string     $link  Optional link.
	 * @return void
	 */
	public static function stat( $label, $value, $tone = 'neutral', $link = '' ) {
		echo '<div class="advercio-stat advercio-stat--' . esc_attr( $tone ) . '">';
		echo '<span class="advercio-stat__value">' . esc_html( (string) $value ) . '</span>';
		echo '<span class="advercio-stat__label">' . esc_html( $label ) . '</span>';
		if ( '' !== $link ) {
			echo '<a class="advercio-stat__link" href="' . esc_url( $link ) . '">' . esc_html__( 'View', 'advercio-seo' ) . ' →</a>';
		}
		echo '</div>';
	}

	/**
	 * Section heading between cards.
	 *
	 * @param string $title Title.
	 * @return void
	 */
	public static function section_title( $title ) {
		echo '<h2 class="advercio-section-title">' . esc_html( $title ) . '</h2>';
	}

	/**
	 * Empty state.
	 *
	 * @param string $title Title.
	 * @param string $text  Text.
	 * @return void
	 */
	public static function empty_state( $title, $text ) {
		echo '<div class="advercio-empty"><strong>' . esc_html( $title ) . '</strong><p>' . esc_html( $text ) . '</p></div>';
	}

	/**
	 * Settings form open.
	 *
	 * @param string   $tab    Return tab/page slug.
	 * @param string[] $fields Field keys present in this form.
	 * @return void
	 */
	public static function settings_form( $tab, array $fields ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="advercio-form">';
		echo '<input type="hidden" name="action" value="advercio_seo_save_settings" />';
		echo '<input type="hidden" name="return" value="' . esc_attr( $tab ) . '" />';
		foreach ( $fields as $f ) {
			echo '<input type="hidden" name="settings[__present][]" value="' . esc_attr( $f ) . '" />';
		}
		wp_nonce_field( 'advercio_seo_save_settings' );
	}

	/**
	 * Settings form close.
	 *
	 * @return void
	 */
	public static function settings_form_end() {
		submit_button( __( 'Save changes', 'advercio-seo' ) );
		echo '</form>';
	}

	/**
	 * Render a settings field row.
	 *
	 * @param Settings                 $settings Settings.
	 * @param string                   $key      Key.
	 * @param string                   $label    Label.
	 * @param string                   $help     Help text.
	 * @param array<int|string,string> $options Options for select/multi.
	 * @return void
	 */
	public static function field( Settings $settings, $key, $label, $help = '', array $options = array() ) {
		$schema = Settings::schema();
		$type   = isset( $schema[ $key ] ) ? $schema[ $key ][0] : 'text';
		$value  = $settings->get( $key );
		$name   = 'settings[' . $key . ']';
		$id     = 'advercio-' . $key;

		echo '<div class="advercio-field">';
		if ( 'bool' === $type ) {
			echo '<label class="advercio-toggle" for="' . esc_attr( $id ) . '"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1" ' . checked( (bool) $value, true, false ) . ' /> <span>' . esc_html( $label ) . '</span></label>';
		} else {
			echo '<label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
			if ( 0 === strpos( $type, 'choice:' ) ) {
				$choices = $options ? $options : array_combine( explode( '|', substr( $type, 7 ) ), explode( '|', substr( $type, 7 ) ) );
				echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
				foreach ( (array) $choices as $v => $l ) {
					echo '<option value="' . esc_attr( (string) $v ) . '" ' . selected( (string) $value, (string) $v, false ) . '>' . esc_html( (string) $l ) . '</option>';
				}
				echo '</select>';
			} elseif ( 'list' === $type ) {
				echo '<fieldset id="' . esc_attr( $id ) . '" class="advercio-checklist">';
				foreach ( $options as $v => $l ) {
					echo '<label><input type="checkbox" name="' . esc_attr( $name ) . '[]" value="' . esc_attr( (string) $v ) . '" ' . checked( in_array( (string) $v, (array) $value, true ), true, false ) . ' /> ' . esc_html( (string) $l ) . '</label>';
				}
				echo '</fieldset>';
			} elseif ( 'textarea' === $type ) {
				echo '<textarea id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" rows="4" class="large-text">' . esc_textarea( (string) $value ) . '</textarea>';
			} elseif ( 'int' === $type ) {
				echo '<input type="number" min="0" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '" class="small-text" />';
			} else {
				echo '<input type="' . ( 'url' === $type ? 'url' : 'text' ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '" class="regular-text" />';
			}
		}
		if ( '' !== $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Simple pagination.
	 *
	 * @param int $total    Total items.
	 * @param int $per_page Per page.
	 * @param int $current  Current page.
	 * @return void
	 */
	public static function pagination( $total, $per_page, $current ) {
		$pages = (int) ceil( $total / max( 1, $per_page ) );
		if ( $pages < 2 ) {
			return;
		}
		$links = paginate_links(
			array(
				'base'    => add_query_arg( 'paged', '%#%' ),
				'format'  => '',
				'current' => $current,
				'total'   => $pages,
			)
		);
		echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( (string) $links ) . '</div></div>';
	}

	/**
	 * Admin URL for a plugin page.
	 *
	 * @param string               $slug Page slug suffix.
	 * @param array<string, mixed> $args Extra args.
	 * @return string
	 */
	public static function url( $slug, array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => 'advercio-seo' . ( '' !== $slug ? '-' . $slug : '' ) ), $args ), admin_url( 'admin.php' ) );
	}
}
