<?php

namespace App\Services;

use App\Models\ArticleTranslation;
use App\Support\SiteDay;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Adds ONE view for a translation, at most once per session per translation, skipping bots and non-visible
 * translations: to today's article_daily_views row (a Cairo day, App\Support\SiteDay; rows before 2026-12-05 are UTC
 * days), to the current UTC hour's article_hourly_views row (the rolling 24-hour Most Read, App\Services\ReadRanking)
 * and to its view_count total. Each increment is an atomic upsert (no read-modify-write) and a failure is reported,
 * never thrown into the page render.
 */
final class ViewCounter
{
    /** Obvious crawlers and link-preview fetchers (matched case-insensitively in the user agent). */
    public const BOT_MARKERS = ['bot', 'crawl', 'spider', 'slurp', 'preview'];

    /** The story page stores the translation id here, so App\Http\Middleware\CachePublicPages can count a cached read. */
    public const TRANSLATION_ATTRIBUTE = 'sisi.story.translation';

    private const SESSION_KEY = 'viewed_translations';

    /** Bounds the session payload for a reader who opens hundreds of stories. */
    private const REMEMBERED = 300;

    public function record(ArticleTranslation $t, Request $request): void
    {
        // HEAD requests are routed to the GET handler, and a request without a session
        // cannot be de-duplicated, so neither may inflate the counter.
        if (! $request->isMethod('GET') || ! $request->hasSession() || ! $t->isVisible() || $this->isBot($request)) {
            return;
        }

        $session = $request->session();
        $seen = (array) $session->get(self::SESSION_KEY, []);
        $id = (int) $t->getKey();

        if (in_array($id, $seen, true)) {
            return;
        }

        try {
            DB::table('article_daily_views')->upsert(
                [['article_translation_id' => $id, 'day' => SiteDay::today(), 'views' => 1]],
                ['article_translation_id', 'day'],
                ['views' => DB::raw('views + 1')],
            );
            DB::table('article_hourly_views')->upsert(
                [['article_translation_id' => $id, 'hour' => now()->utc()->startOfHour()->toDateTimeString(), 'views' => 1]],
                ['article_translation_id', 'hour'],
                ['views' => DB::raw('views + 1')],
            );
            // The running total shown beside the story. A query, not the model: updated_at must not move.
            DB::table('article_translations')->where('id', $id)->increment('view_count');
        } catch (Throwable $e) {
            report($e);

            return;
        }

        $seen[] = $id;
        $session->put(self::SESSION_KEY, array_slice($seen, -self::REMEMBERED));
    }

    private function isBot(Request $request): bool
    {
        return self::isBotAgent($request->userAgent());
    }

    /** Shared with App\Http\Middleware\CountSiteTraffic so reads and page views skip the same crawlers. */
    public static function isBotAgent(?string $userAgent): bool
    {
        $agent = strtolower((string) $userAgent);

        foreach (self::BOT_MARKERS as $marker) {
            if (str_contains($agent, $marker)) {
                return true;
            }
        }

        return false;
    }
}
