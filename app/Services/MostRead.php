<?php

namespace App\Services;

use App\Enums\Locale;
use App\Models\ArticleTranslation;
use Illuminate\Support\Collection;

/**
 * The site's Most Read list: the top $limit visible stories in $locale by reads in the rolling last 24 hours, among
 * stories published in the last three days (the ranking itself, cached, is App\Services\ReadRanking::last24Hours(),
 * shared with the dashboard). Each story comes with `article.category.translations` eager-loaded; the models are
 * re-read so an article unpublished meanwhile drops out immediately.
 */
final class MostRead
{
    public function __construct(private readonly ReadRanking $ranking) {}

    /** @return Collection<int, ArticleTranslation> */
    public function forLocale(Locale $locale, int $limit = 5): Collection
    {
        return StoryQuery::hydrate($locale, array_keys($this->ranking->last24Hours($locale, $limit)));
    }
}
