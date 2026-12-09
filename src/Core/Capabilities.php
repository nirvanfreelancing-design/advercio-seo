<?php
/**
 * Capabilities and the optional SEO Manager role.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Declares plugin capabilities. All checks are enforced server-side.
 */
class Capabilities extends AbstractModule {

	const MANAGE_SETTINGS     = 'advercio_seo_manage_settings';
	const EDIT_META           = 'advercio_seo_edit_meta';
	const VIEW_REPORTS        = 'advercio_seo_view_reports';
	const RUN_AUDITS          = 'advercio_seo_run_audits';
	const MANAGE_REDIRECTS    = 'advercio_seo_manage_redirects';
	const MANAGE_INTEGRATIONS = 'advercio_seo_manage_integrations';
	const APPROVE_CHANGES     = 'advercio_seo_approve_changes';

	const ROLE = 'advercio_seo_manager';

	/**
	 * Module id.
	 *
	 * @return string
	 */
	public function id() {
		return 'capabilities';
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		// Anyone with manage_options (incl. multisite super admins) holds every plugin capability.
		add_filter( 'user_has_cap', array( $this, 'grant_admins' ), 10, 1 );
	}

	/**
	 * All capabilities.
	 *
	 * @return string[]
	 */
	public static function all() {
		return array(
			self::MANAGE_SETTINGS,
			self::EDIT_META,
			self::VIEW_REPORTS,
			self::RUN_AUDITS,
			self::MANAGE_REDIRECTS,
			self::MANAGE_INTEGRATIONS,
			self::APPROVE_CHANGES,
		);
	}

	/**
	 * Default role => caps map.
	 *
	 * @return array<string, string[]>
	 */
	public static function role_map() {
		return array(
			'administrator' => self::all(),
			'editor'        => array( self::EDIT_META, self::VIEW_REPORTS ),
			self::ROLE      => array( self::EDIT_META, self::VIEW_REPORTS, self::RUN_AUDITS, self::MANAGE_REDIRECTS, self::APPROVE_CHANGES ),
		);
	}

	/**
	 * Grant all plugin caps to manage_options holders.
	 *
	 * @param array<string, bool> $allcaps Caps.
	 * @return array<string, bool>
	 */
	public function grant_admins( $allcaps ) {
		if ( ! empty( $allcaps['manage_options'] ) ) {
			foreach ( self::all() as $cap ) {
				$allcaps[ $cap ] = true;
			}
		}
		return $allcaps;
	}

	/**
	 * Install role and capabilities (activation / upgrade).
	 *
	 * @return void
	 */
	public static function install() {
		if ( ! get_role( self::ROLE ) ) {
			add_role(
				self::ROLE,
				'SEO Manager', // Role names are translated on display by translate_user_role().
				array(
					'read'                 => true,
					'edit_posts'           => true,
					'edit_others_posts'    => true,
					'edit_published_posts' => true,
					'edit_pages'           => true,
					'edit_others_pages'    => true,
					'edit_published_pages' => true,
					'upload_files'         => true,
				)
			);
		}
		foreach ( self::role_map() as $role_name => $caps ) {
			$role = get_role( $role_name );
			if ( ! $role ) {
				continue;
			}
			foreach ( $caps as $cap ) {
				$role->add_cap( $cap );
			}
		}
	}

	/**
	 * Remove role and caps (uninstall only).
	 *
	 * @return void
	 */
	public static function uninstall() {
		foreach ( array_keys( self::role_map() ) as $role_name ) {
			$role = get_role( $role_name );
			if ( ! $role ) {
				continue;
			}
			foreach ( self::all() as $cap ) {
				$role->remove_cap( $cap );
			}
		}
		remove_role( self::ROLE );
	}

	/**
	 * Can the current user edit SEO data for a post?
	 *
	 * @param int $post_id Post id.
	 * @return bool
	 */
	public static function can_edit_post_seo( $post_id ) {
		return current_user_can( self::EDIT_META ) && current_user_can( 'edit_post', (int) $post_id );
	}
}
