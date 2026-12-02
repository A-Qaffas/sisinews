<?php

namespace Tests\Feature\Site;

use App\Enums\Locale;
use App\Enums\TranslationStatus;
use App\Models\Tag;
use App\Models\TagTranslation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Site\Services\MakesStories;
use Tests\TestCase;

class TagPageTest extends TestCase
{
    use MakesStories, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->disableSiteCache();
    }

    private function tag(?string $ar = 'كأس العالم', ?string $en = 'World Cup'): Tag
    {
        $tag = Tag::query()->create();
        foreach (['ar' => $ar, 'en' => $en] as $locale => $name) {
            if ($name !== null) {
                TagTranslation::query()->create(['tag_id' => $tag->id, 'locale' => $locale, 'name' => $name, 'slug' => str_replace(' ', '-', mb_strtolower($name))]);
            }
        }

        return $tag->load('translations');
    }

    private function tagged(Tag $tag, array $translation, Locale $locale = Locale::Ar)
    {
        $story = $this->story($translation, locale: $locale);
        $story->article->tags()->attach($tag);

        return $story;
    }

    public function test_it_lists_the_tags_visible_stories_in_the_page_language_newest_first(): void
    {
        $tag = $this->tag();
        $this->tagged($tag, ['title' => 'Older match', 'published_at' => now()->subDay()]);
        $this->tagged($tag, ['title' => 'Newest match', 'published_at' => now()->subHour()]);
        $this->tagged($tag, ['title' => 'Draft match', 'status' => TranslationStatus::Draft, 'published_at' => null]);
        $this->tagged($tag, ['title' => 'English match'], Locale::En);
        $this->story(['title' => 'Untagged story']);

        $this->get('/ar/tag/كأس-العالم')
            ->assertOk()
            ->assertSee('<h1 class="section-title sn-page-title">كأس العالم</h1>', false)
            ->assertSeeInOrder(['Newest match', 'Older match'])
            ->assertDontSee('Draft match')
            ->assertDontSee('English match')
            ->assertDontSee('Untagged story')
            ->assertSee('<link rel="canonical" href="'.route('tag', ['locale' => 'ar', 'slug' => 'كأس-العالم']).'">', false)
            ->assertDontSee('noindex');
    }

    public function test_it_paginates_twelve_a_page_and_404s_past_the_end(): void
    {
        $tag = $this->tag();
        foreach (range(1, 13) as $i) {
            $this->tagged($tag, ['title' => "Match {$i}", 'published_at' => now()->subMinutes($i)]);
        }

        $this->get('/ar/tag/كأس-العالم?page=2')->assertOk()->assertSee('Match 13')->assertDontSee('Match 12<');
        $this->get('/ar/tag/كأس-العالم?page=3')->assertNotFound();
    }

    public function test_an_unknown_tag_is_a_404_and_the_other_languages_slug_redirects(): void
    {
        $this->tag();

        $this->get('/ar/tag/no-such-tag')->assertNotFound();
        $this->get('/ar/tag/world-cup')->assertRedirect(route('tag', ['locale' => 'ar', 'slug' => 'كأس-العالم']))->assertStatus(301);
    }

    public function test_a_tag_named_only_in_arabic_still_has_an_english_page_kept_out_of_search(): void
    {
        $tag = $this->tag(en: null);
        $this->tagged($tag, ['title' => 'English story'], Locale::En);

        $this->get('/en/tag/كأس-العالم')->assertOk()->assertSee('English story')->assertSee('noindex, follow', false);
    }

    public function test_a_tag_without_stories_says_so(): void
    {
        $this->tag();

        $this->get('/en/tag/world-cup')->assertOk()->assertSee(__('article.tag_page.empty_title', [], 'en'));
    }

    public function test_tags_on_a_story_link_to_their_pages(): void
    {
        $tag = $this->tag();
        $story = $this->tagged($tag, ['title' => 'Tagged story']);

        $this->get($story->url())
            ->assertOk()
            ->assertSee('<a href="'.route('tag', ['locale' => 'ar', 'slug' => 'كأس-العالم']).'" rel="tag">كأس العالم</a>', false);
    }
}
