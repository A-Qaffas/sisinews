<?php

namespace App\Observers;

use App\Models\Article;
use App\Models\Media;
use App\Services\BreakingNews;
use App\Support\Media\HeroImages;

/**
 * Keeps the files behind Article::hero_image (and the English override hero_image_en) in step with the row: variants
 * are built when an image is set or replaced, and the files go when the image is replaced or cleared or the article
 * is permanently deleted. Soft-deleted articles keep their files.
 *
 * It also drops the cached breaking-news bar whenever a breaking flag is set, changed or cleared, or a breaking story
 * is deleted or restored, so the bar follows the editor at once instead of after the cache lifetime.
 */
class ArticleObserver
{
    /** The columns that hold a hero picture: the shared one and the English edition's own. */
    public const IMAGE_COLUMNS = ['hero_image', 'hero_image_en'];

    public function created(Article $article): void
    {
        $this->refreshBreakingBar($article, (bool) $article->is_breaking);

        foreach (self::IMAGE_COLUMNS as $column) {
            if (filled($article->{$column})) {
                HeroImages::process($article->{$column});
            }
        }
    }

    public function updated(Article $article): void
    {
        $this->refreshBreakingBar($article, $article->wasChanged(['is_breaking', 'breaking_until']));

        foreach (self::IMAGE_COLUMNS as $column) {
            if (! $article->wasChanged($column)) {
                continue;
            }

            if (filled($article->{$column})) {
                HeroImages::process($article->{$column});
            }

            $this->discard($article->getOriginal($column));
        }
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
        foreach (self::IMAGE_COLUMNS as $column) {
            $this->discard($article->{$column});
        }
    }

    /**
     * Deletes the files unless an article (even a soft-deleted one, this one included) still points at them in either
     * hero column, or the picture is in the library (App\Models\Media, hidden or not): a library picture may be in
     * other stories' text or chosen again.
     */
    private function discard(?string $path): void
    {
        if (blank($path) || Media::query()->where('path', $path)->exists()) {
            return;
        }

        $stillUsed = Article::withTrashed()
            ->where(fn ($query) => $query->where('hero_image', $path)->orWhere('hero_image_en', $path))
            ->exists();
        if ($stillUsed) {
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
