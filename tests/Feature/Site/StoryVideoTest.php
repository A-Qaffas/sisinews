<?php

namespace Tests\Feature\Site;

use App\Enums\Locale;
use App\Enums\VideoProvider;
use App\Support\Video\VideoBlocks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Site\Concerns\MakesStories;
use Tests\TestCase;

/**
 * A video placeholder in a story body becomes a click-to-play player on the story page, and only that page's CSP
 * gains a frame-src, naming only the players its videos need.
 */
class StoryVideoTest extends TestCase
{
    use MakesStories;
    use RefreshDatabase;

    private const YT = 'dQw4w9WgXcQ';

    /** @return array<string, string> directive => sources */
    private function directives(TestResponse $response): array
    {
        $directives = [];
        foreach (explode(';', (string) $response->headers->get('Content-Security-Policy')) as $part) {
            $part = trim($part);
            if ($part !== '') {
                [$name, $sources] = array_pad(explode(' ', $part, 2), 2, '');
                $directives[$name] = $sources;
            }
        }

        return $directives;
    }

    private function storyWith(string $body, Locale $locale = Locale::Ar): string
    {
        return $this->makeStory($locale, attributes: ['title' => 'خبر بالفيديو', 'body' => $body])->url();
    }

    public function test_a_youtube_video_is_a_click_to_play_player_with_its_poster(): void
    {
        $url = $this->storyWith('<p>قبل</p>'.VideoBlocks::placeholder(VideoProvider::YouTube, self::YT).'<p>بعد</p>');

        $response = $this->get($url)->assertOk();
        $html = $response->getContent();

        $this->assertStringContainsString('data-story-video', $html);
        $this->assertStringContainsString('data-embed="https://www.youtube-nocookie.com/embed/'.self::YT.'?autoplay=1&amp;rel=0&amp;playsinline=1"', $html);
        $this->assertStringContainsString('https://i.ytimg.com/vi/'.self::YT.'/hqdefault.jpg', $html);
        $this->assertStringContainsString('href="https://www.youtube.com/watch?v='.self::YT.'"', $html);
        $this->assertStringContainsString('story-video--landscape', $html);
        // Nothing from the provider is framed before a reader presses play, and the placeholder itself is gone.
        $this->assertStringNotContainsString('<iframe', $html);
        $this->assertStringNotContainsString('customBlock', $html);

        $this->assertSame('https://www.youtube-nocookie.com', $this->directives($response)['frame-src']);
    }

    public function test_frame_src_names_exactly_the_players_the_story_uses(): void
    {
        $url = $this->storyWith(
            VideoBlocks::placeholder(VideoProvider::TikTok, '7312345678901234567')
            .'<p>x</p>'.VideoBlocks::placeholder(VideoProvider::FacebookReel, '1234567890123456')
            .VideoBlocks::placeholder(VideoProvider::TikTok, '7312345678901234568'),
        );

        $response = $this->get($url)->assertOk();

        $this->assertSame('https://www.tiktok.com https://www.facebook.com', $this->directives($response)['frame-src']);
        $this->assertStringContainsString('story-video--portrait', $response->getContent());
        $this->assertStringNotContainsString('youtube', (string) $response->headers->get('Content-Security-Policy'));
    }

    public function test_an_x_post_is_a_link_card_and_needs_no_frame_src(): void
    {
        $url = $this->storyWith('<p>a</p>'.VideoBlocks::placeholder(VideoProvider::X, 'sisinews/1801234567890123456'), Locale::En);

        $response = $this->get($url)->assertOk();

        $this->assertStringContainsString('class="story-video__card" href="https://x.com/sisinews/status/1801234567890123456"', $response->getContent());
        $this->assertStringNotContainsString('data-story-video', $response->getContent());
        $this->assertArrayNotHasKey('frame-src', $this->directives($response));
        $this->assertStringNotContainsString('platform.twitter.com', $response->getContent());
    }

    public function test_a_story_without_videos_and_other_pages_get_no_frame_src(): void
    {
        $plain = $this->storyWith('<p>نص فقط</p>');
        $this->storyWith(VideoBlocks::placeholder(VideoProvider::YouTube, self::YT));

        foreach ([$plain, '/ar', '/en', '/ar/search?q=x'] as $url) {
            $this->assertArrayNotHasKey('frame-src', $this->directives($this->get($url)->assertOk()), $url);
        }
    }

    public function test_the_video_story_policy_differs_from_a_plain_story_by_frame_src_alone(): void
    {
        $mask = fn (array $d) => array_map(fn (string $s) => preg_replace("/'nonce-[A-Za-z0-9]+'/", "'nonce-X'", $s), $d);

        $plain = $mask($this->directives($this->get($this->storyWith('<p>a</p>'))));
        $video = $mask($this->directives($this->get($this->storyWith(VideoBlocks::placeholder(VideoProvider::Vimeo, '123456789')))));

        $this->assertSame('https://player.vimeo.com', $video['frame-src']);
        unset($video['frame-src']);
        $this->assertSame($plain, $video, 'no script, style or connect source widens');
    }

    public function test_a_placeholder_that_bypassed_the_sanitizer_still_renders_nothing_unsafe(): void
    {
        // Written straight to the column with a query (no mutator): the page reads and validates it again.
        $story = $this->makeStory(Locale::En, attributes: ['body' => '<p>a</p>']);
        $story->newQuery()->whereKey($story->getKey())->update([
            'body' => '<p>a</p><div data-type="customBlock" data-id="video" data-config="{&quot;url&quot;:&quot;https://evil.example/x&quot;}"></div>',
        ]);

        $response = $this->get($story->url())->assertOk();

        $this->assertStringNotContainsString('evil.example', $response->getContent());
        $this->assertArrayNotHasKey('frame-src', $this->directives($response));
    }
}
