<?php

namespace Tests\Unit;

use App\Enums\VideoProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The links journalists paste into "Insert video". Only a provider + validated ref comes out; every address the page
 * uses is rebuilt from fixed templates, so a hostile link can never reach a reader.
 */
class VideoProviderTest extends TestCase
{
    private const YT = 'dQw4w9WgXcQ';

    /** @return array<string, array{0: string, 1: VideoProvider, 2: string}> */
    public static function acceptedLinks(): array
    {
        $yt = self::YT;

        return [
            'youtube watch' => ["https://www.youtube.com/watch?v={$yt}", VideoProvider::YouTube, $yt],
            'youtube watch, noise first' => ["https://www.youtube.com/watch?app=desktop&v={$yt}&t=42s", VideoProvider::YouTube, $yt],
            'youtube mobile' => ["https://m.youtube.com/watch?v={$yt}&feature=share", VideoProvider::YouTube, $yt],
            'youtu.be' => ["https://youtu.be/{$yt}", VideoProvider::YouTube, $yt],
            'youtu.be with share noise' => ["https://youtu.be/{$yt}?si=AbCdEf12", VideoProvider::YouTube, $yt],
            'youtube live' => ["https://www.youtube.com/live/{$yt}?si=x", VideoProvider::YouTube, $yt],
            'youtube embed' => ["https://www.youtube.com/embed/{$yt}", VideoProvider::YouTube, $yt],
            'youtube shorts' => ["https://www.youtube.com/shorts/{$yt}", VideoProvider::YouTubeShort, $yt],
            'youtube shorts mobile with noise' => ["https://m.youtube.com/shorts/{$yt}?feature=share", VideoProvider::YouTubeShort, $yt],
            'youtube uppercase host' => ["https://WWW.YOUTUBE.COM/watch?v={$yt}", VideoProvider::YouTube, $yt],
            'vimeo' => ['https://vimeo.com/123456789', VideoProvider::Vimeo, '123456789'],
            'vimeo unlisted' => ['https://vimeo.com/123456789/abcdef1234', VideoProvider::Vimeo, '123456789/abcdef1234'],
            'vimeo channel' => ['https://vimeo.com/channels/staffpicks/123456789', VideoProvider::Vimeo, '123456789'],
            'vimeo player' => ['https://player.vimeo.com/video/123456789', VideoProvider::Vimeo, '123456789'],
            'vimeo player unlisted' => ['https://player.vimeo.com/video/123456789?h=abcdef1234&dnt=1', VideoProvider::Vimeo, '123456789/abcdef1234'],
            'facebook page video' => ['https://www.facebook.com/si.news/videos/1234567890123456/', VideoProvider::Facebook, '1234567890123456'],
            'facebook page video with title' => ['https://www.facebook.com/si.news/videos/some-title/1234567890123456', VideoProvider::Facebook, '1234567890123456'],
            'facebook watch' => ['https://www.facebook.com/watch/?v=1234567890123456', VideoProvider::Facebook, '1234567890123456'],
            'facebook watch, no slash' => ['https://www.facebook.com/watch?v=1234567890123456&ref=sharing', VideoProvider::Facebook, '1234567890123456'],
            'facebook mobile watch' => ['https://m.facebook.com/watch/?v=1234567890123456', VideoProvider::Facebook, '1234567890123456'],
            'facebook web. host' => ['https://web.facebook.com/si.news/videos/1234567890123456', VideoProvider::Facebook, '1234567890123456'],
            'facebook video.php' => ['https://www.facebook.com/video.php?v=1234567890123456', VideoProvider::Facebook, '1234567890123456'],
            'facebook reel' => ['https://www.facebook.com/reel/1234567890123456', VideoProvider::FacebookReel, '1234567890123456'],
            'facebook reel with share noise' => ['https://www.facebook.com/reel/1234567890123456/?mibextid=abc&s=yWDuG2', VideoProvider::FacebookReel, '1234567890123456'],
            'instagram post' => ['https://www.instagram.com/p/C1a2B3c4D5e/', VideoProvider::Instagram, 'C1a2B3c4D5e'],
            'instagram post with igsh' => ['https://www.instagram.com/p/C1a2B3c4D5e/?igsh=MWQ1ZGUxMzBkMA==', VideoProvider::Instagram, 'C1a2B3c4D5e'],
            'instagram reel' => ['https://www.instagram.com/reel/C1a2B3c4D5e/', VideoProvider::InstagramReel, 'C1a2B3c4D5e'],
            'instagram reels' => ['https://instagram.com/reels/C1a2B3c4D5e', VideoProvider::InstagramReel, 'C1a2B3c4D5e'],
            'instagram reel under the account' => ['https://www.instagram.com/si_si_news/reel/C1a2B3c4D5e/', VideoProvider::InstagramReel, 'C1a2B3c4D5e'],
            'instagram tv' => ['https://www.instagram.com/tv/C1a2B3c4D5e/', VideoProvider::InstagramReel, 'C1a2B3c4D5e'],
            'tiktok' => ['https://www.tiktok.com/@si.news/video/7312345678901234567', VideoProvider::TikTok, '7312345678901234567'],
            'tiktok with noise' => ['https://www.tiktok.com/@si_news/video/7312345678901234567?is_from_webapp=1&sender_device=pc', VideoProvider::TikTok, '7312345678901234567'],
            'tiktok mobile' => ['https://m.tiktok.com/v/7312345678901234567.html', VideoProvider::TikTok, '7312345678901234567'],
            'tiktok embed' => ['https://www.tiktok.com/embed/v2/7312345678901234567', VideoProvider::TikTok, '7312345678901234567'],
            'x status' => ['https://x.com/sisinews/status/1801234567890123456', VideoProvider::X, 'sisinews/1801234567890123456'],
            'x status video' => ['https://x.com/sisinews/status/1801234567890123456/video/1', VideoProvider::X, 'sisinews/1801234567890123456'],
            'twitter status' => ['https://twitter.com/sisinews/status/1801234567890123456?s=20', VideoProvider::X, 'sisinews/1801234567890123456'],
            'mobile twitter' => ['https://mobile.twitter.com/sisinews/status/1801234567890123456', VideoProvider::X, 'sisinews/1801234567890123456'],
            'surrounding whitespace' => ["  https://youtu.be/{$yt}\n", VideoProvider::YouTube, $yt],
        ];
    }

    #[DataProvider('acceptedLinks')]
    public function test_a_real_link_gives_its_provider_and_ref(string $link, VideoProvider $provider, string $ref): void
    {
        $this->assertSame([$provider, $ref], VideoProvider::fromUrl($link));
    }

    #[DataProvider('acceptedLinks')]
    public function test_the_canonical_link_reads_back_as_the_same_video(string $link, VideoProvider $provider, string $ref): void
    {
        $this->assertSame([$provider, $ref], VideoProvider::fromUrl($provider->watchUrl($ref)));
    }

    /** @return array<string, array{0: string}> */
    public static function refusedLinks(): array
    {
        return [
            'empty' => [''],
            'plain text' => ['not a link'],
            'http, not https' => ['http://www.youtube.com/watch?v='.self::YT],
            'javascript' => ['javascript:alert(1)//youtube.com/watch?v='.self::YT],
            'look-alike host' => ['https://youtube.com.evil.example/watch?v='.self::YT],
            'look-alike suffix' => ['https://evilyoutube.com/watch?v='.self::YT],
            'credentials' => ['https://user:pass@www.youtube.com/watch?v='.self::YT],
            'port' => ['https://www.youtube.com:8443/watch?v='.self::YT],
            'youtube channel' => ['https://www.youtube.com/@sisinews'],
            'youtube playlist' => ['https://www.youtube.com/playlist?list=PL1234567890'],
            'youtube id too short' => ['https://youtu.be/abc'],
            'youtube id with quote' => ['https://youtu.be/abc"def\'gh'],
            'bare youtube id (ambiguous here)' => [self::YT],
            'vimeo event' => ['https://vimeo.com/event/1234567'],
            'facebook page' => ['https://www.facebook.com/si.news'],
            'facebook post' => ['https://www.facebook.com/si.news/posts/pfbid0abc'],
            'facebook short link (needs a lookup)' => ['https://fb.watch/abcDEF123/'],
            'instagram profile' => ['https://www.instagram.com/si_si_news/'],
            'tiktok profile' => ['https://www.tiktok.com/@si.news'],
            'tiktok photo post' => ['https://www.tiktok.com/@si.news/photo/7312345678901234567'],
            'tiktok short link (needs a lookup)' => ['https://vm.tiktok.com/ZMabc123/'],
            'x profile' => ['https://x.com/sisinews'],
            'an iframe pasted as the link' => ['<iframe src="https://www.youtube.com/embed/'.self::YT.'"></iframe>'],
            'whitespace inside' => ['https://youtu.be/ '.self::YT],
            'very long' => ['https://www.youtube.com/watch?v='.self::YT.'&x='.str_repeat('a', 3000)],
            'some other site' => ['https://example.com/video.mp4'],
        ];
    }

    #[DataProvider('refusedLinks')]
    public function test_anything_else_is_refused(string $link): void
    {
        $this->assertNull(VideoProvider::fromUrl($link));
    }

    public function test_short_links_are_recognised_as_needing_a_lookup(): void
    {
        foreach (['https://fb.watch/abcDEF123/', 'https://www.facebook.com/share/v/1AbCdEfGh/', 'https://www.facebook.com/share/r/1AbCdEfGh/',
            'https://vm.tiktok.com/ZMabc123/', 'https://vt.tiktok.com/ZSabc123/', 'https://www.tiktok.com/t/ZTabc123/'] as $link) {
            $this->assertTrue(VideoProvider::isShortLink($link), $link);
        }
        foreach (['https://fb.watch.evil.example/abc', 'https://www.youtube.com/watch?v='.self::YT, 'https://example.com/t/abcd'] as $link) {
            $this->assertFalse(VideoProvider::isShortLink($link), $link);
        }
    }

    public function test_players_come_from_fixed_privacy_friendly_templates(): void
    {
        $this->assertSame('https://www.youtube-nocookie.com/embed/'.self::YT.'?autoplay=1&rel=0&playsinline=1', VideoProvider::YouTube->embedUrl(self::YT));
        $this->assertSame('https://player.vimeo.com/video/123456789?autoplay=1&dnt=1', VideoProvider::Vimeo->embedUrl('123456789'));
        $this->assertSame('https://player.vimeo.com/video/123456789?h=abcdef1234&autoplay=1&dnt=1', VideoProvider::Vimeo->embedUrl('123456789/abcdef1234'));
        $this->assertSame(
            'https://www.facebook.com/plugins/video.php?href='.rawurlencode('https://www.facebook.com/reel/1234567890123456').'&show_text=false&autoplay=true',
            VideoProvider::FacebookReel->embedUrl('1234567890123456'),
        );
        $this->assertSame('https://www.instagram.com/reel/C1a2B3c4D5e/embed/', VideoProvider::InstagramReel->embedUrl('C1a2B3c4D5e'));
        $this->assertSame('https://www.tiktok.com/player/v1/7312345678901234567?autoplay=1&rel=0', VideoProvider::TikTok->embedUrl('7312345678901234567'));
        $this->assertNull(VideoProvider::X->embedUrl('sisinews/1801234567890123456'), 'X has no script-free player: link card');
        $this->assertNull(VideoProvider::X->frameHost());
    }

    public function test_upright_videos_get_the_portrait_shape(): void
    {
        foreach ([VideoProvider::YouTubeShort, VideoProvider::FacebookReel, VideoProvider::InstagramReel, VideoProvider::TikTok] as $provider) {
            $this->assertSame('portrait', $provider->shape(), $provider->value);
        }
        foreach ([VideoProvider::YouTube, VideoProvider::Vimeo, VideoProvider::Facebook] as $provider) {
            $this->assertSame('landscape', $provider->shape(), $provider->value);
        }
    }
}
