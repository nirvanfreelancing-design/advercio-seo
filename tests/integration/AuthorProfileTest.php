<?php
namespace Advercio\SEO\Tests\Integration;

use Advercio\SEO\Admin\UserFields;
use Advercio\SEO\Meta\AuthorProfile;
use Advercio\SEO\Plugin;

class AuthorProfileTest extends IntegrationTestCase {

	private function person( array $graph, $user_id ) {
		foreach ( $graph as $piece ) {
			if ( isset( $piece['@id'] ) && substr( $piece['@id'], -strlen( '#author-' . $user_id ) ) === '#author-' . $user_id ) {
				return $piece;
			}
		}
		$this->fail( 'No author piece.' );
	}

	public function test_author_schema_uses_profile_fields() {
		$uid = $this->user( 'author' );
		wp_update_user( array( 'ID' => $uid, 'user_url' => 'https://reporter.example/', 'description' => '<b>Covers</b> politics.' ) );
		AuthorProfile::save( $uid, 'job_title', '  Senior <i>Correspondent</i> ' );
		AuthorProfile::save( $uid, 'same_as', "https://x.com/reporter\njavascript:alert(1)\nhttps://x.com/reporter\n\nhttps://en.wikipedia.org/wiki/Reporter" );
		AuthorProfile::save( $uid, 'knows_about', 'Elections, elections , Indian economy,,' );

		$id = $this->post( array( 'post_author' => $uid, 'post_title' => 'Poll results' ) );
		$this->go_to( get_permalink( $id ) );
		$person = $this->person( $this->graph( $this->head() ), $uid );

		$this->assertSame( 'Person', $person['@type'] );
		$this->assertSame( 'Senior Correspondent', $person['jobTitle'] );
		$this->assertSame( array( 'https://reporter.example/', 'https://x.com/reporter', 'https://en.wikipedia.org/wiki/Reporter' ), $person['sameAs'] );
		$this->assertSame( array( 'Elections', 'Indian economy' ), $person['knowsAbout'] );
		$this->assertSame( 'Covers politics.', $person['description'] );
	}

	public function test_empty_profile_adds_nothing() {
		$uid = $this->user( 'author' );
		$id  = $this->post( array( 'post_author' => $uid ) );
		$this->go_to( get_permalink( $id ) );
		$person = $this->person( $this->graph( $this->head() ), $uid );
		$this->assertArrayNotHasKey( 'jobTitle', $person );
		$this->assertArrayNotHasKey( 'sameAs', $person );
		$this->assertArrayNotHasKey( 'knowsAbout', $person );
	}

	public function test_save_requires_nonce_and_edit_user() {
		$author = $this->user( 'author' );
		$other  = $this->user( 'author' );
		$module = new UserFields( Plugin::instance()->settings() );

		// Without a nonce nothing is saved.
		wp_set_current_user( $author );
		$_POST = array( 'advercio_seo_author' => array( 'job_title' => 'Editor' ) );
		$module->save( $author );
		$this->assertSame( '', AuthorProfile::get( $author, 'job_title' ) );

		// Own profile with a valid nonce.
		$_POST['_advercio_seo_user_nonce'] = wp_create_nonce( 'advercio_seo_user_' . $author );
		$module->save( $author );
		$this->assertSame( 'Editor', AuthorProfile::get( $author, 'job_title' ) );

		// An author can't edit another user's profile, even with a nonce for it.
		$_POST['_advercio_seo_user_nonce'] = wp_create_nonce( 'advercio_seo_user_' . $other );
		$module->save( $other );
		$this->assertSame( '', AuthorProfile::get( $other, 'job_title' ) );

		// Clearing a field deletes it.
		$_POST = array(
			'_advercio_seo_user_nonce' => wp_create_nonce( 'advercio_seo_user_' . $author ),
			'advercio_seo_author'      => array( 'job_title' => '' ),
		);
		$module->save( $author );
		$this->assertSame( array(), get_user_meta( $author, '_advercio_seo_job_title' ) );
		$_POST = array();
	}

	public function test_profile_fields_render_only_for_authors() {
		$admin = $this->user( 'administrator' );
		$sub   = $this->user( 'subscriber' );
		wp_set_current_user( $admin );
		$module = new UserFields( Plugin::instance()->settings() );
		ob_start();
		$module->render( get_userdata( $sub ) );
		$this->assertSame( '', ob_get_clean() );
		ob_start();
		$module->render( get_userdata( $admin ) );
		$html = ob_get_clean();
		$this->assertStringContainsString( 'name="advercio_seo_author[job_title]"', $html );
		$this->assertStringContainsString( '_advercio_seo_user_nonce', $html );
	}
}
