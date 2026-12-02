<?php

namespace Tests\Feature\Site;

use App\Enums\Locale;
use App\Enums\TranslationStatus;
use App\Models\Article;
use App\Services\BreakingNews;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Site\Services\MakesStories;
use Tests\TestCase;

class BreakingBarTest extends TestCase
{
    use MakesStories, RefreshDatabase;

    private function breaking(string $title, int $minutes = 60, array $translation = [], Locale $locale = Locale::Ar)
    {
        return $this->story(['title' => $title, ...$translation], ['is_breaking' => true, 'breaking_until' => now()->addMinutes($minutes)], $locale);
    }

    /** The bar's own markup on $url, or '' when there is none: the same headlines also appear in the page's lists. */
    private function bar(string $url = '/ar'): string
    {
        preg_match('/<aside class="breaking-bar".*?<\/aside>/s', $this->get($url)->assertOk()->getContent(), $match);

        return $match[0] ?? '';
    }

    public function test_the_bar_is_the_last_thing_on_every_page_and_never_a_moving_ticker(): void
    {
        $this->disableSiteCache();
        $story = $this->breaking('انفجار في المؤتمر');

        foreach (['/ar', $story->url(), '/ar/search?q=test', '/ar/live'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            $this->assertStringContainsString('class="breaking-bar"', $html, $url);
            $this->assertStringContainsString('href="'.e($story->url()).'"', $html);
            // After the footer: it sticks to the bottom of the window.
            $this->assertGreaterThan(strpos($html, '<footer'), strpos($html, 'class="breaking-bar"'), $url);
            $this->assertStringNotContainsString('ticker', $html);
        }
    }

    public function test_several_flags_at_once_show_the_newest_story(): void
    {
        $this->disableSiteCache();
        $this->breaking('Older flash', translation: ['published_at' => now()->subHour()]);
        $this->breaking('Newest flash', translation: ['published_at' => now()->subMinutes(2)]);

        $this->assertStringContainsString('Newest flash', $this->bar());
        $this->assertStringNotContainsString('Older flash', $this->bar());
    }

    public function test_hidden_stories_other_languages_and_flags_without_an_end_never_show(): void
    {
        $this->disableSiteCache();
        $this->breaking('Draft', translation: ['status' => TranslationStatus::Draft, 'published_at' => null]);
        $this->breaking('Scheduled', translation: ['published_at' => now()->addHour()]);
        $this->breaking('English only', locale: Locale::En);
        $this->breaking('Deleted shell')->article->delete();
        // Flagged before durations existed: no end time, so it no longer shows (the panel now always sets one).
        $this->story(['title' => 'No end'], ['is_breaking' => true, 'breaking_until' => null]);

        $this->assertNull(app(BreakingNews::class)->current(Locale::Ar));
        $this->assertSame('English only', app(BreakingNews::class)->current(Locale::En)?->title);
    }

    public function test_a_cached_bar_still_disappears_at_the_chosen_minute_and_hands_over_to_the_next_story(): void
    {
        config(['site.cache.breaking' => 3600]);
        $this->breaking('Runs 10 min', 10, ['published_at' => now()->subMinute()]);
        $this->breaking('Runs 30 min', 30, ['published_at' => now()->subMinutes(5)]);

        $this->assertStringContainsString('Runs 10 min', $this->bar());

        $this->travel(11)->minutes();
        $queries = $this->queriesTouching('articles', fn () => $this->assertStringContainsString('Runs 30 min', $this->bar()));
        $this->assertSame([], array_filter($queries, fn ($sql) => str_contains($sql, 'is_breaking')), 'served from the cache');

        $this->travel(20)->minutes();
        $this->get('/ar')->assertDontSee('class="breaking-bar"', false);
    }

    public function test_flagging_or_clearing_a_story_shows_at_once_despite_the_cache(): void
    {
        config(['site.cache.breaking' => 600]);
        $story = $this->story(['title' => 'Quiet story']);

        $this->get('/ar')->assertDontSee('class="breaking-bar"', false);

        $story->article->update(['is_breaking' => true, 'breaking_until' => now()->addHour()]);
        $this->get('/ar')->assertSee('class="breaking-bar"', false)->assertSee('Quiet story');

        $story->article->update(['is_breaking' => false, 'breaking_until' => null]);
        $this->get('/ar')->assertDontSee('class="breaking-bar"', false);
    }

    public function test_publishing_a_flagged_story_shows_it_at_once_despite_the_cache(): void
    {
        config(['site.cache.breaking' => 600]);
        $story = $this->breaking('Waiting for approval', translation: ['status' => TranslationStatus::InReview, 'published_at' => null]);

        $this->get('/ar')->assertDontSee('class="breaking-bar"', false);

        DB::transaction(fn () => $story->forceFill(['status' => TranslationStatus::Published, 'published_at' => now()->subSecond()])->save());
        $this->get('/ar')->assertSee('Waiting for approval');
    }

    public function test_the_reader_can_close_it_and_a_new_flag_brings_it_back(): void
    {
        $this->disableSiteCache();
        $story = $this->breaking('Closable');
        $article = Article::find($story->article_id);

        $html = $this->get('/ar')->getContent();
        $this->assertStringContainsString('data-breaking-close', $html);
        $this->assertStringContainsString('aria-label="'.__('layout.breaking_close', [], 'ar').'"', $html);
        $key = $story->id.':'.$article->breaking_until->getTimestamp();
        $this->assertStringContainsString('data-breaking-key="'.$key.'"', $html);

        // A new end time is a new key, so a bar the reader closed comes back.
        $article->update(['breaking_until' => now()->addHours(3)]);
        $this->assertStringNotContainsString('data-breaking-key="'.$key.'"', $this->get('/ar')->getContent());
    }

    public function test_the_inline_script_carries_the_pages_csp_nonce(): void
    {
        $this->disableSiteCache();
        $this->breaking('Nonce check');

        $response = $this->get('/ar');
        preg_match("/'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $nonce);

        $this->assertNotEmpty($nonce[1] ?? null);
        $response->assertSee('<script nonce="'.$nonce[1].'">try{var b=document.getElementById(\'breaking-bar\')', false);
    }

    public function test_error_pages_never_show_it(): void
    {
        $this->disableSiteCache();
        $this->breaking('Not on a 404');

        $this->get('/ar/no-such-page')->assertNotFound()->assertDontSee('class="breaking-bar"', false);
    }
}
