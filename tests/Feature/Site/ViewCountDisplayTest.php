<?php

namespace Tests\Feature\Site;

use App\Enums\Locale;
use App\Support\ViewCount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Site\Services\MakesStories;
use Tests\TestCase;

/** Read counts: compact formatting (staff panel) and, since 2026-12-03, never on a public page. */
class ViewCountDisplayTest extends TestCase
{
    use MakesStories, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->disableSiteCache();
    }

    /** @return array<string, array{0: int, 1: string, 2: string}> */
    public static function counts(): array
    {
        return [
            'zero' => [0, '0', '0'],
            'under a thousand' => [950, '950', '950'],
            'a thousand' => [1000, '1K', '1 ألف'],
            'one decimal' => [1234, '1.2K', '1.2 ألف'],
            'rounds down' => [1299, '1.2K', '1.2 ألف'],
            'no trailing zero' => [5000, '5K', '5 ألف'],
            'tens of thousands' => [12_345, '12K', '12 ألف'],
            'just under a million' => [999_999, '999K', '999 ألف'],
            'millions' => [2_500_000, '2.5M', '2.5 مليون'],
        ];
    }

    #[DataProvider('counts')]
    public function test_counts_are_compact_in_each_language(int $views, string $en, string $ar): void
    {
        $this->assertSame($en, ViewCount::compact($views, Locale::En));
        $this->assertSame($ar, ViewCount::compact($views, Locale::Ar));
    }

    public function test_the_full_count_reads_naturally(): void
    {
        $this->assertSame('1 view', ViewCount::full(1, Locale::En));
        $this->assertSame('1,234 views', ViewCount::full(1234, Locale::En));
        $this->assertSame('1,234 مشاهدة', ViewCount::full(1234, Locale::Ar));
    }

    /**
     * Newsroom, 2026-12-03: readers no longer see read counts anywhere. The total is still kept (Most read, the
     * staff story list and dashboard), it just never reaches a public page.
     */
    public function test_public_pages_never_show_read_counts(): void
    {
        $ar = $this->story(['title' => 'Widely read']);
        $this->addViews($ar, 1234);
        $en = $this->story(['title' => 'Counted story'], locale: Locale::En);
        $this->addViews($en, 2500);
        $slug = $ar->article->category->translate(Locale::Ar)->slug;

        $pages = [
            '/ar',
            '/en',
            $ar->url(),
            $en->url(),
            route('category', ['locale' => 'ar', 'slug' => $slug]),
        ];

        foreach ($pages as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            $this->assertStringNotContainsString('view-count', $html, $url);
            foreach (['1,234', '1.2 ألف', '2,500', '2.5K', 'مشاهدة', ' views'] as $needle) {
                $this->assertStringNotContainsString($needle, $html, "{$url} shows \"{$needle}\"");
            }
        }

        // Still counted when the page's script reports the read.
        $this->post('/ar/seen', ['story' => $ar->id], ['User-Agent' => 'Mozilla/5.0 Chrome/126.0'])->assertNoContent();
        $this->assertSame(1235, $ar->fresh()->view_count);
    }

    public function test_the_migration_backfills_the_total_from_the_daily_rows(): void
    {
        $story = $this->story();
        DB::table('article_daily_views')->insert([
            ['article_translation_id' => $story->id, 'day' => now()->subDay()->toDateString(), 'views' => 7],
            ['article_translation_id' => $story->id, 'day' => now()->toDateString(), 'views' => 5],
        ]);
        $migration = require database_path('migrations/2026_12_02_100000_add_view_count_to_article_translations.php');

        $migration->down();
        $this->assertFalse(Schema::hasColumn('article_translations', 'view_count'));
        $migration->up();

        $this->assertSame(12, (int) DB::table('article_translations')->where('id', $story->id)->value('view_count'));
    }
}
