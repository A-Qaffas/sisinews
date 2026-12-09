<?php

namespace App\Http\Middleware;

use App\Enums\Locale;
use App\Services\ViewCounter;
use App\Support\SiteDay;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Cookieless site traffic for the dashboard: one page view per public HTML page served (GET, status 200), and one
 * visitor per person per Cairo day. Runs on the public {locale} routes only (never /admin, assets, feeds or
 * redirects); skips crawlers (ViewCounter's markers), requests without a user agent and signed-in staff.
 *
 * A visitor is recognised by hash_hmac(sha256, IP + user agent, APP_KEY + today's date): the salt changes every day
 * and is never stored, so neither the IP nor a stable identifier is kept and nobody can be followed from one day to
 * the next. Two queries per page: an insert-ignore of today's hash (new visitor or not) and an upsert of today's
 * counter row. No cookie is set. A failure is reported, never thrown into the page.
 *
 * Pages served from the page cache (App\Http\Middleware\CachePublicPages, which runs inside this one) are counted
 * too; nothing caches pages before PHP (they are sent with no-cache), so every page view reaches here.
 */
class CountSiteTraffic
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($this->counts($request, $response)) {
            $this->record($request);
        }

        return $response;
    }

    private function counts(Request $request, Response $response): bool
    {
        return $request->isMethod('GET')
            && $response->getStatusCode() === 200
            && str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')
            && filled($request->userAgent())
            && ! ViewCounter::isBotAgent($request->userAgent())
            && $request->user() === null;
    }

    private function record(Request $request): void
    {
        try {
            $day = SiteDay::today();
            $locale = (Locale::tryFrom((string) $request->route('locale')) ?? Locale::default())->value;
            $hash = hash_hmac('sha256', $request->ip().'|'.$request->userAgent(), config('app.key').'|'.$day);

            $new = DB::table('site_daily_visitors')->insertOrIgnore(['day' => $day, 'hash' => $hash]) > 0 ? 1 : 0;

            DB::table('site_daily_traffic')->upsert(
                [['day' => $day, 'locale' => $locale, 'page_views' => 1, 'visitors' => $new]],
                ['day', 'locale'],
                ['page_views' => DB::raw('page_views + 1'), 'visitors' => DB::raw("visitors + {$new}")],
            );
        } catch (Throwable $e) {
            report($e);
        }
    }
}
