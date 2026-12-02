<?php

namespace App\Services;

use App\Enums\Locale;
use App\Models\Article;
use App\Models\ArticleTranslation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * The story in the breaking-news bar at the bottom of every page: the newest visible translation in $locale whose
 * article an editor flagged as breaking, until the time the editor chose (Article::isBreakingNow()). Null hides the bar.
 *
 * It renders on every page, so the candidates are cached (raw attributes, no body, with the article's breaking_until).
 * The expiry is checked again on every read, so the bar disappears at the minute the editor picked whatever the cache
 * holds; saving an article drops the cache (ArticleObserver), so a story an editor flags or clears shows at once.
 * Items carry only their own columns: reading `$item->article` would lazy-load.
 */
final class BreakingNews
{
    /** Several flags at once: the newest wins; a few more are kept so one that runs out hands over to the next. */
    private const CANDIDATES = 5;

    public function current(Locale $locale): ?ArticleTranslation
    {
        $rows = Cache::remember(
            self::cacheKey($locale),
            (int) config('site.cache.breaking'),
            fn (): array => StoryQuery::newestFirst(StoryQuery::visible($locale, $this->flagged(...)))
                ->addSelect(['breaking_until' => Article::query()
                    ->select('breaking_until')
                    ->whereColumn('articles.id', 'article_translations.article_id')
                    ->limit(1)])
                ->limit(self::CANDIDATES)
                ->get()
                ->map(fn (ArticleTranslation $t): array => $t->getAttributes())
                ->all(),
        );

        foreach ($rows as $row) {
            $until = Carbon::parse($row['breaking_until']);
            $published = Carbon::parse($row['published_at']);

            // Re-checked here, not only in SQL: a cached row must not outlive the editor's chosen minute, and a
            // scheduled story must not appear before its time.
            if ($until->isFuture() && $published->lte(now())) {
                unset($row['breaking_until']);
                $story = ArticleTranslation::hydrate([$row])->first();
                $story->setAttribute('breaking_until', $until);

                return $story;
            }
        }

        return null;
    }

    public static function forget(): void
    {
        foreach (Locale::cases() as $locale) {
            Cache::forget(self::cacheKey($locale));
        }
    }

    private static function cacheKey(Locale $locale): string
    {
        return "site:breaking:{$locale->value}";
    }

    private function flagged(Builder $article): void
    {
        $article->where('is_breaking', true)->where('breaking_until', '>', now());
    }
}
