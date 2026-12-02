<?php

namespace App\Filament\Widgets;

use App\Enums\Locale;
use App\Enums\TranslationStatus;
use App\Models\ArticleTranslation;
use App\Support\ViewCount;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\DB;

/**
 * Dashboard: the five most read stories today and over the last seven days, both languages, with their read counts
 * (newsroom meeting, 2026-12-02: views in the panel "بشكل ظريف"). Counts come from article_daily_views, the same
 * rows the site's Most Read list ranks; days are the counter's own (application-time) dates.
 */
class MostReadStories extends Widget
{
    private const LIMIT = 5;

    protected static ?int $sort = 5;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.most-read-stories';

    /** @return array<string, list<array{title: string, locale: string, url: string|null, views: int, short: string}>> */
    protected function getViewData(): array
    {
        return [
            'periods' => [
                __('Most read today') => $this->ranked(0),
                __('Most read this week') => $this->ranked(6),
            ],
        ];
    }

    /** @return list<array{title: string, locale: string, url: string|null, views: int, short: string}> */
    private function ranked(int $daysBack): array
    {
        $rows = DB::table('article_daily_views')
            ->where('day', '>=', now()->subDays($daysBack)->toDateString())
            ->groupBy('article_translation_id')
            ->selectRaw('article_translation_id, SUM(views) as total')
            ->orderByDesc('total')
            ->orderByDesc('article_translation_id')
            ->limit(self::LIMIT * 2)
            ->pluck('total', 'article_translation_id');

        $stories = ArticleTranslation::query()
            ->whereKey($rows->keys())
            ->whereHas('article')
            ->get(['id', 'article_id', 'locale', 'title', 'slug', 'status', 'published_at'])
            ->keyBy('id');

        $list = [];
        foreach ($rows as $id => $total) {
            $story = $stories->get($id);
            if ($story === null) {
                continue;
            }

            $list[] = [
                'title' => $story->title,
                'locale' => $story->locale->value,
                'url' => $story->status === TranslationStatus::Published ? $story->url() : null,
                'views' => (int) $total,
                'short' => ViewCount::compact((int) $total, Locale::tryFrom(app()->getLocale()) ?? Locale::Ar),
            ];
        }

        return array_slice($list, 0, self::LIMIT);
    }
}
