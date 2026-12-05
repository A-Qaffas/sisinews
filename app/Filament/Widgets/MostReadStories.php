<?php

namespace App\Filament\Widgets;

use App\Enums\Locale;
use App\Models\ArticleTranslation;
use App\Services\ReadRanking;
use App\Support\ViewCount;
use Filament\Widgets\Widget;

/**
 * Dashboard: the most read stories, in three tabs (newsroom meeting 2026-12-02, owner's plan 2026-12-05):
 * - Last 24 hours: EXACTLY the site's Most Read (App\Services\ReadRanking::last24Hours(), the same cached ranking),
 *   the Arabic and the English top five merged by story; each row says the story's place in each language's list.
 * - Last 7 / 30 days: stories published in that window, by reads within it (Cairo days).
 * Each row shows the Arabic reads, the English reads and the total.
 */
class MostReadStories extends Widget
{
    /** The site's list length (HomeController::MOST_READ, MostRead's default). */
    public const SITE_LIMIT = 5;

    private const WINDOW_LIMIT = 10;

    public const RANGES = ['24h', '7d', '30d'];

    public string $range = '24h';

    protected static ?int $sort = 5;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.most-read-stories';

    public function setRange(string $range): void
    {
        $this->range = in_array($range, self::RANGES, true) ? $range : '24h';
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return [
            'tabs' => [
                '24h' => __('Last 24 hours'),
                '7d' => __('Last 7 days'),
                '30d' => __('Last 30 days'),
            ],
            'stories' => $this->stories(),
            'note' => $this->range === '24h'
                ? __('The same list as Most Read on the site: reads in the last 24 hours, stories published in the last 3 days.')
                : __('Stories published in this period, by reads in this period.'),
        ];
    }

    /**
     * @return list<array{title: string, locale: string, url: string|null, ar: int|null, en: int|null, ar_rank: int|null, en_rank: int|null, total: int, short: string}>
     */
    public function stories(): array
    {
        $ranking = app(ReadRanking::class);

        if ($this->range === '24h') {
            $rows = [];
            foreach (Locale::cases() as $locale) {
                $rank = 0;
                foreach ($ranking->last24Hours($locale, self::SITE_LIMIT) as $translationId => $reads) {
                    $rows[$translationId] = ['locale' => $locale, 'reads' => $reads, 'rank' => ++$rank];
                }
            }

            // Re-read through the visibility scope, as the site does, so a story unpublished meanwhile drops out of both.
            $translations = ArticleTranslation::query()->visible()->whereKey(array_keys($rows))->whereHas('article')->get();
            $byArticle = [];
            foreach ($translations as $t) {
                $row = $rows[$t->id];
                $byArticle[$t->article_id][$row['locale']->value] = ['translation' => $t, 'reads' => $row['reads'], 'rank' => $row['rank']];
            }

            $list = array_map(fn (array $versions) => $this->row(
                array_map(fn ($v) => $v['translation'], $versions),
                array_map(fn ($v) => $v['reads'], $versions),
                array_map(fn ($v) => $v['rank'], $versions),
            ), array_values($byArticle));

            // Most read first; between equals, the one placed higher in either language's list.
            $best = fn (array $row): int => min($row['ar_rank'] ?? PHP_INT_MAX, $row['en_rank'] ?? PHP_INT_MAX);
            usort($list, fn ($a, $b) => [$b['total'], $best($a)] <=> [$a['total'], $best($b)]);

            return $list;
        }

        $ranked = $ranking->lastDays($this->range === '7d' ? 7 : 30, self::WINDOW_LIMIT);
        $translations = ArticleTranslation::query()->visible()
            ->whereIn('article_id', array_column($ranked, 'article_id'))
            ->whereHas('article')
            ->get()
            ->groupBy('article_id');

        $list = [];
        foreach ($ranked as $story) {
            $versions = $translations->get($story['article_id']);
            if ($versions === null) {
                continue;
            }

            $list[] = $this->row(
                $versions->keyBy(fn (ArticleTranslation $t) => $t->locale->value)->all(),
                ['ar' => $story['ar'], 'en' => $story['en']],
                [],
            );
        }

        return $list;
    }

    /**
     * @param  array<string, ArticleTranslation>  $versions  by locale
     * @param  array<string, int>  $reads  by locale
     * @param  array<string, int>  $ranks  by locale (the 24-hour list only)
     * @return array{title: string, locale: string, url: string|null, ar: int|null, en: int|null, ar_rank: int|null, en_rank: int|null, total: int, short: string}
     */
    private function row(array $versions, array $reads, array $ranks): array
    {
        $panel = Locale::current();
        $shown = $versions[$panel->value] ?? $versions[$panel->other()->value];
        $total = array_sum($reads);

        return [
            'title' => $shown->title,
            'locale' => $shown->locale->value,
            'url' => $shown->url(),
            'ar' => isset($versions['ar']) ? ($reads['ar'] ?? 0) : null,
            'en' => isset($versions['en']) ? ($reads['en'] ?? 0) : null,
            'ar_rank' => $ranks['ar'] ?? null,
            'en_rank' => $ranks['en'] ?? null,
            'total' => $total,
            'short' => ViewCount::compact($total, $panel),
        ];
    }
}
