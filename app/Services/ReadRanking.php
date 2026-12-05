<?php

namespace App\Services;

use App\Enums\Locale;
use App\Enums\TranslationStatus;
use App\Support\SiteDay;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The one place stories are ranked by reads, so the site's Most Read and the dashboard can never disagree.
 *
 * - last24Hours(): the site's Most Read (BBC/Guardian style). Reads in the ROLLING last 24 hours, i.e. the current
 *   UTC hour's bucket plus the 23 before it in article_hourly_views, for visible versions in one language that were
 *   published in the last PUBLISHED_WITHIN_DAYS days. Until the hourly table holds a bucket older than that window
 *   (the first day after it was deployed) it cannot tell 24 hours, so the ranking falls back to the daily rows of
 *   today and yesterday (Cairo days). Ties: the newer story first, then the higher id.
 * - lastDays(): the dashboard's 7/30-day tabs. Reads on the last $days Cairo days (today included), for stories
 *   whose version was published within those days, one row per story with each language's reads.
 *
 * Rankings are cached (site.cache.most_read, 5 minutes) as plain ids and numbers; callers re-read the models
 * through a visibility scope so an unpublished story drops out at once.
 */
final class ReadRanking
{
    public const PUBLISHED_WITHIN_DAYS = 3;

    public const HOURS = 24;

    /** @return array<int, int> translation id => reads in the last 24 hours, most read first */
    public function last24Hours(Locale $locale, int $limit = 5): array
    {
        return Cache::remember(
            "readership:24h:{$locale->value}:{$limit}",
            (int) config('site.cache.most_read'),
            fn () => $this->rankLast24Hours($locale, $limit),
        );
    }

    /**
     * @return list<array{article_id: int, ar: int, en: int, total: int}> most read first
     */
    public function lastDays(int $days, int $limit = 10): array
    {
        return Cache::remember(
            "readership:days:{$days}:{$limit}",
            (int) config('site.cache.analytics', 300),
            fn () => $this->rankLastDays($days, $limit),
        );
    }

    /** The first hour bucket inside the rolling window: the current hour and the 23 before it. */
    public static function windowStart(): CarbonImmutable
    {
        return CarbonImmutable::now('UTC')->startOfHour()->subHours(self::HOURS - 1);
    }

    /** True once the hourly table reaches back past the window, so it alone can answer "the last 24 hours". */
    public static function hourlyCoversWindow(): bool
    {
        return DB::table('article_hourly_views')->where('hour', '<', self::windowStart()->toDateTimeString())->exists();
    }

    /** @return array<int, int> */
    private function rankLast24Hours(Locale $locale, int $limit): array
    {
        $query = self::hourlyCoversWindow()
            ? DB::table('article_hourly_views as v')->where('v.hour', '>=', self::windowStart()->toDateTimeString())
            : DB::table('article_daily_views as v')->where('v.day', '>=', SiteDay::daysAgo(1));

        return $this->visibleStories($query, now()->subDays(self::PUBLISHED_WITHIN_DAYS))
            ->where('t.locale', $locale->value)
            ->groupBy('v.article_translation_id')
            ->selectRaw('v.article_translation_id as id, SUM(v.views) as total_reads')
            ->orderByRaw('SUM(v.views) DESC')
            ->orderByRaw('MAX(t.published_at) DESC')
            ->orderByDesc('v.article_translation_id')
            ->limit($limit)
            ->get()
            ->mapWithKeys(fn ($row) => [(int) $row->id => (int) $row->total_reads])
            ->all();
    }

    /** @return list<array{article_id: int, ar: int, en: int, total: int}> */
    private function rankLastDays(int $days, int $limit): array
    {
        $firstDay = SiteDay::daysAgo(max($days, 1) - 1);

        return $this->visibleStories(DB::table('article_daily_views as v')->where('v.day', '>=', $firstDay), SiteDay::startUtc($firstDay))
            ->groupBy('t.article_id')
            ->selectRaw(
                "t.article_id as article_id, SUM(CASE WHEN t.locale = 'ar' THEN v.views ELSE 0 END) as ar, "
                ."SUM(CASE WHEN t.locale = 'en' THEN v.views ELSE 0 END) as en, SUM(v.views) as total",
            )
            ->orderByRaw('SUM(v.views) DESC')
            ->orderByRaw('MAX(t.published_at) DESC')
            ->orderByDesc('t.article_id')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'article_id' => (int) $row->article_id,
                'ar' => (int) $row->ar,
                'en' => (int) $row->en,
                'total' => (int) $row->total,
            ])
            ->all();
    }

    /** Reads joined to versions that readers can see, published since $publishedSince, of stories not deleted. */
    private function visibleStories(Builder $reads, \DateTimeInterface $publishedSince): Builder
    {
        return $reads
            ->join('article_translations as t', 't.id', '=', 'v.article_translation_id')
            ->join('articles as a', 'a.id', '=', 't.article_id')
            ->where('t.status', TranslationStatus::Published->value)
            ->where('t.published_at', '<=', now())
            ->where('t.published_at', '>=', $publishedSince)
            ->whereNull('a.deleted_at');
    }
}
