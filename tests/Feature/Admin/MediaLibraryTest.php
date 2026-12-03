<?php

namespace Tests\Feature\Admin;

use App\Enums\Locale;
use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\TranslationStatus;
use App\Filament\Resources\Articles\Pages\CreateArticle;
use App\Filament\Resources\Articles\Pages\EditArticle;
use App\Filament\Resources\Media\Pages\ListMedia;
use App\Filament\Support\MediaLibraryActions;
use App\Models\Article;
use App\Models\Media;
use App\Models\User;
use App\Support\Media\HeroImages;
use App\Support\Media\MediaLibrary;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/**
 * The picture library (newsroom meeting, 2026-12-02): pictures already on the site can be found by caption or keyword
 * and reused for a story's hero image or inside its text, instead of being uploaded again.
 */
class MediaLibraryTest extends AdminTestCase
{
    private const ID = '0198f1c2-aaaa-bbbb-cccc-000000000002';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    /** A real picture on the faked public disk, with its library row. */
    private function picture(string $path = 'articles/gold.jpg', array $attributes = []): Media
    {
        Storage::disk('public')->put($path, UploadedFile::fake()->image('p.jpg', 900, 600)->getContent());

        return Media::factory()->create(['path' => $path, ...$attributes]);
    }

    private function supportsWebp(): bool
    {
        return (extension_loaded('gd') && function_exists('imagewebp')) || extension_loaded('imagick');
    }

    // --- pictures join the library ---------------------------------------------------------------------------

    public function test_saving_a_story_adds_the_pictures_in_its_text_with_their_caption(): void
    {
        $category = $this->category();
        $journalist = $this->journalistIn($category);
        $this->actingAs($journalist);

        Livewire::test(CreateArticle::class)
            ->set('componentFileAttachments.data.ar.body.'.self::ID, UploadedFile::fake()->image('gold.jpg', 1200, 800))
            ->fillForm([
                'category_id' => $category->getKey(),
                'tag_names' => ['الذهب'],
                'ar' => ['title' => 'أسعار الذهب', 'body' => '<p>نص</p><img src="http://localhost/tmp.jpg" alt="محل ذهب في الصاغة" data-id="'.self::ID.'">'],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $media = Media::query()->sole();
        $this->assertStringStartsWith('articles/inline/', $media->path);
        $this->assertSame('محل ذهب في الصاغة', $media->alt_ar);
        $this->assertNull($media->alt_en);
        $this->assertSame('الذهب', $media->keywords);
        $this->assertSame($journalist->getKey(), $media->uploaded_by);
        $this->assertSame([1200, 800], [$media->width, $media->height]);
        if ($this->supportsWebp()) {
            Storage::disk('public')->assertExists(HeroImages::variantPath($media->path, 'thumb'));
        }
    }

    public function test_a_hero_picture_is_captioned_from_the_hero_caption_or_the_headline(): void
    {
        $journalist = $this->journalistIn($section = $this->category());
        $article = $this->story($journalist, TranslationStatus::Draft, TranslationStatus::Draft, $section);
        Storage::disk('public')->put('articles/hero.jpg', UploadedFile::fake()->image('h.jpg', 800, 450)->getContent());
        $article->forceFill(['hero_image' => 'articles/hero.jpg'])->saveQuietly();
        $this->version($article, Locale::Ar)->update(['hero_caption' => 'ميدان التحرير']);

        MediaLibrary::registerArticle($article->fresh());

        $media = Media::query()->where('path', 'articles/hero.jpg')->sole();
        $this->assertSame('ميدان التحرير', $media->alt_ar);
        $this->assertSame($this->version($article, Locale::En)->title, $media->alt_en);
        $this->assertSame($journalist->getKey(), $media->uploaded_by);
    }

    public function test_an_edited_caption_is_never_overwritten_by_a_later_save(): void
    {
        $media = $this->picture('articles/inline/a.jpg', ['alt_ar' => 'وصف المحرر', 'alt_en' => null]);
        $article = $this->story(User::factory()->editor()->create());
        $this->version($article, Locale::Ar)->update(['body' => '<p>x</p><img src="/storage/articles/inline/a.jpg" alt="وصف آخر">']);
        $this->version($article, Locale::En)->update(['body' => '<p>x</p><img src="https://old.example/storage/articles/inline/a.jpg" alt="Tahrir Square">']);

        MediaLibrary::registerArticle($article->fresh());

        $media->refresh();
        $this->assertSame('وصف المحرر', $media->alt_ar);
        $this->assertSame('Tahrir Square', $media->alt_en);
        $this->assertSame(1, Media::query()->count());
    }

    public function test_only_pictures_on_this_disk_join_never_variants_or_other_sites(): void
    {
        Storage::disk('public')->put('articles/variants/thumb/x.jpg.webp', 'x');

        $this->assertNull(MediaLibrary::pathFromUrl('https://elsewhere.example/images/x.jpg'));
        $this->assertNull(MediaLibrary::pathFromUrl('/storage/articles/variants/thumb/x.jpg.webp'));
        $this->assertNull(MediaLibrary::pathFromUrl('/storage/../.env'));
        $this->assertSame('articles/inline/a b.jpg', MediaLibrary::pathFromUrl('/storage/articles/inline/a%20b.jpg'));
        $this->assertSame('skipped', MediaLibrary::register('articles/missing.jpg'));
        $this->assertSame(0, Media::query()->count());
    }

    public function test_a_replaced_hero_picture_that_is_in_the_library_keeps_its_file(): void
    {
        $old = $this->picture('articles/old.jpg');
        $this->picture('articles/new.jpg');
        $article = Article::factory()->create(['hero_image' => $old->path]);

        $article->update(['hero_image' => 'articles/new.jpg']);

        Storage::disk('public')->assertExists('articles/old.jpg');
    }

    // --- choosing from the library ---------------------------------------------------------------------------

    public function test_the_search_returns_small_thumbnails_matching_caption_or_keyword(): void
    {
        $this->actingAs($this->journalistIn());
        $this->picture('articles/a.jpg', ['alt_ar' => 'محطة مترو العتبة', 'alt_en' => null, 'keywords' => 'نقل']);
        $this->picture('articles/b.jpg', ['alt_ar' => 'نهر النيل', 'alt_en' => 'The Nile at dusk']);
        Media::factory()->hidden()->create(['alt_ar' => 'مترو مخفي']);

        $this->getJson(route('filament.admin.picture-search', ['q' => 'مترو']))
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.caption', 'محطة مترو العتبة')
            ->assertJsonPath('more', false);

        $this->getJson(route('filament.admin.picture-search', ['q' => 'nile']))->assertJsonCount(1, 'items');
        $this->getJson(route('filament.admin.picture-search', ['q' => 'نقل']))->assertJsonCount(1, 'items');
        $this->getJson(route('filament.admin.picture-search'))->assertJsonCount(2, 'items');
    }

    public function test_the_search_pages_through_the_library_without_loading_it_all(): void
    {
        $this->actingAs($this->journalistIn());
        Media::factory()->count(35)->create();

        $this->getJson(route('filament.admin.picture-search', ['page' => 1]))->assertJsonCount(30, 'items')->assertJsonPath('more', true);
        $this->getJson(route('filament.admin.picture-search', ['page' => 2]))->assertJsonCount(5, 'items')->assertJsonPath('more', false);
    }

    public function test_the_search_is_for_signed_in_staff_only(): void
    {
        $this->getJson(route('filament.admin.picture-search'))->assertUnauthorized();

        $this->actingAs(User::factory()->journalist()->create(['is_active' => false]));
        $this->getJson(route('filament.admin.picture-search'))->assertForbidden();
    }

    public function test_choosing_a_hero_picture_from_the_library_uses_its_file_and_caption(): void
    {
        $media = $this->picture('articles/nile.jpg', ['alt_ar' => 'نهر النيل', 'alt_en' => 'The Nile']);
        $category = $this->category();
        $this->actingAs($this->journalistIn($category));

        Livewire::test(CreateArticle::class)
            ->fillForm(['category_id' => $category->getKey(), 'ar' => ['title' => 'النيل']])
            ->callAction(TestAction::make('chooseHeroFromLibrary')->schemaComponent('hero_image'), data: ['media_id' => $media->getKey()])
            ->assertHasNoFormErrors()
            ->assertSchemaStateSet(['ar.hero_caption' => 'نهر النيل'])
            ->call('create')
            ->assertHasNoFormErrors();

        $article = Article::query()->sole();
        $this->assertSame('articles/nile.jpg', $article->hero_image);
        $this->assertSame('نهر النيل', $article->translation(Locale::Ar)->hero_caption);
        $this->assertSame(1, Media::query()->count(), 'reusing a picture adds no copy');
    }

    public function test_a_hidden_picture_or_a_path_outside_the_library_cannot_be_used_as_hero(): void
    {
        $hidden = $this->picture('articles/hidden.jpg', ['hidden_at' => now()]);
        Storage::disk('public')->put('articles/not-in-library.jpg', UploadedFile::fake()->image('n.jpg')->getContent());
        $category = $this->category();
        $this->actingAs($this->journalistIn($category));

        Livewire::test(CreateArticle::class)
            ->callAction(TestAction::make('chooseHeroFromLibrary')->schemaComponent('hero_image'), data: ['media_id' => $hidden->getKey()])
            ->assertHasActionErrors(['media_id']);

        Livewire::test(CreateArticle::class)
            ->fillForm(['category_id' => $category->getKey(), 'ar' => ['title' => 'x'], 'hero_image' => ['k' => 'articles/not-in-library.jpg']])
            ->call('create')
            ->assertHasFormErrors(['hero_image']);
    }

    public function test_inserting_a_library_picture_in_the_text_points_at_its_file(): void
    {
        $media = $this->picture('articles/inline/tahrir.jpg', ['alt_ar' => 'ميدان التحرير', 'alt_en' => 'Tahrir Square']);
        $category = $this->category();
        $this->actingAs($this->journalistIn($category));

        Livewire::test(CreateArticle::class)
            ->mountAction(TestAction::make(MediaLibraryActions::EDITOR_TOOL)->schemaComponent('en.body'), ['editorSelection' => ['type' => 'text', 'anchor' => 1, 'head' => 1]])
            ->fillForm(['media_id' => $media->getKey()])
            ->assertSchemaStateSet(['alt' => 'Tahrir Square'])
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertDispatched('run-rich-editor-commands', function (string $event, array $params) use ($media): bool {
                $attrs = $params['commands'][0]['arguments'][0]['attrs'] ?? [];

                return $params['commands'][0]['name'] === 'insertContent'
                    && $attrs['src'] === $media->url()
                    && $attrs['alt'] === 'Tahrir Square';
            });
    }

    public function test_a_locked_story_offers_no_library_buttons(): void
    {
        $journalist = $this->journalistIn($section = $this->category());
        $article = $this->story($journalist, TranslationStatus::InReview, null, $section);
        $this->actingAs($journalist);

        Livewire::test(EditArticle::class, ['record' => $article->getKey()])
            ->assertActionHidden(TestAction::make(MediaLibraryActions::EDITOR_TOOL)->schemaComponent('ar.body'))
            ->assertActionDoesNotExist(TestAction::make('chooseHeroFromLibrary')->schemaComponent('hero_image'));
    }

    // --- the library page ------------------------------------------------------------------------------------

    public function test_a_journalist_sees_the_grid_and_edits_only_their_own_pictures(): void
    {
        $journalist = $this->journalistIn();
        $mine = $this->picture('articles/mine.jpg', ['uploaded_by' => $journalist->getKey()]);
        $theirs = $this->picture('articles/theirs.jpg');
        $hidden = $this->picture('articles/hidden.jpg', ['hidden_at' => now()]);
        $this->actingAs($journalist);

        Livewire::test(ListMedia::class)
            ->assertCanSeeTableRecords([$mine, $theirs])
            ->assertCanNotSeeTableRecords([$hidden])
            ->assertActionVisible(TestAction::make('edit')->table($mine))
            ->assertActionHidden(TestAction::make('edit')->table($theirs))
            ->assertActionHidden(TestAction::make('hide')->table($mine))
            ->callAction(TestAction::make('edit')->table($mine), data: ['alt_ar' => 'وصف جديد', 'alt_en' => '', 'keywords' => 'كلمة'])
            ->assertHasNoActionErrors();

        $this->assertSame('وصف جديد', $mine->fresh()->alt_ar);
        $this->assertNull($mine->fresh()->alt_en);
    }

    public function test_hiding_a_picture_keeps_the_file_and_the_stories_using_it(): void
    {
        $media = $this->picture('articles/used.jpg');
        $article = Article::factory()->create(['hero_image' => $media->path]);
        $this->actingAs(User::factory()->editor()->create());

        Livewire::test(ListMedia::class)
            ->callAction(TestAction::make('hide')->table($media))
            ->assertHasNoActionErrors();

        $this->assertTrue($media->fresh()->isHidden());
        Storage::disk('public')->assertExists('articles/used.jpg');
        $this->assertSame('articles/used.jpg', $article->fresh()->hero_image);

        Livewire::test(ListMedia::class)
            ->filterTable('hidden', true)
            ->assertCanSeeTableRecords([$media])
            ->callAction(TestAction::make('unhide')->table($media));

        $this->assertFalse($media->fresh()->isHidden());
    }

    public function test_uploading_pictures_to_the_library(): void
    {
        $journalist = $this->journalistIn();
        $this->actingAs($journalist);

        Livewire::test(ListMedia::class)
            ->callAction('upload', data: [
                'files' => [UploadedFile::fake()->image('a.jpg', 1000, 700), UploadedFile::fake()->image('b.jpg', 600, 600)],
                'alt_ar' => 'مؤتمر صحفي',
                'keywords' => 'مؤتمر',
            ])
            ->assertHasNoActionErrors();

        $this->assertSame(2, Media::query()->where('alt_ar', 'مؤتمر صحفي')->where('uploaded_by', $journalist->getKey())->count());
        foreach (Media::query()->pluck('path') as $path) {
            $this->assertStringStartsWith(MediaLibrary::DIRECTORY.'/', $path);
            Storage::disk('public')->assertExists($path);
        }
    }

    public function test_only_media_managers_hide_pictures_and_editors_have_it_in_their_bundle(): void
    {
        $this->assertContains(Permission::ManageMedia, Role::Editor->permissions());
        $this->assertNotContains(Permission::ManageMedia, Role::Journalist->permissions());

        $media = Media::factory()->create();
        $this->assertFalse(User::factory()->journalist()->create()->can('delete', $media));
        $this->assertTrue(User::factory()->editor()->create()->can('delete', $media));
    }
}
