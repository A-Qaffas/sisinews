<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Football fixtures and scores for the home page card (MatchCard), read from ESPN's public scoreboard (the owner's
 * choice, 2026-12-30). Runs ONLY from `php artisan sisi:matches` (the scheduler), never during a page request.
 *
 * The endpoint is undocumented and carries no promise: a league that fails keeps its previous matches and logs a
 * warning. ESPN has no Egyptian league; the Egyptian clubs appear through the African cups.
 *
 * Kept in the cache, not in site_settings: saving a setting empties the whole page cache (AppServiceProvider), which a
 * score changing every few minutes must not do. Cached pages pick a new score up within site.page_cache.ttl.
 */
final class MatchFeed
{
    public const URL = 'https://site.api.espn.com/apis/site/v2/sports/soccer/';

    public const CACHE_KEY = 'site:matches:v1';

    /** ESPN league code => our key (lang layout.matches.leagues), most important for an Egyptian reader first. */
    public const LEAGUES = [
        'caf.champions' => 'caf_champions',
        'caf.confed' => 'caf_confed',
        'caf.nations' => 'afcon',
        'caf.nations_qual' => 'afcon_qual',
        'fifa.world' => 'world_cup',
        'fifa.worldq.caf' => 'world_cup_qual',
        'fifa.friendly' => 'friendly',
        'uefa.champions' => 'ucl',
        'eng.1' => 'premier_league',
        'esp.1' => 'laliga',
        'ksa.1' => 'saudi',
        'ita.1' => 'serie_a',
        'ger.1' => 'bundesliga',
        'fra.1' => 'ligue_1',
        'uefa.europa' => 'europa',
    ];

    /** Fixtures are kept this many days ahead: enough to bridge a week without a match. */
    public const DAYS_AHEAD = 8;

    /** A match can still change this long after its kick-off (extra time, penalties, a delay). */
    private const UNDERWAY_HOURS = 4;

    private const KEEP_HOURS = 36;

    private const USER_AGENT = 'Mozilla/5.0 (compatible; scoreboard-reader/1.0)';

    /** Every league, from yesterday to DAYS_AHEAD. Returns the ESPN codes that failed. @return list<string> */
    public function refreshAll(): array
    {
        $now = CarbonImmutable::now('UTC');
        $from = $now->subDay()->startOfDay();
        $to = $now->addDays(self::DAYS_AHEAD)->endOfDay();
        // The endpoint takes a day or a month, not a range.
        $months = array_values(array_unique([$from->format('Ym'), $to->format('Ym')]));

        $store = $this->stored();
        $failed = [];

        foreach (array_keys(self::LEAGUES) as $league) {
            $matches = [];
            foreach ($months as $month) {
                $read = $this->fetch($league, $month);
                if ($read === null) {
                    $failed[] = $league;

                    continue 2;
                }
                $matches += $read;
            }

            $store[$league] = [
                'fetched_at' => $now->toIso8601String(),
                'matches' => array_filter($matches, fn (array $m) => CarbonImmutable::parse($m['at'])->betweenIncluded($from, $to)),
            ];
        }

        $this->store($store);

        return $failed;
    }

    /**
     * Only the days with a match being played now; no request at all when there is none. With nothing stored yet (first
     * run, cache cleared by a deploy) it fetches everything.
     *
     * @return list<string> the ESPN codes that failed
     */
    public function refreshLive(): array
    {
        $store = $this->stored();
        if ($store === []) {
            return $this->refreshAll();
        }

        $failed = [];
        $changed = false;

        foreach ($store as $league => $entry) {
            $days = [];
            foreach ($entry['matches'] as $match) {
                if (self::underway($match)) {
                    // ESPN files a match under its US Eastern date.
                    $days[CarbonImmutable::parse($match['at'])->setTimezone('America/New_York')->format('Ymd')] = true;
                }
            }

            foreach (array_keys($days) as $day) {
                $read = $this->fetch($league, (string) $day);
                if ($read === null) {
                    $failed[] = $league;

                    continue;
                }
                $store[$league]['matches'] = $read + $store[$league]['matches'];
                $changed = true;
            }
        }

        if ($changed) {
            $this->store($store);
        }

        return array_values(array_unique($failed));
    }

    /** @return array<string, array{fetched_at: string, matches: array<int|string, array<string, mixed>>}> */
    public function stored(): array
    {
        $store = Cache::get(self::CACHE_KEY);

        return is_array($store) ? array_intersect_key($store, self::LEAGUES) : [];
    }

    /** @param  array<string, mixed>  $store */
    private function store(array $store): void
    {
        if ($store !== []) {
            Cache::put(self::CACHE_KEY, $store, now()->addHours(self::KEEP_HOURS));
        }
    }

    /** @param  array<string, mixed>  $match */
    private static function underway(array $match): bool
    {
        $at = CarbonImmutable::parse($match['at']);

        return in_array($match['state'], ['pre', 'in'], true)
            && $at->lessThanOrEqualTo(now()->addMinutes(5))
            && $at->greaterThan(now()->subHours(self::UNDERWAY_HOURS));
    }

    /** @return array<int|string, array<string, mixed>>|null keyed by match id; null when the request failed */
    private function fetch(string $league, string $dates): ?array
    {
        try {
            $response = Http::withUserAgent(self::USER_AGENT)->acceptJson()->connectTimeout(4)->timeout(12)
                ->get(self::URL.$league.'/scoreboard', ['dates' => $dates, 'limit' => 300]);
            $matches = $response->successful() ? self::read($response->json()) : null;
        } catch (Throwable $e) {
            return $this->failed($league, $e->getMessage());
        }

        return $matches ?? $this->failed($league, 'HTTP '.$response->status().': no list of events.');
    }

    private function failed(string $league, string $why): null
    {
        Log::warning("Matches: could not refresh {$league}; its last known matches stay. {$why}");

        return null;
    }

    /**
     * The matches in a scoreboard answer. An event without two named teams or a valid time is skipped.
     *
     * @return array<int|string, array{at: string, tbd: bool, state: string, seen: string, home: array{id: int, name: string, score: ?int}, away: array{id: int, name: string, score: ?int}}>|null
     */
    public static function read(mixed $json): ?array
    {
        if (! is_array($json) || ! is_array($json['events'] ?? null)) {
            return null;
        }

        $matches = [];
        foreach ($json['events'] as $event) {
            $competition = $event['competitions'][0] ?? null;
            $id = $event['id'] ?? null;
            if (! is_array($competition) || ! is_scalar($id)) {
                continue;
            }

            try {
                $at = CarbonImmutable::parse((string) ($event['date'] ?? throw new \UnexpectedValueException))->utc()->toIso8601String();
            } catch (Throwable) {
                continue;
            }

            $state = self::state($event['status']['type'] ?? $competition['status']['type'] ?? []);
            $sides = [];
            foreach ($competition['competitors'] ?? [] as $side) {
                $name = $side['team']['displayName'] ?? null;
                if (in_array($side['homeAway'] ?? null, ['home', 'away'], true) && is_string($name) && $name !== '') {
                    $score = $side['score'] ?? null;
                    $sides[$side['homeAway']] = [
                        'id' => (int) ($side['team']['id'] ?? 0),
                        'name' => mb_substr($name, 0, 60),
                        'score' => in_array($state, ['in', 'post'], true) && is_numeric($score) ? (int) $score : null,
                    ];
                }
            }

            if (count($sides) === 2) {
                $matches[(string) $id] = [
                    'at' => $at,
                    'tbd' => ($competition['timeValid'] ?? true) === false,
                    'state' => $state,
                    'seen' => CarbonImmutable::now()->toIso8601String(),
                    'home' => $sides['home'],
                    'away' => $sides['away'],
                ];
            }
        }

        return $matches;
    }

    /** 'pre' | 'in' | 'post' | 'off' (postponed) | 'gone' (cancelled, abandoned: never printed). */
    private static function state(mixed $type): string
    {
        $name = is_array($type) ? (string) ($type['name'] ?? '') : '';

        return match (true) {
            preg_match('/CANCEL|ABANDON|FORFEIT/', $name) === 1 => 'gone',
            preg_match('/POSTPONED|SUSPEND/', $name) === 1 => 'off',
            ($type['state'] ?? null) === 'in' => 'in',
            ($type['state'] ?? null) === 'post' => 'post',
            default => 'pre',
        };
    }
}
