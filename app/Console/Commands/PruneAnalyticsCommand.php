<?php

namespace App\Console\Commands;

use App\Support\SiteDay;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Keeps the readership tables small (scheduled daily in routes/console.php):
 * - article_hourly_views: only the rolling 24-hour Most Read and "yesterday by this time" read it; 8 days are kept.
 * - site_daily_visitors: the salted visitor hashes are only needed while their day lasts; yesterday's and today's
 *   are kept (the daily counts live on in site_daily_traffic).
 * Daily reads (article_daily_views) and site_daily_traffic are kept for good.
 */
#[Signature('sisi:prune-analytics')]
#[Description('Delete hourly read buckets older than 8 days and visitor hashes older than yesterday')]
class PruneAnalyticsCommand extends Command
{
    public const HOURLY_DAYS = 8;

    public const VISITOR_DAYS = 2;

    public function handle(): int
    {
        $hourly = DB::table('article_hourly_views')
            ->where('hour', '<', now()->utc()->startOfHour()->subDays(self::HOURLY_DAYS)->toDateTimeString())
            ->delete();

        $visitors = DB::table('site_daily_visitors')
            ->where('day', '<', SiteDay::daysAgo(self::VISITOR_DAYS - 1))
            ->delete();

        $this->info("Deleted {$hourly} hourly read rows and {$visitors} visitor hashes.");

        return self::SUCCESS;
    }
}
