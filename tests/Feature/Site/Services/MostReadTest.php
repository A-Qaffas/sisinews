<?php

namespace Tests\Feature\Site\Services;

use App\Enums\Locale;
use App\Enums\TranslationStatus;
use App\Models\ArticleTranslation;
use App\Services\MostRead;
use App\Services\ReadRanking;
use App\Support\SiteDay;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The site's Most Read: rolling last 24 hours (hourly buckets), stories published in the last 3 days, per language. */
class MostReadTest extends TestCase
{
    use MakesStories, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->disableSiteCache();
        $this->travelTo(now()->utc()->setTime(12, 30));
    }

    /** @return list<string> */
    private function titles(Locale $locale = Locale::Ar, int $limit = 5): array
    {
        return app(MostRead::class)->forLocale($locale, $limit)->pluck('title')->all();
    }

    /** One bucket older than the window (for a story nobody ranks) puts the ranking on the hourly rows. */
    private function hourlyHistory(): void
    {
        $this->addHourlyViews($this->story(['title' => 'Last week', 'published_at' => now()->subDays(6)]), 1, now()->subHours(30));
    }

    public function test_ranks_by_reads_in_the_rolling_last_24_hours(): void
    {
        $this->hourlyHistory();
        $steady = $this->story(['title' => 'Steady', 'published_at' => now()->subDays(2)]);
        $spike = $this->story(['title' => 'Spike', 'published_at' => now()->subDays(2)]);
        $faded = $this->story(['title' => 'Faded', 'published_at' => now()->subDays(2)]);

        // Steady: 3 x 10 = 30 across the window beats Spike's single 25.
        foreach ([0, 10, 23] as $hoursAgo) {
            $this->addHourlyViews($steady, 10, now()->subHours($hoursAgo));
        }
        $this->addHourlyViews($spike, 25);
        // 24 hours ago (12:30 yesterday) is in the 12:00 bucket, the first one outside the window.
        $this->addHourlyViews($faded, 1000, now()->subHours(24));
        $this->addHourlyViews($faded, 2, now()->subHours(23));

        $this->assertSame(['Steady', 'Spike', 'Faded'], $this->titles());
        $this->assertSame([$steady->id => 30, $spike->id => 25, $faded->id => 2], app(ReadRanking::class)->last24Hours(Locale::Ar));
    }

    public function test_daily_rows_are_ignored_once_the_hourly_rows_cover_the_window(): void
    {
        $this->hourlyHistory();
        $daily = $this->story(['title' => 'Daily only']);
        $hourly = $this->story(['title' => 'Hourly']);
        $this->addViews($daily, 500);
        $this->addHourlyViews($hourly, 1);

        $this->assertSame(['Hourly'], $this->titles());
    }

    public function test_right_after_deploy_it_falls_back_to_the_daily_rows_of_today_and_yesterday(): void
    {
        $today = $this->story(['title' => 'Today']);
        $yesterday = $this->story(['title' => 'Yesterday', 'published_at' => now()->subDays(2)]);
        $older = $this->story(['title' => 'Two days ago', 'published_at' => now()->subDays(2)]);
        $this->addViews($today, 5, SiteDay::today());
        $this->addViews($yesterday, 9, SiteDay::daysAgo(1));
        $this->addViews($older, 50, SiteDay::daysAgo(2));
        // Hourly rows written since the deploy (all inside the window) are not enough on their own.
        $this->addHourlyViews($today, 1, now()->subHours(3));

        $this->assertFalse(ReadRanking::hourlyCoversWindow());
        $this->assertSame(['Yesterday', 'Today'], $this->titles());

        // A day later the hourly rows reach back past the window and take over.
        $this->travel(22)->hours();
        $this->assertTrue(ReadRanking::hourlyCoversWindow());
        $this->addHourlyViews($yesterday, 1);
        $this->assertSame(['Yesterday'], $this->titles());
    }

    public function test_only_stories_published_in_the_last_three_days_count(): void
    {
        $this->hourlyHistory();
        $old = $this->story(['title' => 'Old', 'published_at' => now()->subHours(73)]);
        $fresh = $this->story(['title' => 'Fresh', 'published_at' => now()->subHours(71)]);
        $this->addHourlyViews($old, 50);
        $this->addHourlyViews($fresh, 1);

        $this->assertSame(['Fresh'], $this->titles());
    }

    public function test_only_visible_stories_in_the_requested_language_are_ranked(): void
    {
        $this->hourlyHistory();
        $visible = $this->story(['title' => 'Visible']);
        $draft = $this->story(['title' => 'Draft', 'status' => TranslationStatus::Draft, 'published_at' => null]);
        $archived = $this->story(['title' => 'Archived', 'status' => TranslationStatus::Archived]);
        $scheduled = $this->story(['title' => 'Scheduled', 'published_at' => now()->addDay()]);
        $english = $this->story(['title' => 'English'], locale: Locale::En);
        $deleted = $this->story(['title' => 'Deleted shell']);
        $deleted->article->delete();

        foreach ([$visible, $draft, $archived, $scheduled, $english, $deleted] as $t) {
            $this->addHourlyViews($t, 50);
        }

        $this->assertSame(['Visible'], $this->titles(Locale::Ar));
        $this->assertSame(['English'], $this->titles(Locale::En));
    }

    public function test_returns_at_most_the_limit_with_card_relations_loaded(): void
    {
        $this->hourlyHistory();
        foreach (range(1, 4) as $i) {
            $this->addHourlyViews($this->story(['title' => "Story {$i}"]), $i);
        }

        $top = app(MostRead::class)->forLocale(Locale::Ar, limit: 2);

        $this->assertSame(['Story 4', 'Story 3'], $top->pluck('title')->all());

        $first = $top->first();
        $this->assertTrue($first->relationLoaded('article'));
        $this->assertTrue($first->article->relationLoaded('category'));
        $this->assertTrue($first->article->category->relationLoaded('translations'));
        $this->assertTrue($first->article->relationLoaded('author'));
    }

    public function test_a_tie_is_broken_by_the_newer_story(): void
    {
        $this->hourlyHistory();
        $older = $this->story(['title' => 'Older', 'published_at' => now()->subHours(20)]);
        $newer = $this->story(['title' => 'Newer', 'published_at' => now()->subHours(2)]);
        $this->addHourlyViews($older, 5);
        $this->addHourlyViews($newer, 5);

        $this->assertSame(['Newer', 'Older'], $this->titles());
    }

    public function test_nothing_viewed_yet_gives_an_empty_list(): void
    {
        $this->story();

        $this->assertSame([], $this->titles());
    }

    public function test_the_ranking_is_cached_but_unpublished_stories_still_drop_out(): void
    {
        config(['site.cache.most_read' => 300]);
        $this->hourlyHistory();
        $stays = $this->story(['title' => 'Stays']);
        $goes = $this->story(['title' => 'Goes']);
        $this->addHourlyViews($stays, 5);
        $this->addHourlyViews($goes, 9);

        $service = app(MostRead::class);
        $service->forLocale(Locale::Ar);

        $rankingQueries = $this->queriesTouching('_views', function () use ($service, $goes, &$titles) {
            ArticleTranslation::query()->whereKey($goes->id)->update(['status' => TranslationStatus::Archived->value]);
            $titles = $service->forLocale(Locale::Ar)->pluck('title')->all();
        });

        $this->assertSame([], $rankingQueries, 'the aggregate query must not run again inside the cache window');
        $this->assertSame(['Stays'], $titles);
    }
}
