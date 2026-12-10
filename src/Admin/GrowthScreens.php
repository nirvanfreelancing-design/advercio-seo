<?php
/**
 * Internal Linking and Content Growth Planner screens.
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Admin;

use Advercio\SEO\Core\Capabilities;
use Advercio\SEO\Core\Settings;
use Advercio\SEO\Links\InternalLinks;
use Advercio\SEO\Links\LinkMonitor;
use Advercio\SEO\Planner\Recommendations;
use Advercio\SEO\Planner\Tasks;
use Advercio\SEO\Intelligence\Clusters;

defined( 'ABSPATH' ) || exit;

/**
 * Renderers. Form handlers live in Admin.
 */
class GrowthScreens {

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
	 * Current page number.
	 *
	 * @return int
	 */
	private function paged() {
		return isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Linked post title.
	 *
	 * @param int    $id    Post id.
	 * @param string $title Title.
	 * @return string HTML.
	 */
	private function post_link( $id, $title = '' ) {
		$title = '' !== $title ? $title : get_the_title( $id );
		$title = '' !== $title ? $title : __( '(no title)', 'advercio-seo' );
		$edit  = get_edit_post_link( $id );
		return $edit ? '<a href="' . esc_url( $edit ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title );
	}

	// ------------------------------------------------------------------
	// Internal linking.
	// ------------------------------------------------------------------

	/**
	 * Internal Linking screen.
	 *
	 * @return void
	 */
	public function links() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$view   = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'orphans';
		$target = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		// phpcs:enable
		Ui::header( __( 'Internal Linking', 'advercio-seo' ), __( 'Built from links inside post content. Menus, widgets and theme templates are not counted. Links are only added after you approve each one.', 'advercio-seo' ) );

		if ( 'suggest' === $view && $target ) {
			$this->link_opportunities( $target );
			Ui::footer();
			return;
		}

		$state = LinkMonitor::state();
		$stats = InternalLinks::stats();
		echo '<div class="advercio-grid advercio-grid--stats">';
		Ui::stat( __( 'Published items', 'advercio-seo' ), $stats['posts'] );
		Ui::stat( __( 'Internal links', 'advercio-seo' ), $stats['internal'] );
		Ui::stat( __( 'Items with incoming links', 'advercio-seo' ), $stats['linked'] );
		Ui::stat( __( 'Orphan items', 'advercio-seo' ), $stats['orphans'], $stats['orphans'] ? 'warn' : 'good' );
		echo '</div>';

		if ( ! $state['last_full'] ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'The link index is still being built (up to 1,000 posts per hour). Counts are incomplete until it finishes.', 'advercio-seo' );
			if ( current_user_can( Capabilities::RUN_AUDITS ) ) {
				echo ' <a class="button button-small" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=advercio_seo_link_action&do=reindex&return=links' ), 'advercio_seo_link_action' ) ) . '">' . esc_html__( 'Index now', 'advercio-seo' ) . '</a>';
			}
			echo '</p></div>';
		}

		$tabs = array(
			'orphans' => __( 'Orphan items', 'advercio-seo' ),
			'linked'  => __( 'Most linked', 'advercio-seo' ),
		);
		$view = isset( $tabs[ $view ] ) ? $view : 'orphans';
		echo '<h2 class="nav-tab-wrapper">';
		foreach ( $tabs as $k => $label ) {
			echo '<a class="nav-tab ' . ( $k === $view ? 'nav-tab-active' : '' ) . '" href="' . esc_url( Ui::url( 'links', array( 'view' => $k ) ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</h2>';

		$per  = 30;
		$page = $this->paged();
		if ( 'linked' === $view ) {
			$data = InternalLinks::most_linked( $page, $per );
			Ui::card( __( 'Most linked items', 'advercio-seo' ), 'measured' );
		} else {
			$data = InternalLinks::orphans( $page, $per );
			Ui::card( __( 'Items no other item links to', 'advercio-seo' ), 'measured' );
		}
		if ( ! $data['items'] ) {
			Ui::empty_state( __( 'Nothing to show', 'advercio-seo' ), 'linked' === $view ? __( 'No internal links found yet.', 'advercio-seo' ) : __( 'Every published item has at least one incoming link.', 'advercio-seo' ) );
		} else {
			echo '<table class="widefat striped advercio-table"><thead><tr><th scope="col">' . esc_html__( 'Title', 'advercio-seo' ) . '</th><th scope="col">' . esc_html__( 'Type', 'advercio-seo' ) . '</th>';
			if ( 'linked' === $view ) {
				echo '<th scope="col">' . esc_html__( 'Incoming', 'advercio-seo' ) . '</th>';
			}
			echo '<th scope="col">' . esc_html__( 'Outgoing', 'advercio-seo' ) . '</th><th scope="col"><span class="screen-reader-text">' . esc_html__( 'Actions', 'advercio-seo' ) . '</span></th></tr></thead><tbody>';
			foreach ( $data['items'] as $row ) {
				echo '<tr><td>' . wp_kses_post( $this->post_link( (int) $row['id'], (string) $row['title'] ) ) . '</td><td>' . esc_html( (string) $row['type'] ) . '</td>';
				if ( 'linked' === $view ) {
					echo '<td>' . (int) $row['incoming'] . '</td>';
				}
				echo '<td>' . (int) $row['outgoing'] . '</td><td><a href="' . esc_url(
					Ui::url(
						'links',
						array(
							'view' => 'suggest',
							'post' => (int) $row['id'],
						)
					)
				) . '">' . esc_html__( 'Find link opportunities', 'advercio-seo' ) . '</a></td></tr>';
			}
			echo '</tbody></table>';
			Ui::pagination( $data['total'], $per, $page );
		}
		Ui::card_end();
	}

	/**
	 * Link opportunities for one target.
	 *
	 * @param int $target_id Target post id.
	 * @return void
	 */
	private function link_opportunities( $target_id ) {
		$target = get_post( $target_id );
		echo '<p><a href="' . esc_url( Ui::url( 'links' ) ) . '">&larr; ' . esc_html__( 'Back to Internal Linking', 'advercio-seo' ) . '</a></p>';
		if ( ! $target || 'publish' !== $target->post_status ) {
			Ui::empty_state( __( 'Not available', 'advercio-seo' ), __( 'That item is not published.', 'advercio-seo' ) );
			return;
		}
		$counts = InternalLinks::counts( $target->ID );
		/* translators: %s post title */
		Ui::card( sprintf( __( 'Link opportunities for "%s"', 'advercio-seo' ), wp_strip_all_tags( get_the_title( $target ) ) ), 'rule' );
		/* translators: 1: incoming links, 2: outgoing links */
		echo '<p>' . esc_html( sprintf( __( 'Incoming internal links: %1$d · Outgoing: %2$d', 'advercio-seo' ), $counts['incoming'], $counts['outgoing'] ) ) . '</p>';
		$phrases = InternalLinks::phrases( $target );
		if ( ! $phrases ) {
			Ui::empty_state( __( 'No phrases to look for', 'advercio-seo' ), __( 'Give the item a focus keyword or related keywords, or a shorter title, then try again.', 'advercio-seo' ) );
			Ui::card_end();
			return;
		}
		/* translators: %s comma-separated phrases */
		echo '<p class="description">' . esc_html( sprintf( __( 'Looking for these phrases in other published items: %s. Headings, existing links, captions and code are never linked.', 'advercio-seo' ), implode( ', ', $phrases ) ) ) . '</p>';
		$items = InternalLinks::opportunities( $target->ID );
		if ( ! $items ) {
			Ui::empty_state( __( 'No opportunities found', 'advercio-seo' ), __( 'No other published item mentions these phrases in linkable text.', 'advercio-seo' ) );
		} else {
			echo '<table class="widefat striped advercio-table"><thead><tr><th scope="col">' . esc_html__( 'Add the link in', 'advercio-seo' ) . '</th><th scope="col">' . esc_html__( 'Where (anchor in brackets)', 'advercio-seo' ) . '</th><th scope="col"><span class="screen-reader-text">' . esc_html__( 'Actions', 'advercio-seo' ) . '</span></th></tr></thead><tbody>';
			foreach ( $items as $item ) {
				$context = esc_html( $item['context'] );
				$context = str_replace( array( '[[', ']]' ), array( '<mark>', '</mark>' ), $context );
				echo '<tr><td>' . wp_kses_post( $this->post_link( $item['source'] ) ) . '</td><td>' . wp_kses( $context, array( 'mark' => array() ) ) . '</td><td>';
				if ( current_user_can( 'edit_post', $item['source'] ) ) {
					echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
					echo '<input type="hidden" name="action" value="advercio_seo_link_insert" /><input type="hidden" name="source" value="' . (int) $item['source'] . '" /><input type="hidden" name="target" value="' . (int) $target->ID . '" /><input type="hidden" name="phrase" value="' . esc_attr( $item['phrase'] ) . '" />';
					wp_nonce_field( 'advercio_seo_link_insert' );
					echo '<button type="submit" class="button button-small">' . esc_html__( 'Add link', 'advercio-seo' ) . '</button></form>';
				} else {
					echo '<span class="description">' . esc_html__( 'You cannot edit this item', 'advercio-seo' ) . '</span>';
				}
				echo '</td></tr>';
			}
			echo '</tbody></table><p class="description">' . esc_html__( 'Add link wraps the highlighted words in a link and saves the item. WordPress keeps a revision, so you can undo it from the item\'s revision history.', 'advercio-seo' ) . '</p>';
		}
		Ui::card_end();

		Ui::card( __( 'Related items this one could link to', 'advercio-seo' ), 'rule' );
		$related = InternalLinks::related( $target->ID );
		if ( ! $related ) {
			Ui::empty_state( __( 'No related items found', 'advercio-seo' ), __( 'Related items share categories, tags or keywords and are not linked yet.', 'advercio-seo' ) );
		} else {
			echo '<ul class="advercio-list">';
			foreach ( $related as $r ) {
				echo '<li>' . wp_kses_post( $this->post_link( $r['id'] ) ) . ' <code>' . esc_html( (string) get_permalink( $r['id'] ) ) . '</code></li>';
			}
			echo '</ul><p class="description">' . esc_html__( 'Open the item in the editor and link these where they fit the text.', 'advercio-seo' ) . '</p>';
		}
		Ui::card_end();
	}

	// ------------------------------------------------------------------
	// Planner.
	// ------------------------------------------------------------------

	/**
	 * Content Growth Planner screen.
	 *
	 * @return void
	 */
	public function planner() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'plan';
		Ui::header( __( 'Content Growth Planner', 'advercio-seo' ), __( 'Plan updates and new content. Tasks never change content by themselves.', 'advercio-seo' ) );
		$tabs = array(
			'plan'      => __( 'Plan', 'advercio-seo' ),
			'recommend' => __( 'Recommendations', 'advercio-seo' ),
			'clusters'  => __( 'Topic clusters', 'advercio-seo' ),
			'done'      => __( 'Completed', 'advercio-seo' ),
		);
		$view = isset( $tabs[ $view ] ) ? $view : 'plan';
		echo '<h2 class="nav-tab-wrapper">';
		foreach ( $tabs as $k => $label ) {
			echo '<a class="nav-tab ' . ( $k === $view ? 'nav-tab-active' : '' ) . '" href="' . esc_url( Ui::url( 'planner', array( 'view' => $k ) ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</h2>';
		if ( 'recommend' === $view ) {
			$this->recommendations();
		} elseif ( 'clusters' === $view ) {
			$this->clusters();
		} else {
			$this->plan( 'done' === $view );
		}
		Ui::footer();
	}

	/**
	 * Task calendar and the new-task form.
	 *
	 * @param bool $done Show completed tasks.
	 * @return void
	 */
	private function plan( $done ) {
		$tasks = Tasks::query( array( 'status' => $done ? 'done' : 'active' ) );
		$users = Tasks::assignable_users();
		$types = Tasks::types();
		if ( ! $done && current_user_can( Capabilities::EDIT_META ) ) {
			Ui::card( __( 'New task', 'advercio-seo' ), 'user' );
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="advercio-task-form"><input type="hidden" name="action" value="advercio_seo_task_save" />';
			wp_nonce_field( 'advercio_seo_task_save' );
			echo '<p><label for="advercio-task-title">' . esc_html__( 'Title', 'advercio-seo' ) . '</label><br><input type="text" class="regular-text" id="advercio-task-title" name="task[title]" required /></p>';
			echo '<p><label for="advercio-task-type">' . esc_html__( 'Type', 'advercio-seo' ) . '</label><br><select id="advercio-task-type" name="task[type]">';
			foreach ( $types as $k => $label ) {
				echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $label ) . '</option>';
			}
			echo '</select></p>';
			echo '<p><label for="advercio-task-post">' . esc_html__( 'About post ID (optional)', 'advercio-seo' ) . '</label><br><input type="number" min="0" id="advercio-task-post" name="task[post_id]" /></p>';
			echo '<p><label for="advercio-task-assignee">' . esc_html__( 'Assign to', 'advercio-seo' ) . '</label><br><select id="advercio-task-assignee" name="task[assignee]"><option value="0">' . esc_html__( 'Unassigned', 'advercio-seo' ) . '</option>';
			foreach ( $users as $id => $name ) {
				echo '<option value="' . (int) $id . '">' . esc_html( $name ) . '</option>';
			}
			echo '</select></p>';
			echo '<p><label for="advercio-task-due">' . esc_html__( 'Due date', 'advercio-seo' ) . '</label><br><input type="date" id="advercio-task-due" name="task[due_date]" /></p>';
			echo '<p><label for="advercio-task-note">' . esc_html__( 'Note', 'advercio-seo' ) . '</label><br><textarea class="large-text" rows="2" id="advercio-task-note" name="task[note]"></textarea></p>';
			submit_button( __( 'Add task', 'advercio-seo' ), 'secondary', 'submit', false );
			echo '</form>';
			Ui::card_end();
		}

		Ui::card( $done ? __( 'Completed tasks', 'advercio-seo' ) : __( 'Content calendar', 'advercio-seo' ), 'user' );
		if ( ! $tasks ) {
			Ui::empty_state( __( 'No tasks', 'advercio-seo' ), $done ? __( 'Completed tasks appear here.', 'advercio-seo' ) : __( 'Add a task above or plan one from the Recommendations tab.', 'advercio-seo' ) );
			Ui::card_end();
			return;
		}
		$groups = $done ? array( 'all' => $tasks ) : Tasks::by_week( $tasks, current_time( 'Y-m-d' ) );
		foreach ( $groups as $key => $group ) {
			if ( 'all' !== $key ) {
				if ( 'overdue' === $key ) {
					$label = __( 'Overdue', 'advercio-seo' );
				} elseif ( 'unscheduled' === $key ) {
					$label = __( 'No due date', 'advercio-seo' );
				} else {
					/* translators: %s week start date */
					$label = sprintf( __( 'Week of %s', 'advercio-seo' ), mysql2date( get_option( 'date_format' ), $key ) );
				}
				echo '<h3>' . esc_html( $label ) . '</h3>';
			}
			echo '<table class="widefat striped advercio-table"><thead><tr><th scope="col">' . esc_html__( 'Task', 'advercio-seo' ) . '</th><th scope="col">' . esc_html__( 'Type', 'advercio-seo' ) . '</th><th scope="col">' . esc_html__( 'Assignee', 'advercio-seo' ) . '</th><th scope="col">' . esc_html__( 'Due', 'advercio-seo' ) . '</th><th scope="col">' . esc_html__( 'Status', 'advercio-seo' ) . '</th></tr></thead><tbody>';
			foreach ( $group as $task ) {
				$assignee = (int) $task['assignee'] ? get_userdata( (int) $task['assignee'] ) : null;
				echo '<tr><td><strong>' . esc_html( $task['title'] ) . '</strong>';
				if ( (int) $task['post_id'] ) {
					echo '<br>' . wp_kses_post( $this->post_link( (int) $task['post_id'] ) );
				}
				if ( '' !== (string) $task['note'] ) {
					echo '<br><span class="description">' . esc_html( (string) $task['note'] ) . '</span>';
				}
				echo '</td><td>' . esc_html( isset( $types[ $task['type'] ] ) ? $types[ $task['type'] ] : $task['type'] ) . '</td><td>' . esc_html( $assignee ? $assignee->display_name : __( 'Unassigned', 'advercio-seo' ) ) . '</td><td>' . esc_html( $task['due_date'] ? mysql2date( get_option( 'date_format' ), $task['due_date'] ) : '—' ) . '</td><td>';
				if ( Tasks::can_update( $task ) ) {
					echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="advercio-inline-form"><input type="hidden" name="action" value="advercio_seo_task_status" /><input type="hidden" name="task" value="' . (int) $task['id'] . '" />';
					wp_nonce_field( 'advercio_seo_task_status' );
					echo '<label class="screen-reader-text" for="advercio-task-status-' . (int) $task['id'] . '">' . esc_html__( 'Status', 'advercio-seo' ) . '</label><select id="advercio-task-status-' . (int) $task['id'] . '" name="status">';
					foreach ( array(
						'open'        => __( 'Open', 'advercio-seo' ),
						'in_progress' => __( 'In progress', 'advercio-seo' ),
						'done'        => __( 'Done', 'advercio-seo' ),
						'delete'      => __( 'Delete', 'advercio-seo' ),
					) as $k => $label ) {
						if ( 'delete' === $k && ! current_user_can( Capabilities::EDIT_META ) ) {
							continue;
						}
						echo '<option value="' . esc_attr( $k ) . '" ' . selected( $task['status'], $k, false ) . '>' . esc_html( $label ) . '</option>';
					}
					echo '</select> <button type="submit" class="button button-small">' . esc_html__( 'Update', 'advercio-seo' ) . '</button></form>';
				} else {
					echo esc_html( $task['status'] );
				}
				echo '</td></tr>';
			}
			echo '</tbody></table>';
		}
		Ui::card_end();
	}

	/**
	 * Recommendations list with "Add to plan".
	 *
	 * @return void
	 */
	private function recommendations() {
		$items   = Recommendations::build();
		$planned = Tasks::planned_keys();
		$types   = Tasks::types();
		Ui::card( __( 'Recommended updates', 'advercio-seo' ), 'rule' );
		echo '<p class="description">' . esc_html__( 'From your site data: overlapping focus keywords, orphan items, missing descriptions and content not updated for a year. No traffic is estimated.', 'advercio-seo' ) . '</p>';
		if ( ! $items ) {
			Ui::empty_state( __( 'No recommendations', 'advercio-seo' ), __( 'Nothing needs attention right now.', 'advercio-seo' ) );
			Ui::card_end();
			return;
		}
		echo '<table class="widefat striped advercio-table"><thead><tr><th scope="col">' . esc_html__( 'Item', 'advercio-seo' ) . '</th><th scope="col">' . esc_html__( 'Recommendation', 'advercio-seo' ) . '</th><th scope="col">' . esc_html__( 'Why', 'advercio-seo' ) . '</th><th scope="col"><span class="screen-reader-text">' . esc_html__( 'Actions', 'advercio-seo' ) . '</span></th></tr></thead><tbody>';
		foreach ( $items as $item ) {
			$key = $item['type'] . ':' . $item['post_id'];
			echo '<tr><td>' . wp_kses_post( $this->post_link( $item['post_id'] ) ) . '</td><td>' . esc_html( $types[ $item['type'] ] ) . '</td><td>' . esc_html( $item['reason'] ) . '</td><td>';
			if ( isset( $planned[ $key ] ) ) {
				echo '<span class="advercio-pill">' . esc_html__( 'Planned', 'advercio-seo' ) . '</span>';
			} elseif ( current_user_can( Capabilities::EDIT_META ) ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="advercio_seo_task_save" /><input type="hidden" name="task[type]" value="' . esc_attr( $item['type'] ) . '" /><input type="hidden" name="task[post_id]" value="' . (int) $item['post_id'] . '" /><input type="hidden" name="task[note]" value="' . esc_attr( $item['reason'] ) . '" /><input type="hidden" name="return_view" value="recommend" />';
				wp_nonce_field( 'advercio_seo_task_save' );
				echo '<button type="submit" class="button button-small">' . esc_html__( 'Add to plan', 'advercio-seo' ) . '</button></form>';
			}
			if ( 'links' === $item['type'] ) {
				echo ' <a href="' . esc_url(
					Ui::url(
						'links',
						array(
							'view' => 'suggest',
							'post' => $item['post_id'],
						)
					)
				) . '">' . esc_html__( 'Find link opportunities', 'advercio-seo' ) . '</a>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		Ui::card_end();
	}

	/**
	 * Topic clusters.
	 *
	 * @return void
	 */
	private function clusters() {
		$clusters = Clusters::for_site();
		Ui::card( __( 'Topic clusters', 'advercio-seo' ), 'rule' );
		echo '<p class="description">' . esc_html__( 'Published items grouped by shared focus keywords, keyword words and tags. The pillar is the item with the most incoming internal links in the cluster. Clusters without links between their items are worth connecting.', 'advercio-seo' ) . '</p>';
		if ( ! $clusters ) {
			Ui::empty_state( __( 'No clusters yet', 'advercio-seo' ), __( 'Clusters appear when at least two published items share keywords or tags. Set focus keywords in the editor to improve them.', 'advercio-seo' ) );
			Ui::card_end();
			return;
		}
		foreach ( $clusters as $cluster ) {
			/* translators: 1: cluster label, 2: number of items */
			echo '<h3>' . esc_html( sprintf( __( '%1$s (%2$d items)', 'advercio-seo' ), $cluster['label'], count( $cluster['posts'] ) ) ) . '</h3>';
			/* translators: %d internal links between items of the cluster */
			echo '<p class="description">' . esc_html( sprintf( _n( '%d internal link between these items.', '%d internal links between these items.', $cluster['links'], 'advercio-seo' ), $cluster['links'] ) ) . '</p><ul class="advercio-list">';
			foreach ( $cluster['posts'] as $id ) {
				echo '<li>' . wp_kses_post( $this->post_link( $id ) ) . ( $id === $cluster['pillar'] ? ' <span class="advercio-pill">' . esc_html__( 'Pillar', 'advercio-seo' ) . '</span>' : '' ) . '</li>';
			}
			echo '</ul>';
		}
		Ui::card_end();
	}
}
