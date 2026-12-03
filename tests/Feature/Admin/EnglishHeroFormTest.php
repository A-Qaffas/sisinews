<?php

namespace Tests\Feature\Admin;

use App\Enums\Locale;
use App\Enums\TranslationStatus;
use App\Filament\Resources\Articles\Pages\CreateArticle;
use App\Filament\Resources\Articles\Pages\EditArticle;
use App\Filament\Resources\Articles\Support\ArticleWriter;
use App\Models\Article;
use App\Models\Media;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\FileUpload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/** "Different picture for the English version" in the story form (Article::hero_image_en). */
class EnglishHeroFormTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    public function test_a_journalist_sets_an_english_picture_while_writing_only_the_arabic(): void
    {
        $category = $this->category();
        $this->actingAs($this->journalistIn($category));

        Livewire::test(CreateArticle::class)
            ->fillForm([
                'category_id' => $category->getKey(),
                'ar' => ['title' => 'خبر', 'body' => '<p>نص</p>'],
                'hero_image' => UploadedFile::fake()->image('shared.jpg', 800, 600),
                'hero_image_en' => UploadedFile::fake()->image('english.jpg', 800, 600),
                'hero_caption_en' => '  Crowds in Tahrir Square  ',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $article = Article::query()->sole();
        $this->assertStringStartsWith('articles/', $article->hero_image_en);
        $this->assertNotSame($article->hero_image, $article->hero_image_en);
        $this->assertSame('Crowds in Tahrir Square', $article->hero_caption_en);
        $this->assertNull($article->translation(Locale::En), 'no English row is made for the picture');
        Storage::disk('public')->assertExists($article->hero_image_en);
        $this->assertTrue(Media::query()->where('path', $article->hero_image_en)->where('alt_en', 'Crowds in Tahrir Square')->exists(), 'joins the picture library');
    }

    public function test_the_english_picture_follows_the_hero_upload_rules(): void
    {
        $category = $this->category();
        $this->actingAs($this->journalistIn($category));
        $base = ['category_id' => $category->getKey(), 'ar' => ['title' => 'خبر']];

        Livewire::test(CreateArticle::class)
            ->fillForm([...$base, 'hero_image_en' => UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml')])
            ->call('create')
            ->assertHasFormErrors(['hero_image_en']);

        Livewire::test(CreateArticle::class)
            ->fillForm([...$base, 'hero_image_en' => UploadedFile::fake()->image('huge.jpg')->size(10241)])
            ->call('create')
            ->assertHasFormErrors(['hero_image_en']);

        Storage::disk('public')->put('articles/not-in-library.jpg', UploadedFile::fake()->image('n.jpg')->getContent());
        Livewire::test(CreateArticle::class)
            ->fillForm([...$base, 'hero_image_en' => ['k' => 'articles/not-in-library.jpg']])
            ->call('create')
            ->assertHasFormErrors(['hero_image_en']);

        $this->assertSame(0, Article::query()->count());
    }

    public function test_choosing_the_english_picture_from_the_library(): void
    {
        Storage::disk('public')->put('articles/nile.jpg', UploadedFile::fake()->image('p.jpg', 900, 600)->getContent());
        $media = Media::factory()->create(['path' => 'articles/nile.jpg', 'alt_ar' => 'نهر النيل', 'alt_en' => 'The Nile']);
        $category = $this->category();
        $this->actingAs($this->journalistIn($category));

        Livewire::test(CreateArticle::class)
            ->fillForm(['category_id' => $category->getKey(), 'ar' => ['title' => 'النيل']])
            ->callAction(TestAction::make('chooseEnglishHeroFromLibrary')->schemaComponent('hero_image_en'), data: ['media_id' => $media->getKey()])
            ->assertHasNoFormErrors()
            ->assertSchemaStateSet(['hero_caption_en' => 'The Nile', 'ar.hero_caption' => null])
            ->call('create')
            ->assertHasNoFormErrors();

        $article = Article::query()->sole();
        $this->assertNull($article->hero_image, 'the shared hero is untouched');
        $this->assertSame('articles/nile.jpg', $article->hero_image_en);
        $this->assertSame('The Nile', $article->hero_caption_en);
    }

    public function test_removing_the_english_picture_returns_english_to_the_shared_hero_and_drops_its_caption(): void
    {
        $editor = User::factory()->editor()->create();
        $article = $this->story($editor);
        foreach (['articles/shared.jpg', 'articles/english.jpg'] as $path) {
            Storage::disk('public')->put($path, UploadedFile::fake()->image('p.jpg', 900, 600)->getContent());
        }
        $article->update(['hero_image' => 'articles/shared.jpg', 'hero_image_en' => 'articles/english.jpg', 'hero_caption_en' => 'Old caption']);
        $this->actingAs($editor);

        Livewire::test(EditArticle::class, ['record' => $article->getKey()])
            ->assertSchemaStateSet(['hero_caption_en' => 'Old caption'])
            ->fillForm(['hero_image_en' => null])
            ->call('save')
            ->assertHasNoFormErrors();

        $article->refresh();
        $this->assertNull($article->hero_image_en);
        $this->assertNull($article->hero_caption_en);
        $this->assertSame('articles/shared.jpg', $article->load('translations')->translation(Locale::En)->heroImage());
    }

    public function test_a_locked_story_offers_no_way_to_change_the_english_picture(): void
    {
        $journalist = $this->journalistIn($section = $this->category());
        $article = $this->story($journalist, TranslationStatus::InReview, null, $section);
        $this->actingAs($journalist);

        Livewire::test(EditArticle::class, ['record' => $article->getKey()])
            ->assertFormFieldDisabled('hero_image_en')
            ->assertFormFieldExists('hero_image_en', fn (FileUpload $field): bool => ! $field->isDeletable() && ! $field->hasImageEditor())
            ->assertActionDoesNotExist(TestAction::make('chooseEnglishHeroFromLibrary')->schemaComponent('hero_image_en'));

        // A crafted payload meets the same rule in ArticleWriter.
        app(ArticleWriter::class)->update($article, ['hero_image_en' => 'articles/elsewhere.jpg', 'hero_caption_en' => 'x'], $journalist);
        $this->assertNull($article->fresh()->hero_image_en);
    }
}
