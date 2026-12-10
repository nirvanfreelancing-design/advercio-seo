<?php
namespace Advercio\SEO\Tests\Integration;

use Advercio\SEO\Ai\Assistant;
use Advercio\SEO\Core\Installer;

class AiTest extends IntegrationTestCase {

	/** @var array<int, array<string, mixed>> */
	private $requests = array();

	/** @var array<string, mixed> */
	private $reply = array();

	protected function setUp(): void {
		parent::setUp();
		$this->requests = array();
		$this->reply    = array(
			'code' => 200,
			'body' => array(
				'model'       => 'claude-opus-5-5',
				'stop_reason' => 'end_turn',
				'content'     => array( array( 'type' => 'text', 'text' => "Delhi rain: IMD issues orange alert\nHeavy rain lashes Delhi, more expected\nDelhi weather: rain to continue for two days" ) ),
				'usage'       => array( 'input_tokens' => 812, 'output_tokens' => 41 ),
			),
		);
		add_filter( 'pre_http_request', array( $this, 'fake' ), 10, 3 );
	}

	protected function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'fake' ), 10 );
		delete_option( Assistant::KEY_OPTION );
		delete_option( Assistant::CONSENT_OPTION );
		delete_option( Assistant::USAGE_OPTION );
		parent::tearDown();
	}

	public function fake( $pre, $args, $url ) {
		$this->requests[] = array( 'url' => $url, 'args' => $args );
		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( $this->reply['body'] ),
			'response' => array( 'code' => $this->reply['code'], 'message' => '' ),
			'cookies'  => array(),
		);
	}

	private function ready( array $settings = array() ) {
		$this->settings( array_merge( array( 'ai_enabled' => true ), $settings ) );
		Assistant::set_key( 'sk-ant-test-key-1234' );
		( new Assistant( advercio_seo()->settings() ) )->give_consent();
	}

	private function article( $author = 1 ) {
		return $this->post( array( 'post_author' => $author, 'post_title' => 'Delhi rain', 'post_content' => '<p>' . str_repeat( 'Heavy rain lashed Delhi on Monday and the weather office issued an orange alert. ', 6 ) . '</p>' ) );
	}

	public function test_nothing_is_sent_until_enabled_consented_and_keyed() {
		$admin = $this->user( 'administrator' );
		wp_set_current_user( $admin );
		$id = $this->article();
		$a  = new Assistant( advercio_seo()->settings() );

		$this->assertSame( 'advercio_ai_unavailable', $a->suggest( $id, 'title' )->get_error_code() );
		$this->settings( array( 'ai_enabled' => true ) );
		$a = new Assistant( advercio_seo()->settings() );
		$this->assertStringContainsString( 'agree', $a->blocker() );
		$a->give_consent();
		$this->assertStringContainsString( 'API key', $a->blocker() );
		$this->assertSame( array(), $this->requests );

		// Consent is bound to the provider it was given for.
		$this->settings( array( 'ai_enabled' => true, 'ai_provider' => 'other' ) );
		$this->assertNull( ( new Assistant( advercio_seo()->settings() ) )->consent() );
	}

	public function test_key_is_encrypted_at_rest() {
		Assistant::set_key( 'sk-ant-secret-9876' );
		$stored = (string) get_option( Assistant::KEY_OPTION );
		$this->assertStringNotContainsString( 'secret', $stored );
		$this->assertSame( 'sk-ant-secret-9876', Assistant::key() );
		$this->assertSame( '••••••••9876', Assistant::masked_key() );
		Assistant::set_key( '' );
		$this->assertFalse( get_option( Assistant::KEY_OPTION ) );
	}

	public function test_suggestions_request_usage_and_log() {
		global $wpdb;
		$this->ready();
		$editor = $this->user( 'editor' );
		wp_set_current_user( $editor );
		$id     = $this->article( $editor );
		$result = ( new Assistant( advercio_seo()->settings() ) )->suggest( $id, 'title' );

		$this->assertSame( 'Delhi rain: IMD issues orange alert', $result['suggestions'][0] );
		$this->assertCount( 3, $result['suggestions'] );
		$this->assertSame( 'Anthropic Claude', $result['provider'] );

		$this->assertCount( 1, $this->requests );
		$req = $this->requests[0];
		$this->assertSame( 'https://api.anthropic.com/v1/messages', $req['url'] );
		$this->assertSame( 'sk-ant-test-key-1234', $req['args']['headers']['x-api-key'] );
		$this->assertSame( '2026-10-21', $req['args']['headers']['anthropic-version'] );
		$body = json_decode( $req['args']['body'], true );
		$this->assertSame( 'claude-opus-5-5', $body['model'] );
		$this->assertStringContainsString( '<title>Delhi rain</title>', $body['messages'][0]['content'] );
		$this->assertStringNotContainsString( '<p>', $body['messages'][0]['content'], 'Plain text only.' );

		$usage = Assistant::usage();
		$this->assertSame( 1, $usage['site'] );
		$this->assertSame( 1, $usage['users'][ $editor ] );
		$this->assertSame( 812, $usage['input_tokens'] );

		$log = (string) $wpdb->get_var( 'SELECT context FROM ' . Installer::table( 'log' ) . " WHERE channel = 'ai' ORDER BY id DESC LIMIT 1" );
		$this->assertStringContainsString( 'output_tokens', $log );
		$this->assertStringNotContainsString( 'Heavy rain', $log, 'Logs never contain content.' );
		$this->assertStringNotContainsString( 'sk-ant', $log );
	}

	public function test_unsaved_editor_text_is_used_when_given() {
		$this->ready();
		wp_set_current_user( $this->user( 'administrator' ) );
		$id = $this->article();
		( new Assistant( advercio_seo()->settings() ) )->suggest( $id, 'description', 'Fresh title', '<p>' . str_repeat( 'Unsaved words from the editor. ', 10 ) . '</p>' );
		$body = json_decode( $this->requests[0]['args']['body'], true );
		$this->assertStringContainsString( '<title>Fresh title</title>', $body['messages'][0]['content'] );
		$this->assertStringContainsString( 'Unsaved words', $body['messages'][0]['content'] );
		$this->assertStringContainsString( 'meta descriptions', $body['system'] );
	}

	public function test_limits_permissions_and_errors() {
		$this->ready( array( 'ai_user_daily_limit' => 1, 'ai_daily_limit' => 5 ) );
		$editor = $this->user( 'editor' );
		$author = $this->user( 'author' );
		$id     = $this->article( $editor );
		$a      = new Assistant( advercio_seo()->settings() );

		wp_set_current_user( $author );
		$this->assertSame( 'advercio_ai_forbidden', $a->suggest( $id, 'title' )->get_error_code() );

		wp_set_current_user( $editor );
		$this->assertSame( 'advercio_ai_field', $a->suggest( $id, 'content' )->get_error_code() );
		$this->assertIsArray( $a->suggest( $id, 'title' ) );
		$this->assertSame( 'advercio_ai_limit', $a->suggest( $id, 'title' )->get_error_code() );
		$this->assertCount( 1, $this->requests );

		$admin = $this->user( 'administrator' );
		wp_set_current_user( $admin );
		$this->reply = array( 'code' => 401, 'body' => array( 'type' => 'error', 'error' => array( 'type' => 'authentication_error', 'message' => 'invalid x-api-key' ) ) );
		$err         = $a->suggest( $id, 'title' );
		$this->assertSame( 'advercio_ai_authentication_error', $err->get_error_code() );
		$this->assertSame( 1, Assistant::usage()['site'], 'Failed requests are not counted.' );

		$this->reply = array( 'code' => 200, 'body' => array( 'stop_reason' => 'refusal', 'content' => array() ) );
		wp_set_current_user( $this->user( 'administrator' ) );
		$this->assertSame( 'advercio_ai_refusal', $a->suggest( $id, 'title' )->get_error_code() );
	}

	public function test_rest_route_and_editor_buttons() {
		$this->ready();
		$author = $this->user( 'author' );
		$editor = $this->user( 'editor' );
		$id     = $this->article( $editor );

		wp_set_current_user( $author );
		$req = new \WP_REST_Request( 'POST', '/advercio-seo/v1/ai/suggest' );
		$req->set_body_params( array( 'post_id' => $id, 'field' => 'title' ) );
		$this->assertSame( 403, rest_do_request( $req )->get_status() );

		wp_set_current_user( $editor );
		$res = rest_do_request( $req );
		$this->assertSame( 200, $res->get_status() );
		$this->assertCount( 3, $res->get_data()['suggestions'] );

		$box = new \Advercio\SEO\Admin\MetaBox( advercio_seo()->settings() );
		ob_start();
		$box->render( get_post( $id ) );
		$html = ob_get_clean();
		$this->assertStringContainsString( 'data-ai-field="description"', $html );
		$this->assertStringContainsString( 'data-panel="insights"', $html );

		$this->settings( array( 'ai_enabled' => false ) );
		$box = new \Advercio\SEO\Admin\MetaBox( advercio_seo()->settings() );
		ob_start();
		$box->render( get_post( $id ) );
		$this->assertStringNotContainsString( 'advercio-ai-suggest', ob_get_clean() );
	}

	public function test_ai_screen_renders_without_revealing_the_key() {
		$this->ready();
		wp_set_current_user( $this->user( 'administrator' ) );
		ob_start();
		( new \Advercio\SEO\Admin\AiScreen( advercio_seo()->settings() ) )->render();
		$html = ob_get_clean();
		$this->assertStringContainsString( 'Consent recorded by', $html );
		$this->assertStringContainsString( 'api.anthropic.com', $html );
		$this->assertStringNotContainsString( 'sk-ant-test-key-1234', $html );
		$this->assertStringContainsString( '••••••••1234', $html );
	}
}
