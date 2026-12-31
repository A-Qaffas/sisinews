<?php

namespace Tests\Feature\Admin;

use App\Enums\Locale;
use App\Enums\TranslationStatus;
use App\Filament\Widgets\DailyReadsChart;
use App\Filament\Widgets\DailyVisitorsChart;
use App\Filament\Widgets\MostReadStories;
use App\Filament\Widgets\ReadershipStats;
use App\Filament\Widgets\TopSectionsAndWriters;
use App\Models\Article;
use App\Models\ArticleTranslation;
use App\Models\User;
use App\Services\MostRead;
use App\Services\SiteAnalytics;
use App\Support\SiteDay;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

class ReadershipDashboardTest extends AdminTestCase
{
    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        config(['site.cache' => array_map(fn () => 0, config('site.cache'))]);
        $this->travelTo(now()->utc()->setTime(12, 30));
        $this->editor = User::factory()->editor()->create(['name' => 'Mona Writer']);
        $this->actingAs($this->editor);
    }

    /** A story live in both languages, published $hoursAgo. @return array{ar: ArticleTranslation, en: ArticleTranslation} */
    private function bilingual(string $title, int $hoursAgo = 2, ?User $author = null): array
    {
        $article = Article::factory()->create(['author_id' => ($author ?? $this->editor)->id]);
        $versions = [];
        foreach ([Locale::Ar, Locale::En] as $locale) {
            $factory = $locale === Locale::Ar ? ArticleTranslation::factory()->arabic() : ArticleTranslation::factory();
            $versions[$locale->value] = $factory->status(TranslationStatus::Published)
                ->create(['article_id' => $article->id, 'title' => "{$title} {$locale->value}", 'published_at' => now()->subHours($hoursAgo)])
                ->fresh();
        }

        return $versions;
    }

    private function hourly(ArticleTranslation $t, int $views, int $hoursAgo = 0): void
    {
        DB::table('article_hourly_views')->insert([
            'article_translation_id' => $t->id,
            'hour' => now()->utc()->startOfHour()->subHours($hoursAgo)->toDateTimeString(),
            'views' => $views,
        ]);
    }

    private function daily(ArticleTranslation $t, int $views, int $daysAgo = 0): void
    {
        DB::table('article_daily_views')->insert(['article_translation_id' => $t->id, 'day' => SiteDay::daysAgo($daysAgo), 'views' => $views]);
    }

    public function test_the_24_hour_tab_is_exactly_the_sites_most_read_list(): void
    {
        $old = $this->bilingual('Old', 24 * 6);
        $this->hourly($old['ar'], 1, 30); // hourly history reaches past the window
        $stories = [];
        foreach (range(1, 7) as $i) {
            $stories[$i] = $this->bilingual("Story {$i}", $i);
            $this->hourly($stories[$i]['ar'], 10 * $i);
            $this->hourly($stories[$i]['en'], 100 - $i, 5);
        }
        $this->hourly($old['ar'], 5000); // published 6 days ago: out of the site's list

        $rows = Livewire::test(MostReadStories::class)->instance()->stories();

        foreach (['ar', 'en'] as $lang) {
            $site = app(MostRead::class)->forLocale(Locale::from($lang))->pluck('title')->map(fn ($t) => substr($t, 0, -3))->all();
            $dashboard = collect($rows)->filter(fn ($r) => $r[$lang.'_rank'] !== null)->sortBy($lang.'_rank')
                ->map(fn ($r) => preg_replace('/ (ar|en)$/', '', $r['title']))->values()->all();
            $this->assertSame($site, $dashboard, "the {$lang} places match the site's {$lang} list");
        }

        // Story 7: 70 Arabic reads (place 1); its 93 English reads miss the English top five, so only the Arabic version is listed.
        $seven = collect($rows)->firstWhere('title', 'Story 7 ar');
        $this->assertSame(['ar' => 70, 'en' => null, 'ar_rank' => 1, 'en_rank' => null, 'total' => 70], array_intersect_key($seven, array_flip(['ar', 'en', 'ar_rank', 'en_rank', 'total'])));
        $this->assertNull(collect($rows)->firstWhere('title', 'Old ar'));
    }

    public function test_the_7_and_30_day_tabs_rank_stories_published_in_the_window_with_reads_per_language(): void
    {
        $recent = $this->bilingual('Recent', 24 * 3);
        $month = $this->bilingual('Month', 24 * 20);
        $ancient = $this->bilingual('Ancient', 24 * 45);
        $this->daily($recent['ar'], 30, 1);
        $this->daily($recent['en'], 12, 0);
        $this->daily($month['ar'], 500, 15);
        $this->daily($ancient['ar'], 9000, 2);

        $widget = Livewire::test(MostReadStories::class)->call('setRange', '7d');
        $this->assertSame([['Recent en', 30, 12, 42]], array_map(fn ($r) => [$r['title'], $r['ar'], $r['en'], $r['total']], $widget->instance()->stories()));
        $widget->assertSee('Recent en')->assertDontSee('Ancient');

        $widget->call('setRange', '30d');
        $this->assertSame(['Month en', 'Recent en'], array_column($widget->instance()->stories(), 'title'));
    }

    public function test_the_stats_compare_with_the_previous_period_and_wait_for_visitors(): void
    {
        $story = $this->bilingual('Any', 24 * 50);
        $this->daily($story['ar'], 120, 0);
        $this->daily($story['ar'], 70, 3);   // last 7 complete days
        $this->daily($story['en'], 30, 5);
        $this->daily($story['ar'], 50, 10);  // the 7 days before
        $this->daily($story['ar'], 1, 20);   // history reaches back past the 7-day comparison, not the 30-day one

        $stats = collect(invade(Livewire::test(ReadershipStats::class)->instance())->getStats())
            ->mapWithKeys(fn ($stat) => [(string) $stat->getLabel() => [(string) $stat->getValue(), (string) $stat->getDescription()]]);

        $this->assertSame('120', $stats['Reads today'][0]);
        $this->assertSame(['100', '+100% vs. the 7 days before'], $stats['Reads, last 7 days']);
        $this->assertSame(['151', 'Comparison once 30 days of earlier reads exist'], $stats['Reads, last 30 days']);
        $this->assertSame(['—', 'Counting starts with the first visit after this update'], $stats['Visitors today']);
        $this->assertSame('—', $stats['Visitors, last 7 days'][0]);

        DB::table('site_daily_traffic')->insert([
            ['day' => SiteDay::today(), 'locale' => 'ar', 'page_views' => 40, 'visitors' => 11],
            ['day' => SiteDay::today(), 'locale' => 'en', 'page_views' => 9, 'visitors' => 4],
        ]);
        $stats = collect(invade(Livewire::test(ReadershipStats::class)->instance())->getStats())
            ->mapWithKeys(fn ($stat) => [(string) $stat->getLabel() => [(string) $stat->getValue(), (string) $stat->getDescription()]]);
        $this->assertSame('15', $stats['Visitors today'][0]);
        $this->assertStringStartsWith('Counted from', $stats['Visitors today'][1]);
    }

    public function test_numbers_are_not_compared_with_days_on_which_crawlers_were_counted(): void
    {
        $story = $this->bilingual('Any', 24 * 50);
        foreach ([0, 1, 3, 10, 20, 40, 61] as $daysAgo) {
            $this->daily($story['ar'], 50, $daysAgo);
        }
        $this->hourly($story['ar'], 1, 40);
        foreach (range(0, 9) as $daysAgo) {
            DB::table('site_daily_traffic')->insert(['day' => SiteDay::daysAgo($daysAgo), 'locale' => 'ar', 'page_views' => 9, 'visitors' => 4]);
        }
        $descriptions = fn () => collect(invade(Livewire::test(ReadershipStats::class)->instance())->getStats())
            ->mapWithKeys(fn ($stat) => [(string) $stat->getLabel() => (string) $stat->getDescription()]);
        $note = 'earlier numbers included bots';

        config(['site.real_readers_since' => SiteDay::today()]);
        foreach ($descriptions() as $label => $text) {
            $this->assertStringContainsString($note, $text, $label);
        }
        $this->assertStringContainsString($note, (string) Livewire::test(DailyVisitorsChart::class)->instance()->getDescription());
        $this->assertStringContainsString($note, (string) Livewire::test(DailyReadsChart::class)->instance()->getDescription());

        // The notes go away by themselves once a comparison no longer reaches back that far.
        config(['site.real_readers_since' => SiteDay::daysAgo(14)]);
        $now = $descriptions();
        $this->assertStringContainsString('vs. yesterday by this hour', $now['Reads today']);
        $this->assertStringContainsString('vs. the 7 days before', $now['Reads, last 7 days']);
        $this->assertStringContainsString($note, $now['Reads, last 30 days']);
        $this->assertStringContainsString('Yesterday:', $now['Visitors today']);
        $this->assertSame('Daily visitors added up', $now['Visitors, last 7 days']);
    }

    public function test_reads_today_compare_with_yesterday_by_the_same_hour_once_hourly_rows_exist(): void
    {
        $story = $this->bilingual('Any', 24 * 50);
        $this->daily($story['ar'], 60, 0);
        // Yesterday (Cairo) began at 22:00 UTC the day before yesterday; buckets before it prove the history.
        $this->hourly($story['ar'], 1, 40);
        $this->hourly($story['ar'], 30, 26); // yesterday 10:00 UTC, before this hour yesterday
        $this->hourly($story['ar'], 99, 23); // yesterday 13:00 UTC, after it

        $stats = collect(invade(Livewire::test(ReadershipStats::class)->instance())->getStats())
            ->mapWithKeys(fn ($stat) => [(string) $stat->getLabel() => (string) $stat->getDescription()]);

        $this->assertSame('+100% vs. yesterday by this hour', $stats['Reads today']);
    }

    public function test_the_reads_chart_has_30_days_and_a_line_per_language(): void
    {
        $story = $this->bilingual('Any', 24 * 50);
        $this->daily($story['ar'], 7, 0);
        $this->daily($story['en'], 3, 29);
        $this->daily($story['en'], 1000, 30); // outside

        $data = invade(Livewire::test(DailyReadsChart::class)->instance())->getData();

        $this->assertCount(30, $data['labels']);
        $this->assertSame(7, $data['datasets'][0]['data'][29]);
        $this->assertSame(3, $data['datasets'][1]['data'][0]);
        $this->assertSame(10, array_sum($data['datasets'][0]['data']) + array_sum($data['datasets'][1]['data']));
    }

    public function test_the_visitors_chart_starts_on_the_first_counted_day(): void
    {
        DB::table('site_daily_traffic')->insert([
            ['day' => SiteDay::daysAgo(2), 'locale' => 'ar', 'page_views' => 20, 'visitors' => 5],
            ['day' => SiteDay::today(), 'locale' => 'en', 'page_views' => 8, 'visitors' => 2],
        ]);

        $data = invade(Livewire::test(DailyVisitorsChart::class)->instance())->getData();

        $this->assertCount(3, $data['labels']);
        $this->assertSame([5, 0, 2], $data['datasets'][0]['data']);
        $this->assertSame([20, 0, 8], $data['datasets'][1]['data']);
    }

    public function test_top_sections_and_writers_for_7_or_30_days(): void
    {
        $other = User::factory()->journalist()->create(['name' => 'Omar Reporter']);
        $mine = $this->bilingual('Mine', 24 * 50);
        $theirs = $this->bilingual('Theirs', 24 * 50, $other);
        $this->daily($mine['ar'], 10, 1);
        $this->daily($theirs['en'], 25, 20);

        $widget = Livewire::test(TopSectionsAndWriters::class);
        $writers = fn () => invade($widget->instance())->getViewData()['lists']['Top writers'];

        $this->assertSame([['name' => 'Mona Writer', 'reads' => 10]], $writers());
        $widget->call('setDays', 30);
        $this->assertSame([['name' => 'Omar Reporter', 'reads' => 25], ['name' => 'Mona Writer', 'reads' => 10]], $writers());
        $widget->assertSee('Omar Reporter');

        $sections = invade($widget->instance())->getViewData()['lists']['Top sections'];
        $this->assertCount(2, $sections);
        $this->assertSame(25, $sections[0]['reads']);
    }

    public function test_writers_carry_their_arabic_names_in_an_arabic_panel(): void
    {
        $named = User::factory()->journalist()->create(['name' => 'Hadeer Ahmed', 'name_ar' => 'هدير أحمد']);
        $latinOnly = User::factory()->journalist()->create(['name' => 'Latin Only', 'name_ar' => null]);
        $this->daily($this->bilingual('A', 24 * 5, $named)['ar'], 9, 1);
        $this->daily($this->bilingual('B', 24 * 5, $latinOnly)['ar'], 4, 1);

        $this->assertSame(['هدير أحمد', 'Latin Only'], array_column(app(SiteAnalytics::class)->topWriters(7, Locale::Ar), 'name'));
        $this->assertSame(['Hadeer Ahmed', 'Latin Only'], array_column(app(SiteAnalytics::class)->topWriters(7, Locale::En), 'name'));
    }

    public function test_the_dashboard_renders_every_readership_widget_for_an_admin(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $story = $this->bilingual('Shown', 3);
        $this->daily($story['ar'], 5);

        $this->get('/admin')->assertOk()
            ->assertSeeLivewire(ReadershipStats::class)
            ->assertSeeLivewire(DailyReadsChart::class)
            ->assertSeeLivewire(DailyVisitorsChart::class)
            ->assertSeeLivewire(MostReadStories::class)
            ->assertSeeLivewire(TopSectionsAndWriters::class);

        foreach ([ReadershipStats::class, DailyReadsChart::class, DailyVisitorsChart::class, MostReadStories::class, TopSectionsAndWriters::class] as $widget) {
            Livewire::test($widget)->assertOk();
        }
        Livewire::test(MostReadStories::class)->assertSee('Shown ar')->assertSee('Most read');
    }
}
