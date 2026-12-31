<?php

namespace App\Services;

use App\Enums\Locale;
use App\Support\SiteDay;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Cookieless site traffic for the dashboard: one page view per public page a person opened, and one visitor per
 * person per Cairo day. Called by App\Http\Controllers\Site\SeenController, i.e. only when the page's own script ran
 * in a browser (resources/js/reader-count.js).
 *
 * Until 2027-01-01 every HTML page served was counted, unless the user agent admitted to being a crawler. In the
 * access logs of December 2026 about 95% of those "visitors" were crawlers with an ordinary browser's user agent:
 * one page per address, from data centres, never loading a style sheet or a picture.
 *
 * A visitor is recognised by hash_hmac(sha256, IP + user agent, APP_KEY + today's date): the salt changes every day
 * and is never stored, so neither the IP nor a stable identifier is kept and nobody can be followed from one day to
 * the next. Two queries: an insert-ignore of today's hash (new visitor or not) and an upsert of today's counter row.
 * No cookie is set. Crawlers that say so (ViewCounter's markers), requests without a user agent and signed-in staff
 * are skipped. A failure is reported, never thrown.
 */
final class SiteTraffic
{
    public function record(Request $request, Locale $locale): void
    {
        if (blank($request->userAgent()) || ViewCounter::isBotAgent($request->userAgent()) || $request->user() !== null) {
            return;
        }

        try {
            $day = SiteDay::today();
            $hash = hash_hmac('sha256', $request->ip().'|'.$request->userAgent(), config('app.key').'|'.$day);

            $new = DB::table('site_daily_visitors')->insertOrIgnore(['day' => $day, 'hash' => $hash]) > 0 ? 1 : 0;

            DB::table('site_daily_traffic')->upsert(
                [['day' => $day, 'locale' => $locale->value, 'page_views' => 1, 'visitors' => $new]],
                ['day', 'locale'],
                ['page_views' => DB::raw('page_views + 1'), 'visitors' => DB::raw("visitors + {$new}")],
            );
        } catch (Throwable $e) {
            report($e);
        }
    }
}
