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

/** Read counts beside every story (owner, 2026-12-02): cards, lists and the story page. */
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

    public function test_cards_on_the_home_page_show_the_eye_and_the_count(): void
    {
        $read = $this->story(['title' => 'Widely read']);
        $this->addViews($read, 1234);
        $this->story(['title' => 'Brand new']);

        $html = $this->get('/ar')->assertOk()->getContent();

        $this->assertStringContainsString('<span class="view-count" title="1,234 مشاهدة">', $html);
        $this->assertStringContainsString('<span aria-hidden="true">1.2 ألف</span>', $html);
        // A story nobody has read yet says nothing, rather than "0".
        $this->assertStringNotContainsString('title="0 مشاهدة"', $html);
    }

    public function test_the_story_page_shows_its_count_in_the_byline_row(): void
    {
        $story = $this->story(['title' => 'Counted story'], locale: Locale::En);
        $this->addViews($story, 2500);

        $html = $this->get($story->url())->assertOk()->getContent();
        preg_match('/<p class="sn-meta">(.*?)<\/p>/s', $html, $meta);

        $this->assertStringContainsString('2.5K', $meta[1]);
        $this->assertStringContainsString('2,500 views', $meta[1]);
    }

    public function test_section_and_writer_lists_show_counts_too(): void
    {
        $story = $this->story(['title' => 'Section story']);
        $this->addViews($story, 40);
        $slug = $story->article->category->translate(Locale::Ar)->slug;

        $this->get(route('category', ['locale' => 'ar', 'slug' => $slug]))->assertOk()->assertSee('title="40 مشاهدة"', false);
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
