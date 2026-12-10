<?php
namespace Advercio\SEO\Tests\Unit;

use Advercio\SEO\Sitemaps\Video;
use PHPUnit\Framework\TestCase;

class VideoTest extends TestCase {

	public function test_detects_youtube_in_every_form_once() {
		$html = '<!-- wp:embed {"url":"https://www.youtube.com/watch?v=dQw4w9WgXcQ","type":"video"} -->'
			. '<figure><div>https://www.youtube.com/watch?v=dQw4w9WgXcQ</div></figure><!-- /wp:embed -->'
			. '<iframe src="https://www.youtube-nocookie.com/embed/abcDEF12345?rel=0"></iframe>'
			. '<p>https://youtu.be/ZZZZZZZZZZZ</p><p>https://www.youtube.com/watch?feature=share&amp;v=AAAAAAAAAAA</p>'
			. '<p>https://www.youtube.com/shorts/SSSSSSSSSSS</p><p>not a video: https://www.youtube.com/watch?v=short</p>';
		$ids  = array_column( Video::detect( $html ), 'id' );
		$this->assertSame( array( 'dQw4w9WgXcQ', 'abcDEF12345', 'ZZZZZZZZZZZ', 'AAAAAAAAAAA', 'SSSSSSSSSSS' ), $ids );
		$first = Video::detect( $html )[0];
		$this->assertSame( 'https://www.youtube.com/embed/dQw4w9WgXcQ', $first['player_loc'] );
		$this->assertSame( 'https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg', $first['thumbnail'] );
	}

	public function test_detects_vimeo_without_inventing_thumbnail() {
		$videos = Video::detect( '<iframe src="https://player.vimeo.com/video/123456789?h=abc"></iframe><p>https://vimeo.com/987654321</p><p>https://notvimeo.com/1234567</p>' );
		$this->assertSame( array( '123456789', '987654321' ), array_column( $videos, 'id' ) );
		$this->assertSame( '', $videos[0]['thumbnail'] );
		$this->assertSame( 'https://player.vimeo.com/video/123456789', $videos[0]['player_loc'] );
	}

	public function test_self_hosted_files_only_from_own_host() {
		$html = '<video controls src="/wp-content/uploads/clip.mp4"></video>'
			. '<video><source src="https://cdn.other.net/x.webm" type="video/webm"></video>'
			. '[video mp4="https://example.com/wp-content/uploads/talk.mp4"][/video]'
			. '<video src="https://example.com/file.txt"></video>';
		$videos = Video::detect( $html, 'example.com', 'https://example.com' );
		$this->assertSame( array( 'https://example.com/wp-content/uploads/clip.mp4', 'https://example.com/wp-content/uploads/talk.mp4' ), array_column( $videos, 'content_loc' ) );
	}

	public function test_complete_requires_title_description_and_thumbnail() {
		$videos = Video::detect( '<iframe src="https://www.youtube.com/embed/abcDEF12345"></iframe><iframe src="https://player.vimeo.com/video/123456789"></iframe>' );
		$this->assertCount( 1, Video::complete( $videos, 'Title', 'Desc', '' ), 'Vimeo without a post image is left out.' );
		$done = Video::complete( $videos, 'Title', 'Desc', 'https://example.com/featured.jpg' );
		$this->assertCount( 2, $done );
		$this->assertSame( 'https://example.com/featured.jpg', $done[1]['thumbnail'] );
		$this->assertSame( array(), Video::complete( $videos, 'Title', '', 'https://example.com/f.jpg' ) );
	}

	public function test_sitemap_is_well_formed_and_escaped() {
		$videos = Video::complete( Video::detect( '<iframe src="https://www.youtube.com/embed/abcDEF12345"></iframe>' ), 'Rain & storms <live>', 'दिल्ली में बारिश', '' );
		$xml    = Video::sitemap( array( array( 'loc' => 'https://example.com/a?b=1&c=2', 'date' => '2026-12-01T10:00:00+00:00', 'videos' => $videos ) ) );
		$doc    = simplexml_load_string( $xml );
		$this->assertNotFalse( $doc );
		$v = $doc->url[0]->children( 'http://www.google.com/schemas/sitemap-video/1.1' )->video;
		$this->assertSame( 'Rain & storms <live>', (string) $v->title );
		$this->assertSame( 'https://www.youtube.com/embed/abcDEF12345', (string) $v->player_loc );
		$this->assertSame( 'https://i.ytimg.com/vi/abcDEF12345/hqdefault.jpg', (string) $v->thumbnail_loc );
		$this->assertSame( '2026-12-01T10:00:00+00:00', (string) $v->publication_date );
	}
}
