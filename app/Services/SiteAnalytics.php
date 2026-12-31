<?php

namespace App\Services;

use App\Enums\Locale;
use App\Enums\TranslationStatus;
use App\Support\SiteDay;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The dashboard's readership numbers, aggregated in SQL and cached for site.cache.analytics (5 minutes).
 * Days are Cairo dates (App\Support\SiteDay), inclusive at both ends.
 *
 * - Reads come from article_daily_views (kept for good; rows written before 2026-12-05 carry UTC dates) and, for
 *   "yesterday by this time", from article_hourly_views (8 days).
 * - Page views and visitors come from site_daily_traffic, which starts empty at deploy. A visitor is unique per day
 *   only (the hash salt changes daily), so a multi-day figure is a sum of daily visitors.
 */
final class SiteAnalytics
{
    /**
     * True when $day lies before the first full day on which only real browsers were counted. Until then crawlers posing
     * as browsers were counted too, so a comparison across that day would show a collapse that never happened.
     */
    public static function countedBots(string $day): bool
    {
        $since = self::realReadersSince();

        return $since !== null && $day < $since;
    }

    /** The first full Cairo day with real browsers only (Y-m-d), or null when there was no change of method. */
    public static function realReadersSince(): ?string
    {
        return config('site.real_readers_since') ?: null;
    }

    public function readsBetween(string $from, string $to): int
    {
        return $this->cached("reads:{$from}:{$to}", fn () => (int) DB::table('article_daily_views')
            ->whereBetween('day', [$from, $to])
            ->sum('views'));
    }

    /** Reads yesterday from the start of the Cairo day up to the same hour as now; null until the hourly rows reach that far. */
    public function readsYesterdaySoFar(): ?int
    {
        $start = SiteDay::startUtc(SiteDay::daysAgo(1))->toDateTimeString();

        return $this->cached('reads:yesterday-so-far:'.now()->format('YmdH'), function () use ($start) {
            if (! DB::table('article_hourly_views')->where('hour', '<', $start)->exists()) {
                return null;
            }

            return (int) DB::table('article_hourly_views')
                ->where('hour', '>=', $start)
                ->where('hour', '<=', now()->utc()->subDay()->startOfHour()->toDateTimeString())
                ->sum('views');
        });
    }

    /**
     * Reads per day and language for the last $days days, today included.
     *
     * @return array{days: list<string>, ar: list<int>, en: list<int>}
     */
    public function dailyReads(int $days): array
    {
        $first = SiteDay::daysAgo($days - 1);

        return $this->cached("daily-reads:{$days}:".SiteDay::today(), function () use ($days, $first) {
            $rows = DB::table('article_daily_views as v')
                ->join('article_translations as t', 't.id', '=', 'v.article_translation_id')
                ->where('v.day', '>=', $first)
                ->groupBy('v.day', 't.locale')
                ->selectRaw('v.day as day, t.locale as locale, SUM(v.views) as total')
                ->get();

            $byDay = [];
            foreach ($rows as $row) {
                $byDay[substr((string) $row->day, 0, 10)][$row->locale] = (int) $row->total;
            }

            $series = ['days' => [], 'ar' => [], 'en' => []];
            foreach ($this->dayRange($days) as $day) {
                $series['days'][] = $day;
                $series['ar'][] = $byDay[$day][Locale::Ar->value] ?? 0;
                $series['en'][] = $byDay[$day][Locale::En->value] ?? 0;
            }

            return $series;
        });
    }

    /**
     * Page views and visitors per day for the last $days days (today included), from the first counted day on.
     *
     * @return array{days: list<string>, page_views: list<int>, visitors: list<int>}
     */
    public function dailyTraffic(int $days): array
    {
        return $this->cached("daily-traffic:{$days}:".SiteDay::today(), function () use ($days) {
            $rows = DB::table('site_daily_traffic')
                ->where('day', '>=', SiteDay::daysAgo($days - 1))
                ->groupBy('day')
                ->selectRaw('day, SUM(page_views) as page_views, SUM(visitors) as visitors')
                ->get()
                ->keyBy(fn ($row) => substr((string) $row->day, 0, 10));

            $first = $this->firstTrafficDay();
            $series = ['days' => [], 'page_views' => [], 'visitors' => []];
            foreach ($this->dayRange($days) as $day) {
                if ($first === null || $day < $first) {
                    continue;
                }
                $series['days'][] = $day;
                $series['page_views'][] = (int) ($rows->get($day)->page_views ?? 0);
                $series['visitors'][] = (int) ($rows->get($day)->visitors ?? 0);
            }

            return $series;
        });
    }

    public function visitorsBetween(string $from, string $to): int
    {
        return $this->cached("visitors:{$from}:{$to}", fn () => (int) DB::table('site_daily_traffic')
            ->whereBetween('day', [$from, $to])
            ->sum('visitors'));
    }

    /** The first Cairo day with counted traffic (the deploy day), or null before the first visit. */
    public function firstTrafficDay(): ?string
    {
        $first = DB::table('site_daily_traffic')->min('day');

        return $first === null ? null : substr((string) $first, 0, 10);
    }

    /** @return list<array{name: string, reads: int}> sections by reads on the last $days days (today included) */
    public function topCategories(int $days, Locale $nameIn, int $limit = 8): array
    {
        return $this->cached("top-categories:{$days}:{$nameIn->value}:{$limit}", fn () => $this->readsOfStories($days)
            ->leftJoin('category_translations as ct', fn ($join) => $join
                ->on('ct.category_id', '=', 'a.category_id')
                ->where('ct.locale', '=', $nameIn->value))
            ->groupBy('a.category_id')
            ->selectRaw('MAX(ct.name) as name, SUM(v.views) as total')
            ->orderByRaw('SUM(v.views) DESC')
            ->orderBy('a.category_id')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => ['name' => (string) ($row->name ?? '—'), 'reads' => (int) $row->total])
            ->all());
    }

    /**
     * @return list<array{name: string, reads: int}> writers (story authors) by reads on the last $days days, named as
     * the site names them in $nameIn (User::displayName(): the Arabic name when there is one, else the Latin one)
     */
    public function topWriters(int $days, Locale $nameIn = Locale::En, int $limit = 8): array
    {
        $name = $nameIn === Locale::Ar ? "MAX(COALESCE(NULLIF(u.name_ar, ''), u.name))" : 'MAX(u.name)';

        return $this->cached("top-writers:{$days}:{$nameIn->value}:{$limit}", fn () => $this->readsOfStories($days)
            ->leftJoin('users as u', 'u.id', '=', 'a.author_id')
            ->groupBy('a.author_id')
            ->selectRaw($name.' as name, SUM(v.views) as total')
            ->orderByRaw('SUM(v.views) DESC')
            ->orderBy('a.author_id')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => ['name' => (string) ($row->name ?? '—'), 'reads' => (int) $row->total])
            ->all());
    }

    /** Reads on the last $days days of published versions of stories that are not deleted (whenever published). */
    private function readsOfStories(int $days): Builder
    {
        return DB::table('article_daily_views as v')
            ->join('article_translations as t', 't.id', '=', 'v.article_translation_id')
            ->join('articles as a', 'a.id', '=', 't.article_id')
            ->where('v.day', '>=', SiteDay::daysAgo($days - 1))
            ->where('t.status', TranslationStatus::Published->value)
            ->whereNull('a.deleted_at');
    }

    /** @return list<string> the last $days Cairo dates, oldest first, today last */
    private function dayRange(int $days): array
    {
        $range = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $range[] = SiteDay::daysAgo($i);
        }

        return $range;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $compute
     * @return T
     */
    private function cached(string $key, Closure $compute): mixed
    {
        return Cache::remember("readership:{$key}", (int) config('site.cache.analytics', 300), $compute);
    }
}
