<?php

namespace Tests\Feature\Security;

use App\Enums\VideoProvider;
use App\Support\HtmlSanitizer;
use App\Support\Video\ShortLinks;
use App\Support\Video\VideoBlocks;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * A video in a story is stored as the editor's placeholder (VideoBlocks), never as an iframe: the sanitizer keeps a
 * placeholder only for a recognised link and rebuilds it from provider + ref.
 */
class VideoEmbedSanitizingTest extends TestCase
{
    private const YT = 'dQw4w9WgXcQ';

    /** What the editor (TipTap) writes for a block: JSON with escaped slashes, HTML-escaped into the attribute. */
    private function editorBlock(string $url, string $id = 'video'): string
    {
        return '<div data-type="customBlock" data-config="'.htmlspecialchars((string) json_encode(['url' => $url]), ENT_QUOTES).'" data-id="'.$id.'"></div>';
    }

    public function test_a_video_block_survives_and_is_stored_with_the_canonical_link(): void
    {
        $clean = HtmlSanitizer::clean('<p>قبل</p>'.$this->editorBlock('https://youtu.be/'.self::YT.'?si=tracking').'<p>بعد</p>');

        $this->assertSame(
            '<p>قبل</p>'.VideoBlocks::placeholder(VideoProvider::YouTube, self::YT).'<p>بعد</p>',
            $clean,
        );
        $this->assertStringContainsString('https://www.youtube.com/watch?v='.self::YT, html_entity_decode($clean));
        $this->assertStringNotContainsString('tracking', $clean);
    }

    public function test_the_result_is_stable_under_a_second_pass(): void
    {
        $once = HtmlSanitizer::clean('<p>a</p>'.$this->editorBlock('https://www.tiktok.com/@x/video/7312345678901234567').$this->editorBlock('https://x.com/a/status/1801234567890123456'));

        $this->assertSame($once, HtmlSanitizer::clean($once));
        $this->assertSame([VideoProvider::TikTok, VideoProvider::X], VideoBlocks::providers($once));
    }

    public function test_raw_iframes_are_removed(): void
    {
        $clean = HtmlSanitizer::clean('<p>a</p><iframe src="https://www.youtube-nocookie.com/embed/'.self::YT.'"></iframe><p><iframe src="https://evil.example/"></iframe>b</p>');

        $this->assertStringNotContainsString('iframe', $clean);
        $this->assertStringNotContainsString('evil', $clean);
        $this->assertSame([], VideoBlocks::providers($clean));
    }

    public function test_blocks_with_unknown_links_other_ids_or_forged_attributes_are_removed(): void
    {
        $html = $this->editorBlock('https://evil.example/watch?v='.self::YT)
            .$this->editorBlock('javascript:alert(1)')
            .$this->editorBlock('https://youtu.be/'.self::YT, id: 'something-else')
            .'<div data-type="customBlock" data-id="video" data-config="not json"></div>'
            .'<div data-type="customBlock" data-id="video" data-config="{&quot;url&quot;:&quot;https://youtu.be/'.self::YT.'&quot;}" onclick="alert(1)" style="x"></div>'
            .'<p>text</p>';

        $clean = HtmlSanitizer::clean($html);

        $this->assertStringNotContainsString('evil', $clean);
        $this->assertStringNotContainsString('javascript', $clean);
        $this->assertStringNotContainsString('something-else', $clean);
        $this->assertStringNotContainsString('onclick', $clean);
        $this->assertStringNotContainsString('style', $clean);
        // The only block left is the valid one with the forged extras, rebuilt clean.
        $this->assertSame(VideoBlocks::placeholder(VideoProvider::YouTube, self::YT).'<p>text</p>', $clean);
    }

    public function test_a_block_with_content_inside_is_not_a_block(): void
    {
        $clean = HtmlSanitizer::clean('<div data-type="customBlock" data-id="video" data-config="{&quot;url&quot;:&quot;https://youtu.be/'.self::YT.'&quot;}"><script>alert(1)</script>x</div>');

        $this->assertStringNotContainsString('customBlock', $clean);
        $this->assertStringNotContainsString('script', $clean);
    }

    public function test_text_that_looks_like_a_token_cannot_produce_a_block(): void
    {
        $clean = HtmlSanitizer::clean('<p>sisivideo000000000000n0</p>');

        $this->assertSame('<p>sisivideo000000000000n0</p>', $clean);
    }

    public function test_restore_puts_a_lost_token_back_at_the_end_rather_than_dropping_the_video(): void
    {
        [$protected, $blocks] = VideoBlocks::protect('<p>a</p>'.$this->editorBlock('https://vimeo.com/123456789'));

        $this->assertStringNotContainsString('customBlock', $protected);
        $this->assertSame("<p>b</p>\n".VideoBlocks::placeholder(VideoProvider::Vimeo, '123456789'), VideoBlocks::restore('<p>b</p>', $blocks));
    }

    public function test_short_links_are_followed_on_facebook_and_tiktok_only(): void
    {
        ShortLinks::forget();
        Http::preventStrayRequests();
        Http::fake([
            'https://fb.watch/abcDEF123/' => Http::response('', 302, ['Location' => 'https://www.facebook.com/reel/1234567890123456/?s=fb']),
            'https://vm.tiktok.com/ZMabc123/' => Http::response('', 301, ['Location' => '/t/ZTnext123/']),
            'https://vm.tiktok.com/t/ZTnext123/' => Http::response('', 302, ['Location' => 'https://www.tiktok.com/@si.news/video/7312345678901234567?_r=1']),
            'https://www.tiktok.com/t/ZTevil123/' => Http::response('', 302, ['Location' => 'https://evil.example/@x/video/7312345678901234567']),
            'https://www.facebook.com/share/v/1AbCdEfGh/' => Http::response('login page', 200),
        ]);

        $this->assertSame([VideoProvider::FacebookReel, '1234567890123456'], ShortLinks::resolve('https://fb.watch/abcDEF123/'));
        $this->assertSame([VideoProvider::TikTok, '7312345678901234567'], ShortLinks::resolve('https://vm.tiktok.com/ZMabc123/'));
        $this->assertNull(ShortLinks::resolve('https://www.tiktok.com/t/ZTevil123/'), 'a redirect off TikTok is not followed');
        $this->assertNull(ShortLinks::resolve('https://www.facebook.com/share/v/1AbCdEfGh/'), 'no redirect, no video');
        $this->assertNull(ShortLinks::resolve('https://example.com/abc'), 'nothing is fetched for other sites');
        // A full link never touches the network.
        $this->assertSame([VideoProvider::YouTube, self::YT], ShortLinks::resolve('https://youtu.be/'.self::YT));
        Http::assertSentCount(5);
    }
}
