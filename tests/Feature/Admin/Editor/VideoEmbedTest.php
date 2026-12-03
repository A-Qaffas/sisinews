<?php

namespace Tests\Feature\Admin\Editor;

use App\Enums\Locale;
use App\Enums\VideoProvider;
use App\Filament\Resources\Articles\Pages\CreateArticle;
use App\Filament\Resources\Articles\Pages\EditArticle;
use App\Filament\Support\VideoBlock;
use App\Models\Article;
use App\Support\Video\ShortLinks;
use App\Support\Video\VideoBlocks;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Feature\Admin\AdminTestCase;

/**
 * "Insert video" in the story editor: paste a link, see a video card in the text; a link the site cannot show is
 * refused in the dialog with a message saying what to paste instead.
 */
class VideoEmbedTest extends AdminTestCase
{
    private const YT = 'dQw4w9WgXcQ';

    private const SELECTION = ['editorSelection' => ['type' => 'text', 'anchor' => 1, 'head' => 1]];

    private function insertVideo(): TestAction
    {
        return TestAction::make('customBlock')->schemaComponent('ar.body')->arguments(['id' => 'video', 'mode' => 'insert', ...self::SELECTION]);
    }

    public function test_the_story_editor_has_an_insert_video_button(): void
    {
        $category = $this->category();
        $this->actingAs($this->journalistIn($category));

        Livewire::test(CreateArticle::class)
            ->assertSeeHtml('Insert video')
            ->mountAction($this->insertVideo())
            ->assertMountedActionModalSee(['Insert video', 'Video link', 'YouTube, Facebook (video or reel), Instagram (post or reel), TikTok, X or Vimeo']);
    }

    public function test_a_pasted_link_is_inserted_as_a_video_block_with_the_canonical_link(): void
    {
        $category = $this->category();
        $this->actingAs($this->journalistIn($category));

        Livewire::test(CreateArticle::class)
            ->callAction($this->insertVideo(), data: ['url' => '  https://youtu.be/'.self::YT.'?si=share  '])
            ->assertHasNoFormErrors()
            ->assertDispatched('run-rich-editor-commands', function (string $event, array $params): bool {
                $node = $params['commands'][0]['arguments'][0] ?? [];
                $preview = base64_decode((string) ($node['attrs']['preview'] ?? ''));

                return $params['commands'][0]['name'] === 'insertContent'
                    && $node['type'] === 'customBlock'
                    && $node['attrs']['id'] === 'video'
                    && $node['attrs']['config'] === ['url' => 'https://www.youtube.com/watch?v='.self::YT]
                    && $node['attrs']['label'] === 'Video: YouTube'
                    && str_contains($preview, 'https://i.ytimg.com/vi/'.self::YT.'/hqdefault.jpg');
            });
    }

    public function test_a_link_that_is_not_a_video_is_refused_with_a_clear_message(): void
    {
        $category = $this->category();
        $this->actingAs($this->journalistIn($category));

        $page = Livewire::test(CreateArticle::class)
            ->callAction($this->insertVideo(), data: ['url' => 'https://www.youtube.com/@sisinews'])
            ->assertHasActionErrors(['url'])
            ->assertNotDispatched('run-rich-editor-commands');

        $this->assertContains(VideoBlock::refusal('https://www.youtube.com/@sisinews'), $page->errors()->all());
        $this->assertStringContainsString('Paste the link of one video', VideoBlock::refusal('https://www.youtube.com/@sisinews'));
        $this->assertStringContainsString('copy the full address', VideoBlock::refusal('https://fb.watch/abcDEF123/'));
    }

    public function test_a_short_facebook_link_is_followed_once_and_stored_as_the_full_link(): void
    {
        ShortLinks::forget();
        Http::fake(['https://fb.watch/*' => Http::response('', 302, ['Location' => 'https://www.facebook.com/watch/?v=1234567890123456'])]);
        $category = $this->category();
        $this->actingAs($this->journalistIn($category));

        Livewire::test(CreateArticle::class)
            ->callAction($this->insertVideo(), data: ['url' => 'https://fb.watch/abcDEF123/'])
            ->assertHasNoFormErrors()
            ->assertDispatched('run-rich-editor-commands', fn (string $event, array $params): bool => ($params['commands'][0]['arguments'][0]['attrs']['config'] ?? null)
                === ['url' => 'https://www.facebook.com/watch/?v=1234567890123456']);

        Http::assertSentCount(1);
    }

    public function test_a_story_saved_with_a_video_keeps_it_and_loses_any_iframe(): void
    {
        $category = $this->category();
        $this->actingAs($this->journalistIn($category));
        $block = '<div data-type="customBlock" data-config="'.htmlspecialchars((string) json_encode(['url' => 'https://www.instagram.com/reel/C1a2B3c4D5e/?igsh=x']), ENT_QUOTES).'" data-id="video"></div>';

        Livewire::test(CreateArticle::class)
            ->fillForm([
                'category_id' => $category->getKey(),
                'ar' => ['title' => 'خبر بالفيديو', 'body' => '<p>نص</p>'.$block.'<p><iframe src="https://evil.example/"></iframe>بعد</p>'],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $body = (string) Article::query()->firstOrFail()->translation(Locale::Ar)->body;
        $this->assertStringContainsString(VideoBlocks::placeholder(VideoProvider::InstagramReel, 'C1a2B3c4D5e'), $body);
        $this->assertStringNotContainsString('iframe', $body);
        $this->assertStringNotContainsString('evil', $body);
    }

    public function test_a_saved_video_reopens_in_the_editor_as_a_video_card(): void
    {
        $category = $this->category();
        $journalist = $this->journalistIn($category);
        $this->actingAs($journalist);
        $article = Article::factory()->create(['category_id' => $category->getKey(), 'author_id' => $journalist->getKey()]);
        $article->translations()->create([
            'locale' => Locale::Ar, 'title' => 'خبر', 'slug' => 'khabar', 'body' => '<p>نص</p>'.VideoBlocks::placeholder(VideoProvider::TikTok, '7312345678901234567'),
        ]);

        $state = Livewire::test(EditArticle::class, ['record' => $article->getKey()])->get('data.ar.body');

        $this->assertIsArray($state, 'the editor holds a TipTap document');
        $block = collect($state['content'])->firstWhere('type', 'customBlock');
        $this->assertSame('video', $block['attrs']['id']);
        $this->assertSame('Video: TikTok', $block['attrs']['label']);
        $this->assertSame(['url' => 'https://www.tiktok.com/@/video/7312345678901234567'], (array) $block['attrs']['config']);
    }
}
