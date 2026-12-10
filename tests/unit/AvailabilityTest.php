<?php
namespace Advercio\SEO\Tests\Unit;

use Advercio\SEO\Monitor\Availability;
use PHPUnit\Framework\TestCase;

class AvailabilityTest extends TestCase {

	public function test_robots_blocking_all_crawlers_is_detected() {
		$r = Availability::parse_robots( "User-agent: *\nDisallow: /\n" );
		$this->assertTrue( $r['blocks_all'] );
		$this->assertSame( array(), $r['sitemaps'] );
	}

	public function test_robots_rules_for_other_agents_or_paths_do_not_block_all() {
		$body = "# comment\nUser-agent: Googlebot\nDisallow: /\n\nUser-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n\nSitemap: https://example.com/sitemap_index.xml\nsitemap: https://example.com/news-sitemap.xml\n";
		$r    = Availability::parse_robots( $body );
		$this->assertFalse( $r['blocks_all'] );
		$this->assertSame( array( 'https://example.com/sitemap_index.xml', 'https://example.com/news-sitemap.xml' ), $r['sitemaps'] );
	}

	public function test_robots_grouped_user_agents_share_rules() {
		$r = Availability::parse_robots( "User-agent: Bingbot\r\nUser-agent: *\r\nDisallow: / # everything\r\n" );
		$this->assertTrue( $r['blocks_all'] );
		$r = Availability::parse_robots( "User-agent: *\nDisallow:\nUser-agent: Bingbot\nDisallow: /\n" );
		$this->assertFalse( $r['blocks_all'], 'An empty Disallow allows everything; the next group is for another agent.' );
	}

	public function test_sitemap_index_is_parsed() {
		$xml = '<?xml version="1.0" encoding="UTF-8"?><sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><sitemap><loc>https://example.com/sitemap-pt-post-1.xml</loc></sitemap><sitemap><loc> https://example.com/sitemap-pt-page-1.xml </loc></sitemap></sitemapindex>';
		$r   = Availability::parse_sitemap( $xml );
		$this->assertTrue( $r['ok'] );
		$this->assertSame( 'sitemapindex', $r['root'] );
		$this->assertSame( 2, $r['count'] );
		$this->assertSame( array( 'https://example.com/sitemap-pt-post-1.xml', 'https://example.com/sitemap-pt-page-1.xml' ), $r['locs'] );
	}

	public function test_urlset_counts_urls_not_image_locs() {
		$xml = '<?xml version="1.0"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"><url><loc>https://example.com/a/</loc><image:image><image:loc>https://example.com/a.jpg</image:loc></image:image></url><url><loc>https://example.com/b/</loc></url></urlset>';
		$r   = Availability::parse_sitemap( $xml );
		$this->assertTrue( $r['ok'] );
		$this->assertSame( 'urlset', $r['root'] );
		$this->assertSame( 2, $r['count'] );
		$this->assertSame( array(), $r['locs'] );
	}

	public function test_invalid_sitemaps_are_rejected() {
		$this->assertFalse( Availability::parse_sitemap( '' )['ok'] );
		$this->assertFalse( Availability::parse_sitemap( '<b>Notice</b>: Undefined index<?xml version="1.0"?><urlset/>' )['ok'] );
		$this->assertFalse( Availability::parse_sitemap( '<urlset><url><loc>x</loc></url></urlset>' )['ok'], 'Missing sitemap namespace.' );
		$this->assertFalse( Availability::parse_sitemap( '<html xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"></html>' )['ok'] );
	}

	public function test_external_entities_are_not_expanded() {
		$xml = '<?xml version="1.0"?><!DOCTYPE urlset [<!ENTITY x SYSTEM "file:///etc/passwd">]><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>&x;</loc></url></urlset>';
		$r   = Availability::parse_sitemap( $xml );
		$this->assertStringNotContainsString( 'root:', implode( '', $r['locs'] ) );
	}
}
