<?php
/**
 * Post editor SEO meta box (works in classic and block editors).
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Admin;

use Advercio\SEO\Ai\Assistant;
use Advercio\SEO\Analysis\Text;
use Advercio\SEO\Core\AbstractModule;
use Advercio\SEO\Intelligence\Entities;
use Advercio\SEO\Intelligence\Intent;
use Advercio\SEO\Links\InternalLinks;
use Advercio\SEO\Core\Capabilities;
use Advercio\SEO\Meta\Meta;
use Advercio\SEO\Newsroom\Newsroom;

defined( 'ABSPATH' ) || exit;

/**
 * Meta box with tabs: SEO, Social, Advanced, Newsroom, Search (when Google data is available).
 */
class MetaBox extends AbstractModule {

	const NONCE = 'advercio_seo_metabox';

	/**
	 * Module id.
	 *
	 * @return string
	 */
	public function id() {
		return 'metabox';
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'add_meta_boxes', array( $this, 'add' ) );
		add_action( 'save_post', array( $this, 'save' ), 10, 2 );
	}

	/**
	 * Add meta box.
	 *
	 * @param string $post_type Post type.
	 * @return void
	 */
	public function add( $post_type ) {
		if ( ! in_array( $post_type, Meta::post_types(), true ) || ! current_user_can( Capabilities::EDIT_META ) ) {
			return;
		}
		add_meta_box( 'advercio-seo', __( 'Advercio SEO', 'advercio-seo' ), array( $this, 'render' ), $post_type, 'normal', 'high' );
	}

	/**
	 * Render.
	 *
	 * @param \WP_Post $post Post.
	 * @return void
	 */
	public function render( $post ) {
		wp_nonce_field( self::NONCE, '_advercio_seo_nonce' );
		$v = array();
		foreach ( array_keys( Meta::post_fields() ) as $f ) {
			$v[ $f ] = Meta::post( $post->ID, $f );
		}
		$is_news = ( new Newsroom( $this->settings ) )->is_news_type( $post->post_type );
		$tabs    = array(
			'seo'      => __( 'SEO', 'advercio-seo' ),
			'social'   => __( 'Social', 'advercio-seo' ),
			'advanced' => __( 'Advanced', 'advercio-seo' ),
		);
		if ( $is_news ) {
			$tabs['news'] = __( 'Newsroom', 'advercio-seo' );
		}
		$show_insights = 'auto-draft' !== $post->post_status;
		if ( $show_insights ) {
			$tabs['insights'] = __( 'Insights', 'advercio-seo' );
		}
		$show_search = 'publish' === $post->post_status && current_user_can( Capabilities::VIEW_REPORTS ) && SearchPanel::available();
		if ( $show_search ) {
			$tabs['search'] = __( 'Search', 'advercio-seo' );
		}
		echo '<div class="advercio-metabox" data-post-id="' . (int) $post->ID . '" data-slug="' . esc_attr( $post->post_name ) . '" data-permalink="' . esc_url( (string) get_permalink( $post ) ) . '">';
		echo '<nav class="advercio-tabs" role="tablist">';
		$first = true;
		foreach ( $tabs as $k => $label ) {
			echo '<button type="button" role="tab" class="advercio-tab' . ( $first ? ' is-active' : '' ) . '" aria-selected="' . ( $first ? 'true' : 'false' ) . '" data-tab="' . esc_attr( $k ) . '">' . esc_html( $label ) . '</button>';
			$first = false;
		}
		echo '</nav>';

		// SEO tab.
		echo '<div class="advercio-panel is-active" data-panel="seo" role="tabpanel">';
		echo '<div class="advercio-snippet" aria-live="polite"><div class="advercio-snippet__url"></div><div class="advercio-snippet__title"></div><div class="advercio-snippet__desc"></div><small class="advercio-snippet__note">' . esc_html__( 'Approximate preview. Search engines may rewrite titles and snippets.', 'advercio-seo' ) . '</small></div>';
		/* translators: %s: list of template variables */
		$title_help = __( 'Empty = title format from settings. Supports %s.', 'advercio-seo' );
		$this->input( 'title', __( 'SEO title', 'advercio-seo' ), (string) $v['title'], sprintf( $title_help, '%title% %sitename% %sep%' ), 60 );
		$this->textarea( 'description', __( 'Meta description', 'advercio-seo' ), (string) $v['description'], 160 );
		$this->input( 'focus_keyword', __( 'Focus keyword', 'advercio-seo' ), (string) $v['focus_keyword'], __( 'Hindi, English or mixed keywords are supported.', 'advercio-seo' ) );
		$this->input( 'related_keywords', __( 'Related keywords (comma separated)', 'advercio-seo' ), (string) $v['related_keywords'] );
		if ( '' === ( new Assistant( $this->settings ) )->blocker() ) {
			echo '<div class="advercio-ai"><div class="advercio-analysis__head"><strong>' . esc_html__( 'AI suggestions', 'advercio-seo' ) . '</strong> ';
			Ui::badge( 'ai' );
			echo '</div><p class="description">' . esc_html__( 'Sends the title and text to the AI provider set up by your site manager. Review a suggestion before using it; nothing is saved until you update the post.', 'advercio-seo' ) . '</p><p>';
			foreach ( array(
				'title'         => __( 'Suggest titles', 'advercio-seo' ),
				'description'   => __( 'Suggest descriptions', 'advercio-seo' ),
				'focus_keyword' => __( 'Suggest focus keywords', 'advercio-seo' ),
			) as $field => $label ) {
				echo '<button type="button" class="button button-small advercio-ai-suggest" data-ai-field="' . esc_attr( $field ) . '">' . esc_html( $label ) . '</button> ';
			}
			echo '</p><div class="advercio-ai__results" aria-live="polite"></div></div>';
		}
		echo '<div class="advercio-analysis" data-source="rule"><div class="advercio-analysis__head"><strong>' . esc_html__( 'Content analysis', 'advercio-seo' ) . '</strong> ';
		Ui::badge( 'rule' );
		echo ' <button type="button" class="button button-small advercio-analyze">' . esc_html__( 'Analyse', 'advercio-seo' ) . '</button></div><div class="advercio-analysis__body"></div></div>';
		echo '</div>';

		// Social tab.
		echo '<div class="advercio-panel" data-panel="social" role="tabpanel" hidden>';
		$this->input( 'og_title', __( 'Open Graph title', 'advercio-seo' ), (string) $v['og_title'] );
		$this->textarea( 'og_description', __( 'Open Graph description', 'advercio-seo' ), (string) $v['og_description'] );
		$this->input( 'og_image', __( 'Open Graph image URL', 'advercio-seo' ), (string) $v['og_image'], __( 'Empty = featured image, then the default sharing image.', 'advercio-seo' ) );
		$this->input( 'twitter_title', __( 'Twitter/X title', 'advercio-seo' ), (string) $v['twitter_title'] );
		$this->textarea( 'twitter_description', __( 'Twitter/X description', 'advercio-seo' ), (string) $v['twitter_description'] );
		echo '</div>';

		// Advanced tab.
		echo '<div class="advercio-panel" data-panel="advanced" role="tabpanel" hidden>';
		$this->input( 'canonical', __( 'Canonical URL', 'advercio-seo' ), (string) $v['canonical'], __( 'Empty = this post’s permalink.', 'advercio-seo' ) );
		$this->select(
			'robots_index',
			__( 'Search engine indexing', 'advercio-seo' ),
			(string) $v['robots_index'],
			array(
				'' => __( 'Default (index)', 'advercio-seo' ),
				'index' => 'index',
				'noindex' => 'noindex',
			)
		);
		$this->select(
			'robots_follow',
			__( 'Follow links', 'advercio-seo' ),
			(string) $v['robots_follow'],
			array(
				'' => __( 'Default (follow)', 'advercio-seo' ),
				'follow' => 'follow',
				'nofollow' => 'nofollow',
			)
		);
		$this->select(
			'schema_type',
			__( 'Schema type', 'advercio-seo' ),
			(string) $v['schema_type'],
			array(
				'' => __( 'Default', 'advercio-seo' ),
				'Article' => 'Article',
				'NewsArticle' => 'NewsArticle',
				'BlogPosting' => 'BlogPosting',
				'WebPage' => __( 'WebPage only', 'advercio-seo' ),
				'none' => __( 'No article schema', 'advercio-seo' ),
			)
		);
		$this->input( 'breadcrumb_title', __( 'Breadcrumb title', 'advercio-seo' ), (string) $v['breadcrumb_title'] );
		echo '</div>';

		if ( $is_news ) {
			echo '<div class="advercio-panel" data-panel="news" role="tabpanel" hidden>';
			echo '<input type="hidden" name="advercio_seo[__has_news_exclude]" value="1" />';
			echo '<label class="advercio-toggle"><input type="checkbox" name="advercio_seo[news_exclude]" value="1" ' . checked( (bool) $v['news_exclude'], true, false ) . ' /> ' . esc_html__( 'Exclude from the Google News sitemap', 'advercio-seo' ) . '</label>';
			$this->textarea( 'correction_note', __( 'Correction / update note (internal record)', 'advercio-seo' ), (string) $v['correction_note'] );
			echo '<div class="advercio-checklist-box"><strong>' . esc_html__( 'Editorial checklist', 'advercio-seo' ) . '</strong>';
			echo '<ul class="advercio-checks">';
			foreach ( Newsroom::checklist( $post, $this->settings ) as $item ) {
				$cls = 'pass' === $item['status'] ? 'good' : ( 'warn' === $item['status'] ? 'warning' : 'error' );
				echo '<li class="is-' . esc_attr( $cls ) . '">' . esc_html( $item['message'] ) . ' ';
				Ui::badge( $item['basis'] );
				echo '</li>';
			}
			echo '</ul><p class="description">' . esc_html__( 'Checklist reflects the last saved version.', 'advercio-seo' ) . '</p></div>';
			$history = Newsroom::history( $post->ID );
			if ( $history ) {
				echo '<details><summary>' . esc_html__( 'Update history', 'advercio-seo' ) . '</summary><ul>';
				foreach ( array_reverse( $history ) as $h ) {
					$u = get_userdata( (int) $h['user'] );
					echo '<li>' . esc_html( get_date_from_gmt( gmdate( 'Y-m-d H:i:s', (int) strtotime( $h['time'] ) ), 'Y-m-d H:i' ) . ' — ' . ( $u ? $u->display_name : '?' ) . ' — ' . implode( ', ', (array) $h['changed'] ) ) . '</li>';
				}
				echo '</ul></details>';
			}
			echo '</div>';
		}
		if ( $show_insights ) {
			echo '<div class="advercio-panel" data-panel="insights" role="tabpanel" hidden>';
			$this->insights( $post );
			echo '</div>';
		}
		if ( $show_search ) {
			// Loaded on first open (REST), so live Site Kit requests never slow down the editor.
			echo '<div class="advercio-panel" data-panel="search" role="tabpanel" hidden><div class="advercio-search-panel" data-loaded="0"><p class="advercio-muted">' . esc_html__( 'Loading search data…', 'advercio-seo' ) . '</p></div></div>';
		}
		echo '</div>';
	}

	/**
	 * Insights tab: intent, entities, key phrases and internal links (from the saved version).
	 *
	 * @param \WP_Post $post Post.
	 * @return void
	 */
	private function insights( $post ) {
		echo '<p class="description">' . esc_html__( 'Rule-based, from the last saved version. Candidates for you to check, not facts.', 'advercio-seo' ) . '</p>';
		$focus = (string) Meta::post( $post->ID, 'focus_keyword' );
		echo '<h4>' . esc_html__( 'Search intent', 'advercio-seo' ) . ' ';
		Ui::badge( 'rule' );
		echo '</h4>';
		if ( '' === $focus ) {
			echo '<p>' . esc_html__( 'Set a focus keyword to see its likely intent.', 'advercio-seo' ) . '</p>';
		} else {
			$intent = Intent::classify( $focus, array( wp_strip_all_tags( get_bloginfo( 'name' ) ) ) );
			$labels = Intent::labels();
			/* translators: 1: keyword, 2: intent */
			echo '<p>' . esc_html( sprintf( __( '"%1$s" looks %2$s.', 'advercio-seo' ), $focus, mb_strtolower( $labels[ $intent['intent'] ], 'UTF-8' ) ) );
			if ( $intent['signals'] ) {
				/* translators: %s cue words */
				echo ' ' . esc_html( sprintf( __( 'Cue words: %s.', 'advercio-seo' ), implode( ', ', $intent['signals'] ) ) );
			} else {
				echo ' ' . esc_html__( 'No cue words found, so this is a weak guess.', 'advercio-seo' );
			}
			echo '</p>';
		}

		$text     = Text::plain( (string) $post->post_content );
		$entities = Entities::extract( $text, 10 );
		$phrases  = Entities::key_phrases( $text, 8 );
		echo '<h4>' . esc_html__( 'Entities and key phrases', 'advercio-seo' ) . ' ';
		Ui::badge( 'rule' );
		echo '</h4>';
		if ( ! $entities && ! $phrases ) {
			echo '<p>' . esc_html__( 'None found yet. Entities need names written with capital letters; key phrases need to repeat.', 'advercio-seo' ) . '</p>';
		} else {
			echo '<ul class="advercio-list">';
			foreach ( $entities as $e ) {
				echo '<li>' . esc_html( $e['name'] ) . ' <span class="advercio-muted">× ' . (int) $e['count'] . '</span></li>';
			}
			foreach ( $phrases as $p ) {
				echo '<li>' . esc_html( $p['phrase'] ) . ' <span class="advercio-muted">× ' . (int) $p['count'] . '</span></li>';
			}
			echo '</ul>';
		}

		if ( 'publish' === $post->post_status ) {
			$counts = InternalLinks::counts( $post->ID );
			echo '<h4>' . esc_html__( 'Internal links', 'advercio-seo' ) . ' ';
			Ui::badge( 'measured' );
			echo '</h4>';
			/* translators: 1: incoming, 2: outgoing */
			echo '<p>' . esc_html( sprintf( __( '%1$d items link here · this item links to %2$d.', 'advercio-seo' ), $counts['incoming'], $counts['outgoing'] ) );
			if ( current_user_can( Capabilities::VIEW_REPORTS ) ) {
				echo ' <a href="' . esc_url(
					Ui::url(
						'links',
						array(
							'view' => 'suggest',
							'post' => $post->ID,
						)
					)
				) . '">' . esc_html__( 'Find link opportunities', 'advercio-seo' ) . '</a>';
			}
			echo '</p>';
			$related = InternalLinks::related( $post->ID, 5 );
			if ( $related ) {
				echo '<p>' . esc_html__( 'Related items you could link to:', 'advercio-seo' ) . '</p><ul class="advercio-list">';
				foreach ( $related as $r ) {
					echo '<li><a href="' . esc_url( (string) get_permalink( $r['id'] ) ) . '" target="_blank" rel="noopener">' . esc_html( get_the_title( $r['id'] ) ) . '</a></li>';
				}
				echo '</ul>';
			}
		}
	}

	/**
	 * Text input.
	 *
	 * @param string $field Field.
	 * @param string $label Label.
	 * @param string $value Value.
	 * @param string $help  Help.
	 * @param int    $limit Counter limit.
	 * @return void
	 */
	private function input( $field, $label, $value, $help = '', $limit = 0 ) {
		$id = 'advercio-seo-' . $field;
		echo '<p class="advercio-field"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		echo '<input type="text" class="widefat" id="' . esc_attr( $id ) . '" name="advercio_seo[' . esc_attr( $field ) . ']" value="' . esc_attr( $value ) . '"' . ( $limit ? ' data-limit="' . (int) $limit . '"' : '' ) . ' data-field="' . esc_attr( $field ) . '" />';
		if ( $limit ) {
			echo '<span class="advercio-counter" data-for="' . esc_attr( $id ) . '"></span>';
		}
		if ( '' !== $help ) {
			echo '<span class="description">' . esc_html( $help ) . '</span>';
		}
		echo '</p>';
	}

	/**
	 * Textarea.
	 *
	 * @param string $field Field.
	 * @param string $label Label.
	 * @param string $value Value.
	 * @param int    $limit Counter limit.
	 * @return void
	 */
	private function textarea( $field, $label, $value, $limit = 0 ) {
		$id = 'advercio-seo-' . $field;
		echo '<p class="advercio-field"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		echo '<textarea class="widefat" rows="3" id="' . esc_attr( $id ) . '" name="advercio_seo[' . esc_attr( $field ) . ']"' . ( $limit ? ' data-limit="' . (int) $limit . '"' : '' ) . ' data-field="' . esc_attr( $field ) . '">' . esc_textarea( $value ) . '</textarea>';
		if ( $limit ) {
			echo '<span class="advercio-counter" data-for="' . esc_attr( $id ) . '"></span>';
		}
		echo '</p>';
	}

	/**
	 * Select.
	 *
	 * @param string               $field   Field.
	 * @param string               $label   Label.
	 * @param string               $value   Value.
	 * @param array<string,string> $options Options.
	 * @return void
	 */
	private function select( $field, $label, $value, array $options ) {
		$id = 'advercio-seo-' . $field;
		echo '<p class="advercio-field"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><select id="' . esc_attr( $id ) . '" name="advercio_seo[' . esc_attr( $field ) . ']">';
		foreach ( $options as $k => $l ) {
			echo '<option value="' . esc_attr( (string) $k ) . '" ' . selected( $value, (string) $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select></p>';
	}

	/**
	 * Save.
	 *
	 * @param int      $post_id Post id.
	 * @param \WP_Post $post    Post.
	 * @return void
	 */
	public function save( $post_id, $post ) {
		if ( ! isset( $_POST['_advercio_seo_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_advercio_seo_nonce'] ) ), self::NONCE ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! in_array( $post->post_type, Meta::post_types(), true ) ) {
			return;
		}
		if ( ! Capabilities::can_edit_post_seo( $post_id ) ) {
			return;
		}
		$input = isset( $_POST['advercio_seo'] ) && is_array( $_POST['advercio_seo'] ) ? wp_unslash( $_POST['advercio_seo'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised per field below.
		foreach ( Meta::post_fields() as $field => $def ) {
			$key = Meta::PREFIX . $field;
			if ( 'bool' === $def[1] ) {
				if ( empty( $input[ '__has_' . $field ] ) ) {
					continue; // Checkbox not rendered on this screen.
				}
				$value = ! empty( $input[ $field ] );
				if ( $value ) {
					update_post_meta( $post_id, $key, true );
				} else {
					delete_post_meta( $post_id, $key );
				}
				continue;
			}
			if ( ! array_key_exists( $field, $input ) ) {
				continue; // Field not on form: keep existing value.
			}
			$value = Meta::sanitize( $def[1], $input[ $field ] );
			if ( '' === $value ) {
				delete_post_meta( $post_id, $key );
			} else {
				update_post_meta( $post_id, $key, $value );
			}
		}
	}
}
