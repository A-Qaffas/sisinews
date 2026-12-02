<?php

namespace App\Services;

use App\Enums\Locale;
use App\Models\ArticleTranslation;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The one definition of "a story a reader may see in a list": visible, in the reader's
 * language, and whose article shell still exists (a soft-deleted article leaves its
 * translations behind, and a card cannot render without its article).
 */
final class StoryQuery
{
    /** Everything a list needs, without the body (a long text column nobody reads on a home page). */
    public const COLUMNS = [
        'id', 'article_id', 'locale', 'title', 'slug', 'excerpt', 'hero_caption',
        'meta_description', 'status', 'published_at', 'view_count', 'created_at', 'updated_at',
    ];

    public const RELATIONS = ['article.category.translations', 'article.author'];

    /** @param  Closure(Builder): mixed|null  $article  extra constraint on the article shell */
    public static function visible(Locale $locale, ?Closure $article = null): Builder
    {
        return ArticleTranslation::query()
            ->select(self::COLUMNS)
            ->visible()
            ->inLocale($locale)
            ->whereHas('article', $article);
    }

    /** Newest first, with a stable tie-break so equal timestamps never reshuffle between requests. */
    public static function newestFirst(Builder $query): Builder
    {
        return $query->orderByDesc('published_at')->orderByDesc('id');
    }

    /**
     * Newest by the moment a story really reached readers: its publish time, or the moment it was published if that
     * came later (a story published now with an earlier time typed in still lands on top of "latest").
     */
    public static function liveFirst(Builder $query): Builder
    {
        $wentLive = "(SELECT MAX(c.created_at) FROM article_status_changes c WHERE c.article_translation_id = article_translations.id AND c.to_status = 'published')";

        return $query
            ->orderByRaw("CASE WHEN {$wentLive} > article_translations.published_at THEN {$wentLive} ELSE article_translations.published_at END DESC")
            ->orderByDesc('id');
    }

    /**
     * Loads the given translations with their card relations, in the given order.
     * Ids that are no longer visible (unpublished while a cached list was alive) are dropped.
     *
     * @param  list<int>  $ids
     * @return Collection<int, ArticleTranslation>
     */
    public static function hydrate(Locale $locale, array $ids): Collection
    {
        if ($ids === []) {
            return new Collection;
        }

        $byId = self::visible($locale)->with(self::RELATIONS)->whereIn('id', $ids)->get()->keyBy('id');

        return new Collection(array_values(array_filter(array_map(fn (int $id) => $byId->get($id), $ids))));
    }
}
