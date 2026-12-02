<?php

namespace Tests\Feature\Site;

use App\Enums\Locale;
use App\Models\Tag;
use App\Models\TagTranslation;
use App\Services\SiteSettings;
use App\Services\TopEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Site\Services\MakesStories;
use Tests\TestCase;

/** "الحدث الأبرز": the banner under Most Read on the home page, leading to one keyword's stories. */
class TopEventBannerTest extends TestCase
{
    use MakesStories, RefreshDatabase;

    private Tag $tag;

    protected function setUp(): void
    {
        parent::setUp();
        $this->disableSiteCache();

        $this->tag = Tag::query()->create();
        TagTranslation::query()->create(['tag_id' => $this->tag->id, 'locale' => 'ar', 'name' => 'كأس العالم', 'slug' => 'كأس-العالم']);
        TagTranslation::query()->create(['tag_id' => $this->tag->id, 'locale' => 'en', 'name' => 'World Cup', 'slug' => 'world-cup']);
    }

    private function configure(bool $on = true, ?string $titleAr = null, ?string $titleEn = null): void
    {
        $settings = app(SiteSettings::class);
        $settings->set(TopEvent::ENABLED, $on ? '1' : null);
        $settings->set(TopEvent::TAG, (string) $this->tag->id);
        $settings->set(TopEvent::titleKey(Locale::Ar), $titleAr);
        $settings->set(TopEvent::titleKey(Locale::En), $titleEn);
    }

    private function taggedStory(Locale $locale = Locale::Ar, array $translation = []): void
    {
        $this->story($translation, locale: $locale)->article->tags()->attach($this->tag);
    }

    public function test_the_banner_sits_under_most_read_and_leads_to_the_tag_page(): void
    {
        $this->taggedStory();
        $this->addViews($this->story(['title' => 'Popular']), 50);
        $this->configure(titleAr: 'مونديال 2026');

        $html = $this->get('/ar')->assertOk()->getContent();

        $this->assertStringContainsString('<a class="top-event" href="'.route('tag', ['locale' => 'ar', 'slug' => 'كأس-العالم']).'">', $html);
        $this->assertStringContainsString('مونديال 2026', $html);
        $this->assertStringContainsString(__('layout.top_event', [], 'ar'), $html);
        $this->assertGreaterThan(strpos($html, 'id="panel-most-read"'), strpos($html, 'class="top-event"'));
    }

    public function test_without_a_title_the_tags_name_is_used(): void
    {
        $this->taggedStory(Locale::En);
        $this->configure();

        $this->get('/en')->assertSee('<span class="top-event__title">World Cup</span>', false);
    }

    public function test_it_shows_even_before_there_is_a_most_read_list(): void
    {
        $this->taggedStory();
        $this->configure();

        $this->get('/ar')->assertSee('class="top-event"', false)->assertDontSee('id="panel-most-read"', false);
    }

    public function test_it_hides_when_off_without_a_tag_or_without_stories_in_that_language(): void
    {
        $this->taggedStory(Locale::Ar);

        $this->get('/ar')->assertDontSee('class="top-event"', false);

        $this->configure(on: false);
        $this->get('/ar')->assertDontSee('class="top-event"', false);

        $this->configure();
        $this->get('/ar')->assertSee('class="top-event"', false);
        // No English story under the tag: the English home page would lead to an empty page.
        $this->get('/en')->assertDontSee('class="top-event"', false);

        app(SiteSettings::class)->set(TopEvent::TAG, '999999');
        $this->get('/ar')->assertDontSee('class="top-event"', false);
    }

    public function test_turning_it_off_takes_effect_on_the_next_page_despite_the_cache(): void
    {
        config(['site.cache.home' => 600, 'site.cache.settings' => 600]);
        $this->taggedStory();
        $this->configure();
        $this->get('/ar')->assertSee('class="top-event"', false);

        $this->configure(on: false);

        $this->get('/ar')->assertDontSee('class="top-event"', false);
    }
}
