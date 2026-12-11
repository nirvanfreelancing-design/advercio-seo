<?php
namespace Advercio\SEO\Tests\Compat;

use Advercio\SEO\Admin\Inspector;
use Advercio\SEO\Core\Conflicts;
use Advercio\SEO\Frontend\ThemeCompat;
use Advercio\SEO\Tests\Integration\IntegrationTestCase;

/**
 * Renders whole pages with the active theme (set up by bin/install-compat-theme.sh) and
 * checks that the document carries exactly one set of SEO tags, with Advercio SEO's values.
 * Skips itself when another SEO plugin is active (its own suite covers that case).
 */
class ThemesTest extends IntegrationTestCase {

	/** @var array<int, string> PHP notices/warnings raised from Advercio SEO files. */
	private $errors = array();

	/** @var string */
	private $permalinks = '';

	protected function setUp(): void {
		parent::setUp();
		if ( Conflicts::active() ) {
			$this->markTestSkipped( 'Another SEO plugin is active.' );
		}
		// bin/setup-wp-tests.sh installs with these permalinks; taxonomies register their
		// pretty permastructs at load time, so they must already be on when tests start.
		$this->permalinks = (string) get_option( 'permalink_structure' );
		$this->assertSame( '/%postname%/', $this->permalinks, 'Test site uses /%postname%/ permalinks.' );
		flush_rewrite_rules( false );
	}

	protected function tearDown(): void {
		update_option( 'permalink_structure', $this->permalinks );
		parent::tearDown();
	}

	/**
	 * Render the page for a URL in a separate PHP process, like a real request, and return the HTML.
	 * (Classic themes load header.php with require_once, so pages can't be rendered twice in one process.)
	 */
	private function render( $url ) {
		$parts = wp_parse_url( $url );
		$path  = ( isset( $parts['path'] ) ? $parts['path'] : '/' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
		$cmd   = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/render.php' ) . ' ' . escapeshellarg( (string) getenv( 'ADVERCIO_WP_DIR' ) ) . ' ' . escapeshellarg( $path );
		$out   = shell_exec( $cmd ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_shell_exec -- test helper.
		$data  = json_decode( (string) $out, true );
		$this->assertIsArray( $data, 'Render output for ' . $path . ': ' . substr( (string) $out, 0, 500 ) );
		$this->errors = array_merge( $this->errors, $data['errors'] );
		$this->assertNotSame( '', $data['html'], 'Page rendered: ' . $path );
		return $data['html'];
	}

	private function assert_single_set( $html, $label, $expect_canonical = true ) {
		$head = Inspector::parse( $html );
		$this->assertSame( array(), Inspector::duplicates( array_merge( $head, array( 'schema_raw' => array() ) ) ), $label . ': no duplicated SEO tags.' );
		$this->assertTrue( $head['advercio'], $label . ': Advercio SEO output present (wp_head() called).' );
		$this->assertSame( 1, $head['title_count'], $label . ': exactly one <title>.' );
		$this->assertCount( 1, $head['description'], $label . ': one meta description.' );
		$this->assertCount( $expect_canonical ? 1 : 0, $head['canonical'], $label . ': canonical tags.' );
		$this->assertLessThanOrEqual( 1, count( $head['schema_raw'] ), $label . ': at most one JSON-LD block.' );
		$this->assertSame( array(), $this->errors, $label . ': no PHP notices from Advercio SEO.' );
		return $head;
	}

	public function test_theme_reports_its_support() {
		$status = ThemeCompat::status();
		$this->assertNotSame( '', $status['name'] );
		fwrite( STDERR, sprintf( "\nTheme under test: %s %s (block theme: %s, title-tag: %s)\n", $status['name'], $status['version'], $status['block_theme'] ? 'yes' : 'no', $status['title_tag'] ? 'yes' : 'no' ) );
		$this->assertTrue( $status['title_tag'], 'The theme lets plugins set the document title (title-tag support or a block theme).' );
	}

	public function test_single_post_has_one_set_of_tags_with_our_values() {
		$id   = $this->post(
			array(
				'post_title'   => 'Theme matrix post',
				'post_content' => '<p>Body text for the theme matrix.</p>',
			),
			array(
				'title'       => 'Custom SEO title for themes',
				'description' => 'Custom description for the theme matrix.',
			)
		);
		$html = $this->render( get_permalink( $id ) );
		$head = $this->assert_single_set( $html, 'Single post' );
		$this->assertSame( 'Custom SEO title for themes', html_entity_decode( $head['title'], ENT_QUOTES, 'UTF-8' ) );
		$this->assertSame( 'Custom description for the theme matrix.', $head['description'][0] );
		$this->assertSame( get_permalink( $id ), $head['canonical'][0] );
		$this->go_to( get_permalink( $id ) );
		$this->assertStringContainsString( 'Theme matrix post', advercio_seo_breadcrumbs( false ), 'Breadcrumbs render on a post.' );
	}

	public function test_page_and_front_page() {
		$page = $this->post(
			array(
				'post_type'  => 'page',
				'post_title' => 'Theme matrix page',
			),
			array( 'description' => 'Page description.' )
		);
		$this->assert_single_set( $this->render( get_permalink( $page ) ), 'Page' );
		$this->settings( array( 'home_description' => 'Home description for the theme matrix.' ) );
		$head = $this->assert_single_set( $this->render( home_url( '/' ) ), 'Front page' );
		$this->assertSame( 'Home description for the theme matrix.', $head['description'][0] );
	}

	public function test_category_archive() {
		$id   = $this->post( array( 'post_title' => 'Archive member' ) );
		$cats = wp_get_post_categories( $id );
		$this->settings( array( 'auto_description' => true ) );
		wp_update_term( (int) $cats[0], 'category', array( 'description' => 'Category description for the theme matrix.' ) );
		$term = get_term( (int) $cats[0], 'category' );
		$html = $this->render( home_url( '/category/' . $term->slug . '/' ) );
		$head = $this->assert_single_set( $html, 'Category archive' );
		$this->assertSame( 'Category description for the theme matrix.', $head['description'][0] );
	}

	public function test_resolved_values_match_the_rendered_page() {
		$id     = $this->post( array( 'post_title' => 'API parity' ), array( 'description' => 'Parity description.' ) );
		$values = advercio_seo_get_post_seo( $id );
		$head   = Inspector::parse( $this->render( get_permalink( $id ) ) );
		$this->assertSame( $values['title'], html_entity_decode( $head['title'], ENT_QUOTES, 'UTF-8' ) );
		$this->assertSame( $values['description'], $head['description'][0] );
		$this->assertSame( $values['canonical'], $head['canonical'][0] );
	}
}
