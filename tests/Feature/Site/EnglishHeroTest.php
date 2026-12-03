<?php

namespace Tests\Feature\Site;

use App\Enums\Locale;
use App\Models\Article;
use App\Models\ArticleTranslation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Site\Concerns\MakesStories;
use Tests\TestCase;

/**
 * The English edition's own hero picture (Article::hero_image_en, newsroom request 2026-12-03): when set, every place
 * an English reader sees the story's picture shows it; Arabic readers never do; when blank, nothing changes.
 */
class EnglishHeroTest extends TestCase
{
    use MakesStories, RefreshDatabase;

    private Article $article;

    private ArticleTranslation $arabic;

    private ArticleTranslation $english;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->article = Article::factory()->create([
            'hero_image' => 'articles/shared.jpg',
            'hero_image_en' => 'articles/english.jpg',
            'hero_caption_en' => 'The English picture caption',
            'is_featured' => true,
        ]);
        $this->arabic = $this->makeStory(Locale::Ar, attributes: ['hero_caption' => 'تعليق الصورة المشتركة'], article: $this->article);
        $this->english = $this->makeStory(Locale::En, attributes: ['hero_caption' => 'Translated caption of the shared picture'], article: $this->article);
    }

    public function test_the_helper_picks_the_override_for_english_only(): void
    {
        $this->assertSame('articles/english.jpg', $this->english->heroImage());
        $this->assertSame('The English picture caption', $this->english->heroCaption());
        $this->assertSame('articles/shared.jpg', $this->arabic->heroImage());
        $this->assertSame('تعليق الصورة المشتركة', $this->arabic->heroCaption());

        $this->article->update(['hero_image_en' => null, 'hero_caption_en' => null]);
        $english = $this->english->fresh('article');
        $this->assertSame('articles/shared.jpg', $english->heroImage(), 'blank override = the shared hero, as before');
        $this->assertSame('Translated caption of the shared picture', $english->heroCaption());
    }

    public function test_an_override_without_its_own_caption_prints_no_caption(): void
    {
        $this->article->update(['hero_caption_en' => null]);

        $this->assertNull($this->english->fresh('article')->heroCaption(), 'the shared caption describes another picture');
        $this->get($this->english->url())->assertOk()->assertDontSee('Translated caption of the shared picture');
    }

    public function test_the_english_story_page_shows_the_override_everywhere(): void
    {
        $html = $this->get($this->english->url())->assertOk()
            ->assertSee('<figcaption>The English picture caption</figcaption>', false)
            ->assertDontSee('Translated caption of the shared picture')
            ->assertSee('<meta property="og:image" content="'.url('/storage/articles/english.jpg').'">', false)
            ->assertSee('<meta name="twitter:image" content="'.url('/storage/articles/english.jpg').'">', false)
            ->getContent();

        $this->assertMatchesRegularExpression('#<figure class="sn-hero">\s*.*?<img src="[^"]*articles/english\.jpg"#s', $html);
        $this->assertStringNotContainsString('articles/shared.jpg', $html);
        $this->assertSame([url('/storage/articles/english.jpg')], $this->jsonLd($html)['image']);
    }

    public function test_the_arabic_story_page_never_uses_the_english_picture(): void
    {
        $html = $this->get($this->arabic->url())->assertOk()
            ->assertSee('<figcaption>تعليق الصورة المشتركة</figcaption>', false)
            ->assertSee('<meta property="og:image" content="'.url('/storage/articles/shared.jpg').'">', false)
            ->getContent();

        $this->assertStringNotContainsString('articles/english.jpg', $html);
        $this->assertSame([url('/storage/articles/shared.jpg')], $this->jsonLd($html)['image']);
    }

    public function test_home_page_cards_follow_the_language(): void
    {
        $en = $this->get('/en')->assertOk()->getContent();
        $this->assertStringContainsString('articles/english.jpg', $en);
        $this->assertStringNotContainsString('articles/shared.jpg', $en);

        $ar = $this->get('/ar')->assertOk()->getContent();
        $this->assertStringContainsString('articles/shared.jpg', $ar);
        $this->assertStringNotContainsString('articles/english.jpg', $ar);
    }

    public function test_the_english_feed_encloses_the_override(): void
    {
        Storage::disk('public')->put('articles/english.jpg', str_repeat('x', 321));
        Storage::disk('public')->put('articles/shared.jpg', str_repeat('y', 123));

        $en = simplexml_load_string($this->get(route('feed', ['locale' => 'en']))->assertOk()->getContent());
        $this->assertSame(url('/storage/articles/english.jpg'), (string) $en->channel->item[0]->enclosure['url']);
        $this->assertSame('321', (string) $en->channel->item[0]->enclosure['length']);

        $ar = simplexml_load_string($this->get(route('feed', ['locale' => 'ar']))->assertOk()->getContent());
        $this->assertSame(url('/storage/articles/shared.jpg'), (string) $ar->channel->item[0]->enclosure['url']);
    }

    public function test_cards_on_listing_pages_need_no_extra_query_for_the_override(): void
    {
        $url = route('category', ['locale' => 'en', 'slug' => $this->article->category->translate(Locale::En)->slug]);
        $count = function () use ($url): int {
            Cache::flush();
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->get($url)->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $before = $count();
        foreach (range(1, 4) as $i) {
            $article = Article::factory()->create(['category_id' => $this->article->category_id, 'hero_image' => "articles/s{$i}.jpg", 'hero_image_en' => "articles/e{$i}.jpg"]);
            $this->makeStory(Locale::En, attributes: ['published_at' => now()->subMinutes($i)], article: $article);
        }

        $this->assertSame($before, $count(), 'the override rides on the eager-loaded article: no query per card');
        $this->get($url)->assertSee('articles/e4.jpg')->assertDontSee('articles/s4.jpg');
    }
}
