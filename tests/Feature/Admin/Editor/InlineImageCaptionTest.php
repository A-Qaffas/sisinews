<?php

namespace Tests\Feature\Admin\Editor;

use App\Enums\Locale;
use App\Enums\TranslationStatus;
use App\Filament\Resources\Articles\Pages\CreateArticle;
use App\Filament\Resources\Articles\Pages\EditArticle;
use App\Filament\Support\StoryImages;
use App\Models\Article;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Admin\AdminTestCase;

/**
 * 2026-12-02: journalists said the description typed with a picture in the text "is not saved". It was saved (as
 * alt text) but shown nowhere. It is now labelled "Caption", printed under the picture, and the dialog shrinks
 * and crops pictures.
 */
class InlineImageCaptionTest extends AdminTestCase
{
    private const ID = '0198f1c2-aaaa-bbbb-cccc-000000000001';

    public function test_the_caption_typed_with_a_picture_is_stored_with_it(): void
    {
        Storage::fake('public');
        $category = $this->category();
        $this->actingAs($this->journalistIn($category));

        Livewire::test(CreateArticle::class)
            ->set('componentFileAttachments.data.ar.body.'.self::ID, UploadedFile::fake()->image('gold.jpg', 1200, 800))
            ->fillForm([
                'category_id' => $category->getKey(),
                'ar' => ['title' => 'أسعار الذهب', 'body' => '<p>نص</p><img src="http://localhost/tmp.jpg" alt="محل ذهب في الصاغة" data-id="'.self::ID.'">'],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $body = Article::query()->firstOrFail()->translation(Locale::Ar)->body;
        $this->assertMatchesRegularExpression('#<img src="/storage/articles/inline/[A-Za-z0-9]+\.jpg" alt="محل ذهب في الصاغة">#u', $body);
        Storage::disk('public')->assertExists(str_replace('/storage/', '', (string) preg_replace('#.*src="([^"]+)".*#s', '$1', $body)));
    }

    public function test_the_editor_button_opens_the_picture_dialog_with_a_caption_field(): void
    {
        $category = $this->category();
        $this->actingAs($this->journalistIn($category));

        Livewire::test(CreateArticle::class)
            ->mountAction(TestAction::make('attachFiles')->schemaComponent('ar.body'), ['editorSelection' => ['type' => 'text', 'anchor' => 1, 'head' => 1]])
            ->assertMountedActionModalSee(['Add picture', 'Caption', 'Shown under the picture in the story.']);
    }

    public function test_inserting_a_picture_sends_its_caption_to_the_editor(): void
    {
        Storage::fake('public');
        $category = $this->category();
        $this->actingAs($this->journalistIn($category));

        Livewire::test(CreateArticle::class)
            ->callAction(
                TestAction::make('attachFiles')->schemaComponent('ar.body'),
                data: ['file' => UploadedFile::fake()->image('gold.jpg', 1600, 900), 'alt' => '  سبائك ذهب  '],
                arguments: ['editorSelection' => ['type' => 'text', 'anchor' => 1, 'head' => 1]],
            )
            ->assertHasNoFormErrors()
            ->assertDispatched('run-rich-editor-commands', function (string $event, array $params): bool {
                $attrs = $params['commands'][0]['arguments'][0]['attrs'] ?? [];

                return $params['commands'][0]['name'] === 'insertContent'
                    && $attrs['alt'] === 'سبائك ذهب'
                    && filled($attrs['id']) && filled($attrs['src']);
            });
    }

    public function test_editing_a_pictures_caption_updates_it_in_place(): void
    {
        $category = $this->category();
        $this->actingAs($this->journalistIn($category));

        Livewire::test(CreateArticle::class)
            ->callAction(
                TestAction::make('attachFiles')->schemaComponent('ar.body'),
                data: ['alt' => 'وصف جديد'],
                arguments: ['src' => '/storage/articles/inline/a.jpg', 'alt' => 'قديم', 'editorSelection' => ['type' => 'node', 'anchor' => 3]],
            )
            ->assertDispatched('run-rich-editor-commands', fn (string $event, array $params): bool => $params['commands'][0]['name'] === 'updateAttributes'
                && $params['commands'][0]['arguments'][1]['alt'] === 'وصف جديد'
                && $params['commands'][0]['arguments'][1]['src'] === '/storage/articles/inline/a.jpg');
    }

    public function test_a_heic_or_svg_file_is_refused_with_a_clear_hint(): void
    {
        $category = $this->category();
        $this->actingAs($this->journalistIn($category));

        foreach (['photo.heic' => 'image/heic', 'logo.svg' => 'image/svg+xml'] as $name => $type) {
            Livewire::test(CreateArticle::class)
                ->callAction(
                    TestAction::make('attachFiles')->schemaComponent('ar.body'),
                    data: ['file' => UploadedFile::fake()->create($name, 200, $type)],
                    arguments: ['editorSelection' => ['type' => 'text', 'anchor' => 1, 'head' => 1]],
                )
                ->assertHasActionErrors(['file'])
                ->assertNotDispatched('run-rich-editor-commands');
        }

        $this->assertStringContainsString('HEIC', StoryImages::helperText());
    }

    public function test_pictures_are_shrunk_in_the_browser_and_can_be_cropped_to_common_ratios(): void
    {
        $category = $this->category();
        $this->actingAs($this->journalistIn($category));

        $page = Livewire::test(CreateArticle::class);
        $hero = $page->instance()->form->getComponent('hero_image');

        $this->assertTrue($hero->hasImageEditor());
        $this->assertSame(['16:9', '4:3', '1:1', 'Free'], array_keys($hero->getImageEditorAspectRatioOptionsForJs()));
        $this->assertSame(StoryImages::LONG_SIDE, $hero->getAutomaticallyResizeImagesWidth());
        $this->assertFalse($hero->shouldAutomaticallyUpscaleImagesWhenResizing());
        $this->assertSame(StoryImages::MAX_KB, $hero->getMaxSize());
    }

    public function test_a_locked_story_offers_no_picture_dialog(): void
    {
        $journalist = $this->journalistIn($section = $this->category());
        $article = $this->story($journalist, TranslationStatus::InReview, null, $section);
        $this->actingAs($journalist);

        Livewire::test(EditArticle::class, ['record' => $article->getKey()])
            ->assertActionHidden(TestAction::make('attachFiles')->schemaComponent('ar.body'));
    }
}
