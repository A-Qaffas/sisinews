<?php

namespace Tests\Feature\Site;

use App\Enums\Locale;
use App\Models\Article;
use App\Models\Category;
use App\Services\SiteNavigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Feature\Site\Concerns\MakesStories;
use Tests\TestCase;

/** The temporary AdSense re-review switches: site.index_english and site.nav_min_stories. */
class AdsenseReviewSettingsTest extends TestCase
{
    use MakesStories, RefreshDatabase;

    public function test_english_pages_are_noindex_while_english_is_kept_out_of_search(): void
    {
        config(['site.index_english' => false]);
        $story = $this->makeStory(Locale::En, attributes: ['title' => 'English story']);
        $arabic = $this->makeStory(Locale::Ar, attributes: ['title' => 'خبر عربي']);

        $this->get('/en')->assertOk()->assertSee('<meta name="robots" content="noindex, follow">', false);
        $this->get($story->url())->assertOk()->assertSee('<meta name="robots" content="noindex, follow">', false);
        $this->get('/ar')->assertOk()->assertDontSee('noindex', false)->assertSee('max-image-preview:large', false);
        $this->get($arabic->url())->assertOk()->assertDontSee('noindex', false);
    }

    public function test_english_pages_are_indexable_again_when_switched_back(): void
    {
        config(['site.index_english' => true]);

        $this->get('/en')->assertOk()->assertDontSee('noindex', false)->assertSee('max-image-preview:large', false);
    }

    public function test_both_sitemaps_leave_out_english_while_it_is_kept_out_of_search(): void
    {
        config(['site.index_english' => false]);
        $article = Article::factory()->create();
        $en = $this->makeStory(Locale::En, article: $article);
        $ar = $this->makeStory(Locale::Ar, article: $article);

        $this->get('/sitemap.xml')->assertOk()
            ->assertSee($ar->url(), false)
            ->assertDontSee($en->url(), false)
            ->assertDontSee('/en', false)
            ->assertDontSee('hreflang', false);
        $this->get('/news-sitemap.xml')->assertOk()
            ->assertSee($ar->url(), false)
            ->assertDontSee($en->url(), false);
    }

    public function test_a_section_with_too_few_stories_stays_out_of_the_navigation(): void
    {
        config(['site.nav_min_stories' => 2]);
        $full = Category::factory()->create();
        $thin = Category::factory()->create();
        foreach ([1, 2] as $i) {
            $this->makeStory(Locale::Ar, article: Article::factory()->create(['category_id' => $full->id]));
        }
        $this->makeStory(Locale::Ar, article: Article::factory()->create(['category_id' => $thin->id]));
        Cache::flush();

        $slugs = array_column(app(SiteNavigation::class)->categories(Locale::Ar), 'slug');
        $this->assertContains('قسم-'.$full->id, $slugs);
        $this->assertNotContains('قسم-'.$thin->id, $slugs);
        // The section's own page still works.
        $this->get('/ar/category/قسم-'.$thin->id)->assertOk();
    }

    public function test_every_nav_section_shows_when_the_minimum_is_zero(): void
    {
        config(['site.nav_min_stories' => 0]);
        $empty = Category::factory()->create();
        Cache::flush();

        $this->get('/ar')->assertOk()->assertSee('/ar/category/'.rawurlencode('قسم-'.$empty->id).'"', false);
    }
}
