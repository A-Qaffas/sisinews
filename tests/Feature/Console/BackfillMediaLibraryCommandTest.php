<?php

namespace Tests\Feature\Console;

use App\Models\Article;
use App\Models\ArticleTranslation;
use App\Models\Media;
use App\Support\Media\HeroImages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BackfillMediaLibraryCommandTest extends TestCase
{
    use RefreshDatabase;

    private function file(string $path): void
    {
        Storage::disk('public')->put($path, UploadedFile::fake()->image('p.jpg', 640, 480)->getContent());
    }

    /** A story with a hero picture and one picture in its Arabic text; plus a stray file and a variant in the folder. */
    private function catalogue(): Article
    {
        Storage::fake('public');
        $this->file('articles/hero.jpg');
        $this->file('articles/inline/body.jpg');
        $this->file('articles/stray.jpg');
        Storage::disk('public')->put('articles/variants/thumb/hero.jpg.webp', 'webp');
        Storage::disk('public')->put('articles/notes.txt', 'not a picture');

        $article = Article::factory()->create();
        $article->forceFill(['hero_image' => 'articles/hero.jpg'])->saveQuietly();
        ArticleTranslation::factory()->arabic()->create([
            'article_id' => $article->getKey(),
            'title' => 'افتتاح المتحف',
            'hero_caption' => 'واجهة المتحف',
            'body' => '<p>نص</p><img src="/storage/articles/inline/body.jpg" alt="قاعة العرض"><img src="https://cdn.example/x.jpg" alt="خارجي">',
        ]);

        return $article;
    }

    public function test_a_dry_run_reports_and_writes_nothing(): void
    {
        $this->catalogue();

        $this->artisan('sisi:media-backfill', ['--dry-run' => true])
            ->expectsOutputToContain('From stories: 2 new')
            ->expectsOutputToContain('From the articles folder: 1 new')
            ->assertSuccessful();

        $this->assertSame(0, Media::query()->count());
        Storage::disk('public')->assertMissing(HeroImages::variantPath('articles/stray.jpg', 'thumb'));
    }

    public function test_it_fills_the_library_with_captions_and_thumbnails_and_is_safe_to_run_again(): void
    {
        $article = $this->catalogue();
        $before = Storage::disk('public')->allFiles();

        $this->artisan('sisi:media-backfill')->assertSuccessful();

        $this->assertEqualsCanonicalizing(['articles/hero.jpg', 'articles/inline/body.jpg', 'articles/stray.jpg'], Media::query()->pluck('path')->all());
        $this->assertSame('واجهة المتحف', Media::query()->where('path', 'articles/hero.jpg')->value('alt_ar'));
        $this->assertSame('قاعة العرض', Media::query()->where('path', 'articles/inline/body.jpg')->value('alt_ar'));
        $this->assertNull(Media::query()->where('path', 'articles/stray.jpg')->value('alt_ar'));
        $this->assertSame($article->author_id, Media::query()->where('path', 'articles/hero.jpg')->value('uploaded_by'));
        foreach ($before as $path) {
            Storage::disk('public')->assertExists($path);
        }
        if ((extension_loaded('gd') && function_exists('imagewebp')) || extension_loaded('imagick')) {
            Storage::disk('public')->assertExists(HeroImages::variantPath('articles/stray.jpg', 'thumb'));
        }

        Media::query()->where('path', 'articles/hero.jpg')->update(['alt_ar' => 'وصف عدّله المحرر']);
        $this->artisan('sisi:media-backfill')->assertSuccessful();

        $this->assertSame(3, Media::query()->count());
        $this->assertSame('وصف عدّله المحرر', Media::query()->where('path', 'articles/hero.jpg')->value('alt_ar'));
    }
}
