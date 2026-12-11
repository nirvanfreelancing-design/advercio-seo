<?php
namespace Advercio\SEO\Tests\Unit;

use Advercio\SEO\Core\Updater;
use PHPUnit\Framework\TestCase;

/**
 * GitHub release parsing for the updater.
 */
class UpdaterTest extends TestCase {

	private function release( array $over = array() ) {
		return array_merge(
			array(
				'tag_name'     => 'v0.6.0',
				'draft'        => false,
				'prerelease'   => false,
				'html_url'     => 'https://github.com/nirvanfreelancing-design/advercio-seo/releases/tag/v0.6.0',
				'body'         => "### Fixed\n- Updates",
				'published_at' => '2026-12-12T00:00:00Z',
				'assets'       => array(
					array( 'name' => 'advercio-seo.zip.sha256', 'browser_download_url' => 'https://github.com/nirvanfreelancing-design/advercio-seo/releases/download/v0.6.0/advercio-seo.zip.sha256' ),
					array( 'name' => 'advercio-seo.zip', 'browser_download_url' => 'https://github.com/nirvanfreelancing-design/advercio-seo/releases/download/v0.6.0/advercio-seo.zip' ),
				),
			),
			$over
		);
	}

	public function test_parses_release_and_zip_asset() {
		$parsed = Updater::parse( $this->release() );
		$this->assertSame( '0.6.0', $parsed['version'] );
		$this->assertSame( 'https://github.com/nirvanfreelancing-design/advercio-seo/releases/download/v0.6.0/advercio-seo.zip', $parsed['package'] );
		$this->assertSame( "### Fixed\n- Updates", $parsed['notes'] );
	}

	public function test_rejects_drafts_prereleases_bad_tags_and_missing_or_foreign_zip() {
		$this->assertNull( Updater::parse( $this->release( array( 'draft' => true ) ) ) );
		$this->assertNull( Updater::parse( $this->release( array( 'prerelease' => true ) ) ) );
		$this->assertNull( Updater::parse( $this->release( array( 'tag_name' => 'v0.6' ) ) ) );
		$this->assertNull( Updater::parse( $this->release( array( 'tag_name' => 'nightly' ) ) ) );
		$this->assertNull( Updater::parse( $this->release( array( 'assets' => array() ) ) ) );
		$this->assertNull(
			Updater::parse(
				$this->release( array( 'assets' => array( array( 'name' => 'advercio-seo.zip', 'browser_download_url' => 'https://example.com/advercio-seo.zip' ) ) ) )
			)
		);
	}
}
