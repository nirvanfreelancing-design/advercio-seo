<?php
/**
 * Migration source contract.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Migration;

defined( 'ABSPATH' ) || exit;

/**
 * A plugin whose SEO data can be imported. Sources only read; they never change
 * or delete the other plugin's data.
 */
interface Source {

	/**
	 * Machine id, e.g. "yoast".
	 *
	 * @return string
	 */
	public function id();

	/**
	 * Human label.
	 *
	 * @return string
	 */
	public function label();

	/**
	 * Post meta keys that hold data for this source (used to find candidate posts).
	 *
	 * @return string[]
	 */
	public function post_meta_keys();

	/**
	 * Advercio field values for one post (already converted, unsanitised). Empty values are omitted.
	 *
	 * @param int $post_id Post id.
	 * @return array{values: array<string, string>, notes: string[]}
	 */
	public function post_values( $post_id );

	/**
	 * Advercio field values for all terms that have data: term_id => values.
	 *
	 * @return array<int, array<string, string>>
	 */
	public function term_values();

	/**
	 * Redirect rules in Advercio format (source, target, status_code, match_type, query_mode, note).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function redirects();
}
