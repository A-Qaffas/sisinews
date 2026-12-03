<?php

namespace App\Observers;

use App\Models\Article;
use App\Models\Media;
use App\Services\BreakingNews;
use App\Support\Media\HeroImages;

/**
 * Keeps the files behind Article::hero_image in step with the row: variants are built
 * when an image is set or replaced, and the files go when the image is replaced or the
 * article is permanently deleted. Soft-deleted articles keep their files.
 *
 * It also drops the cached breaking-news bar whenever a breaking flag is set, changed or cleared, or a breaking story
 * is deleted or restored, so the bar follows the editor at once instead of after the cache lifetime.
 */
class ArticleObserver
{
    public function created(Article $article): void
    {
        $this->refreshBreakingBar($article, (bool) $article->is_breaking);

        if (filled($article->hero_image)) {
            HeroImages::process($article->hero_image);
        }
    }

    public function updated(Article $article): void
    {
        $this->refreshBreakingBar($article, $article->wasChanged(['is_breaking', 'breaking_until']));

        if (! $article->wasChanged('hero_image')) {
            return;
        }

        if (filled($article->hero_image)) {
            HeroImages::process($article->hero_image);
        }

        $this->discard($article->getOriginal('hero_image'));
    }

    public function deleted(Article $article): void
    {
        $this->refreshBreakingBar($article, (bool) $article->is_breaking);
    }

    public function restored(Article $article): void
    {
        $this->refreshBreakingBar($article, (bool) $article->is_breaking);
    }

    public function forceDeleted(Article $article): void
    {
        $this->discard($article->hero_image);
    }

    /**
     * Deletes the files unless another article (even a soft-deleted one) still points at them, or the picture is in
     * the library (App\Models\Media, hidden or not): a library picture may be in other stories' text or chosen again.
     */
    private function discard(?string $path): void
    {
        if (blank($path) || Article::withTrashed()->where('hero_image', $path)->exists() || Media::query()->where('path', $path)->exists()) {
            return;
        }

        HeroImages::delete($path);
    }

    private function refreshBreakingBar(Article $article, bool $touched): void
    {
        if ($touched) {
            BreakingNews::forget();
        }
    }
}
