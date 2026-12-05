<?php

namespace Tests\Feature\Console;

use App\Models\ArticleTranslation;
use App\Support\SiteDay;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PruneAnalyticsCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_keeps_eight_days_of_hourly_reads_and_two_days_of_visitor_hashes(): void
    {
        $this->travelTo(now()->utc()->setTime(3, 17));
        $t = ArticleTranslation::factory()->published()->create();
        $hour = fn (int $hoursAgo) => now()->utc()->startOfHour()->subHours($hoursAgo)->toDateTimeString();
        DB::table('article_hourly_views')->insert([
            ['article_translation_id' => $t->id, 'hour' => $hour(8 * 24 + 1), 'views' => 3],
            ['article_translation_id' => $t->id, 'hour' => $hour(8 * 24 - 1), 'views' => 4],
            ['article_translation_id' => $t->id, 'hour' => $hour(0), 'views' => 5],
        ]);
        DB::table('article_daily_views')->insert(['article_translation_id' => $t->id, 'day' => SiteDay::daysAgo(40), 'views' => 9]);
        DB::table('site_daily_visitors')->insert([
            ['day' => SiteDay::daysAgo(2), 'hash' => str_repeat('a', 64)],
            ['day' => SiteDay::daysAgo(1), 'hash' => str_repeat('b', 64)],
            ['day' => SiteDay::today(), 'hash' => str_repeat('c', 64)],
        ]);
        DB::table('site_daily_traffic')->insert(['day' => SiteDay::daysAgo(40), 'locale' => 'ar', 'page_views' => 10, 'visitors' => 4]);

        $this->artisan('sisi:prune-analytics')->assertSuccessful();

        $this->assertSame([4, 5], DB::table('article_hourly_views')->orderBy('hour')->pluck('views')->map(fn ($v) => (int) $v)->all());
        $this->assertSame([str_repeat('b', 64), str_repeat('c', 64)], DB::table('site_daily_visitors')->orderBy('hash')->pluck('hash')->all());
        $this->assertSame(1, DB::table('article_daily_views')->count(), 'daily reads are kept for good');
        $this->assertSame(1, DB::table('site_daily_traffic')->count(), 'daily traffic is kept for good');
    }

    public function test_it_is_scheduled_daily(): void
    {
        $events = collect(app(Schedule::class)->events())->filter(fn ($event) => str_contains((string) $event->command, 'sisi:prune-analytics'));

        $this->assertCount(1, $events);
        $this->assertSame('17 3 * * *', $events->first()->expression);
    }
}
