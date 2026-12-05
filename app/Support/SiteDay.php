<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Readership days are Cairo days (config site.timezone); the application clock and the database stay in UTC.
 * Every counter and report that speaks of "today" or "the last 7 days" goes through here.
 */
final class SiteDay
{
    public static function timezone(): string
    {
        return (string) config('site.timezone', 'Africa/Cairo');
    }

    /** Today's Cairo date, Y-m-d. */
    public static function today(): string
    {
        return self::now()->toDateString();
    }

    /** The Cairo date $days before today, Y-m-d. */
    public static function daysAgo(int $days): string
    {
        return self::now()->startOfDay()->subDays($days)->toDateString();
    }

    /** The UTC instant at which the Cairo day $date (Y-m-d) begins. */
    public static function startUtc(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, self::timezone())->startOfDay()->utc();
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::timezone());
    }
}
