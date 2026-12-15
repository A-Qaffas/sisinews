<?php

namespace App\Services;

use App\Enums\Locale;
use App\Models\CategoryTranslation;
use App\Enums\TranslationStatus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Primary navigation / footer section links. Plain arrays so the cached value never holds models. */
final class SiteNavigation
{
    /** @return list<array{name: string, slug: string}> */
    public function categories(Locale $locale): array
    {
        return Cache::remember("site:nav:{$locale->value}", (int) config('site.cache.navigation'), function () use ($locale) {
            return CategoryTranslation::query()
                ->join('categories', 'categories.id', '=', 'category_translations.category_id')
                ->where('category_translations.locale', $locale->value)
                ->where('categories.show_in_nav', true)
                ->when((int) config('site.nav_min_stories') > 0, fn ($query) => $query->whereIn('categories.id', $this->sectionsWithEnoughStories($locale)))
                ->orderBy('categories.sort_order')
                ->orderBy('categories.id')
                ->get(['category_translations.name', 'category_translations.slug'])
                ->map(fn (CategoryTranslation $row) => ['name' => $row->name, 'slug' => $row->slug])
                ->all();
        });
    }

    /** Sections with at least site.nav_min_stories stories visible in $locale (same rule as ArticleTranslation::visible()). */
    private function sectionsWithEnoughStories(Locale $locale): \Illuminate\Database\Query\Builder
    {
        return DB::table('articles')
            ->join('article_translations', 'article_translations.article_id', '=', 'articles.id')
            ->whereNull('articles.deleted_at')
            ->where('article_translations.locale', $locale->value)
            ->where('article_translations.status', TranslationStatus::Published->value)
            ->where('article_translations.published_at', '<=', now())
            ->groupBy('articles.category_id')
            ->havingRaw('count(*) >= ?', [(int) config('site.nav_min_stories')])
            ->select('articles.category_id');
    }
}
