<?php
namespace Advercio\SEO\Tests\Integration;

use Advercio\SEO\Core\Capabilities;

class PermissionsTest extends IntegrationTestCase {

	public function test_roles_and_caps_installed() {
		$this->assertNotNull( get_role( Capabilities::ROLE ) );
		$editor = get_role( 'editor' );
		$this->assertTrue( $editor->has_cap( Capabilities::EDIT_META ) );
		$this->assertFalse( $editor->has_cap( Capabilities::MANAGE_SETTINGS ) );
	}

	public function test_meta_auth_callbacks() {
		$id = $this->post();
		wp_set_current_user( $this->user( 'subscriber' ) );
		$this->assertFalse( current_user_can( 'edit_post_meta', $id, '_advercio_seo_title' ) );
		wp_set_current_user( $this->user( 'editor' ) );
		$this->assertTrue( current_user_can( 'edit_post_meta', $id, '_advercio_seo_title' ) );
	}

	public function test_rest_permissions_and_analysis() {
		$server = rest_get_server();
		$id     = $this->post();

		wp_set_current_user( $this->user( 'subscriber' ) );
		$req = new \WP_REST_Request( 'POST', '/advercio-seo/v1/analyze' );
		$req->set_body_params( array( 'post_id' => $id, 'title' => 'x' ) );
		$this->assertSame( 403, $server->dispatch( $req )->get_status() );

		$audit = new \WP_REST_Request( 'POST', '/advercio-seo/v1/audit' );
		wp_set_current_user( $this->user( 'editor' ) );
		$this->assertSame( 403, $server->dispatch( $audit )->get_status(), 'Editors cannot run audits.' );

		$req = new \WP_REST_Request( 'POST', '/advercio-seo/v1/analyze' );
		$req->set_body_params( array( 'post_id' => $id, 'title' => 'मौसम समाचार', 'content' => '<p>मौसम समाचार आज।</p>', 'keyword' => 'मौसम' ) );
		$res = $server->dispatch( $req );
		$this->assertSame( 200, $res->get_status() );
		$data = $res->get_data();
		$this->assertSame( 'rule-based', $data['source'] );
		$this->assertSame( 'hi', $data['stats']['script'] );

		$issues = new \WP_REST_Request( 'GET', '/advercio-seo/v1/issues' );
		$this->assertSame( 200, $server->dispatch( $issues )->get_status() );
	}

	public function test_settings_sanitisation() {
		$saved = advercio_seo()->settings()->update(
			array(
				'title_separator'    => '<script>',
				'organization_logo'  => 'javascript:alert(1)',
				'sitemap_post_types' => array( 'post', 'Bad Type!' ),
				'sitemap_max_entries' => '-5',
				'__present'          => array( 'noindex_search' ),
			)
		);
		$this->assertSame( '–', $saved['title_separator'] );
		$this->assertSame( '', $saved['organization_logo'] );
		$this->assertSame( array( 'post', 'badtype' ), $saved['sitemap_post_types'] );
		$this->assertSame( 0, $saved['sitemap_max_entries'] );
		$this->assertFalse( $saved['noindex_search'], 'Unchecked checkbox in the form becomes false.' );
		$this->assertTrue( $saved['noindex_date_archives'], 'Fields absent from the form keep their value.' );
	}
}
