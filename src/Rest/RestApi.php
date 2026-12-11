<?php
/**
 * REST API (namespace advercio-seo/v1).
 *
 * @package Advercio\SEO
 */

namespace Advercio\SEO\Rest;

use Advercio\SEO\Admin\SearchPanel;
use Advercio\SEO\Analysis\ContentAnalyzer;
use Advercio\SEO\Core\AbstractModule;
use Advercio\SEO\Core\Capabilities;
use Advercio\SEO\Core\Cron;
use Advercio\SEO\Monitor\Auditor;
use Advercio\SEO\Monitor\Issues;
use Advercio\SEO\Newsroom\Newsroom;

defined( 'ABSPATH' ) || exit;

/**
 * Endpoints. All require authentication + capability checks; nonces are enforced by
 * the REST cookie-auth layer (X-WP-Nonce).
 */
class RestApi extends AbstractModule {

	const NS = 'advercio-seo/v1';

	/**
	 * Module id.
	 *
	 * @return string
	 */
	public function id() {
		return 'rest';
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function routes() {
		register_rest_route(
			self::NS,
			'/analyze',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'analyze' ),
				'permission_callback' => static function ( \WP_REST_Request $r ) {
					$post_id = (int) $r->get_param( 'post_id' );
					return $post_id > 0 ? Capabilities::can_edit_post_seo( $post_id ) : current_user_can( Capabilities::EDIT_META );
				},
				'args'                => array(
					'post_id'     => array(
						'type'    => 'integer',
						'default' => 0,
					),
					'title'       => array(
						'type'    => 'string',
						'default' => '',
					),
					'description' => array(
						'type'    => 'string',
						'default' => '',
					),
					'content'     => array(
						'type'    => 'string',
						'default' => '',
					),
					'keyword'     => array(
						'type'    => 'string',
						'default' => '',
					),
					'slug'        => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/checklist/(?P<id>\d+)',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'checklist' ),
				'permission_callback' => static function ( \WP_REST_Request $r ) {
					return Capabilities::can_edit_post_seo( (int) $r['id'] );
				},
			)
		);

		register_rest_route(
			self::NS,
			'/search-panel/(?P<id>\d+)',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'search_panel' ),
				'permission_callback' => static function ( \WP_REST_Request $r ) {
					return current_user_can( Capabilities::VIEW_REPORTS ) && current_user_can( 'edit_post', (int) $r['id'] );
				},
			)
		);

		register_rest_route(
			self::NS,
			'/post-seo/(?P<id>\d+)',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'post_seo' ),
				'permission_callback' => static function ( \WP_REST_Request $r ) {
					return current_user_can( Capabilities::EDIT_META ) && current_user_can( 'edit_post', (int) $r['id'] );
				},
			)
		);

		register_rest_route(
			self::NS,
			'/issues',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'issues' ),
				'permission_callback' => static function () {
					return current_user_can( Capabilities::VIEW_REPORTS );
				},
				'args'                => array(
					'status'   => array(
						'type'    => 'string',
						'enum'    => array( 'open', 'resolved', 'ignored' ),
						'default' => 'open',
					),
					'severity' => array(
						'type'    => 'string',
						'default' => '',
					),
					'page'     => array(
						'type'    => 'integer',
						'default' => 1,
						'minimum' => 1,
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/ai/suggest',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'ai_suggest' ),
				'permission_callback' => static function ( \WP_REST_Request $r ) {
					return Capabilities::can_edit_post_seo( (int) $r->get_param( 'post_id' ) );
				},
				'args'                => array(
					'post_id' => array(
						'type'     => 'integer',
						'required' => true,
					),
					'field'   => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => \Advercio\SEO\Ai\Assistant::FIELDS,
					),
					'title'   => array(
						'type'    => 'string',
						'default' => '',
					),
					'content' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/audit',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'audit' ),
				'permission_callback' => static function () {
					return current_user_can( Capabilities::RUN_AUDITS );
				},
			)
		);
	}

	/**
	 * Analyse content (rule-based).
	 *
	 * @param \WP_REST_Request $r Request.
	 * @return \WP_REST_Response
	 */
	public function analyze( \WP_REST_Request $r ) {
		$post_id  = (int) $r->get_param( 'post_id' );
		$featured = $post_id ? has_post_thumbnail( $post_id ) : null;
		$input    = array(
			'title'       => (string) $r->get_param( 'title' ),
			'description' => (string) $r->get_param( 'description' ),
			'content'     => (string) $r->get_param( 'content' ),
			'keyword'     => (string) $r->get_param( 'keyword' ),
			'slug'        => (string) $r->get_param( 'slug' ),
			'site_host'   => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
		);
		if ( null !== $featured ) {
			$input['featured_image'] = $featured;
		}
		$result           = ContentAnalyzer::analyze( $input );
		$result['source'] = 'rule-based';
		return rest_ensure_response( $result );
	}

	/**
	 * Newsroom checklist.
	 *
	 * @param \WP_REST_Request $r Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function checklist( \WP_REST_Request $r ) {
		$post = get_post( (int) $r['id'] );
		if ( ! $post ) {
			return new \WP_Error( 'not_found', __( 'Post not found.', 'advercio-seo' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response(
			array(
				'items'   => Newsroom::checklist( $post, $this->settings ),
				'history' => Newsroom::history( $post->ID ),
			)
		);
	}

	/**
	 * AI suggestions for one field (labelled AI-generated in the editor; nothing is saved).
	 *
	 * @param \WP_REST_Request $r Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function ai_suggest( \WP_REST_Request $r ) {
		$result = ( new \Advercio\SEO\Ai\Assistant( $this->settings ) )->suggest( (int) $r['post_id'], (string) $r['field'], (string) $r['title'], (string) $r['content'] );
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	/**
	 * "Search" tab HTML for a published post (Site Kit, direct or imported data).
	 *
	 * @param \WP_REST_Request $r Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function search_panel( \WP_REST_Request $r ) {
		$post = get_post( (int) $r['id'] );
		if ( ! $post || 'publish' !== $post->post_status ) {
			return new \WP_Error( 'not_found', __( 'Post not found or not published.', 'advercio-seo' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response( array( 'html' => SearchPanel::render( $post ) ) );
	}

	/**
	 * Resolved SEO values of one post (title, description, canonical, robots, image) for
	 * builders and previews. Drafts resolve too, with the URL they will have.
	 *
	 * @param \WP_REST_Request $r Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function post_seo( \WP_REST_Request $r ) {
		$post = get_post( (int) $r['id'] );
		if ( ! $post ) {
			return new \WP_Error( 'not_found', __( 'Post not found.', 'advercio-seo' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response(
			array(
				'post_id'       => (int) $post->ID,
				'output_active' => advercio_seo_output_active(),
			) + advercio_seo_get_post_seo( $post )
		);
	}

	/**
	 * Issues list.
	 *
	 * @param \WP_REST_Request $r Request.
	 * @return \WP_REST_Response
	 */
	public function issues( \WP_REST_Request $r ) {
		return rest_ensure_response(
			Issues::query(
				array(
					'status'   => (string) $r->get_param( 'status' ),
					'severity' => (string) $r->get_param( 'severity' ),
					'page'     => (int) $r->get_param( 'page' ),
				)
			) + array( 'counts' => Issues::counts() )
		);
	}

	/**
	 * Run audit now.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function audit() {
		$result = null;
		$ran    = Cron::with_lock(
			'audit',
			function () use ( &$result ) {
				$result = ( new Auditor( $this->settings ) )->run();
			}
		);
		if ( ! $ran ) {
			return new \WP_Error( 'locked', __( 'An audit is already running.', 'advercio-seo' ), array( 'status' => 409 ) );
		}
		return rest_ensure_response( $result );
	}
}
