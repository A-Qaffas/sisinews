<?php

namespace App\Services;

use App\Support\Matches\Teams;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Matches of Egyptian teams for the home page card (MatchCard). Two sources, both the owner's choice: ESPN's public
 * scoreboard for the African cups and the national team (2026-12-30), and TheSportsDB for the Egyptian league, which
 * ESPN does not have (2027-01-01). Runs ONLY from `php artisan sisi:matches` (the scheduler), never during a page
 * request. Neither source promises anything: a league that fails keeps its previous matches and logs a warning.
 *
 * Kept in the cache, not in site_settings: saving a setting empties the whole page cache (AppServiceProvider), which a
 * score changing every few minutes must not do. Cached pages pick a new score up within site.page_cache.ttl.
 */
final class MatchFeed
{
    public const URL = 'https://site.api.espn.com/apis/site/v2/sports/soccer/';

    /** "123" is TheSportsDB's public key for its free plan. */
    public const LEAGUE_URL = 'https://www.thesportsdb.com/api/v1/json/123/';

    public const CACHE_KEY = 'site:matches:v2';

    /** The Egyptian league's id at TheSportsDB; every other key of LEAGUES is an ESPN league code. */
    public const EGYPTIAN_LEAGUE = 4829;

    /** League => its name (lang layout.matches.leagues). */
    public const LEAGUES = [
        self::EGYPTIAN_LEAGUE => 'egyptian_league',
        'caf.champions' => 'caf_champions',
        'caf.confed' => 'caf_confed',
        'caf.nations' => 'afcon',
        'caf.nations_qual' => 'afcon_qual',
        'fifa.world' => 'world_cup',
        'fifa.worldq.caf' => 'world_cup_qual',
        'fifa.friendly' => 'friendly',
    ];

    /** Egyptian teams can go weeks without a match (international breaks, a winter stop). */
    public const DAYS_AHEAD = 35;

    /** A match can still change this long after its kick-off (extra time, penalties, a delay). */
    private const UNDERWAY_HOURS = 4;

    private const KEEP_HOURS = 36;

    private const USER_AGENT = 'Mozilla/5.0 (compatible; scoreboard-reader/1.0)';

    /** Every league, from yesterday to DAYS_AHEAD. Returns the leagues that failed. @return list<string> */
    public function refreshAll(): array
    {
        $now = CarbonImmutable::now('UTC');
        $from = $now->subDay()->startOfDay();
        $to = $now->addDays(self::DAYS_AHEAD)->endOfDay();

        $store = $this->stored();
        $failed = [];

        foreach (array_keys(self::LEAGUES) as $league) {
            $pages = $league === self::EGYPTIAN_LEAGUE ? $this->rounds() : self::months($from, $to);
            $matches = $pages === null ? null : $this->fetchAll($league, $pages);
            if ($matches === null) {
                $failed[] = (string) $league;

                continue;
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
     * Only the days (ESPN) or rounds (TheSportsDB) with a match being played now; no request at all when there is none.
     * With nothing stored yet (first run, cache cleared by a deploy) it fetches everything.
     *
     * @return list<string> the leagues that failed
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
            $pages = [];
            foreach ($entry['matches'] as $match) {
                if (self::underway($match)) {
                    $pages[] = $match['page'];
                }
            }
            if ($pages === []) {
                continue;
            }

            $read = $this->fetchAll($league, array_values(array_unique($pages, SORT_REGULAR)));
            if ($read === null) {
                $failed[] = (string) $league;

                continue;
            }
            $store[$league]['matches'] = $read + $entry['matches'];
            $changed = true;
        }

        if ($changed) {
            $this->store($store);
        }

        return $failed;
    }

    /** @return array<int|string, array{fetched_at: string, matches: array<int|string, array<string, mixed>>}> */
    public function stored(): array
    {
        $store = Cache::get(self::CACHE_KEY);

        return is_array($store) ? array_intersect_key($store, self::LEAGUES) : [];
    }

    /** @param  array<int|string, mixed>  $store */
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

    /** ESPN takes a day or a month, not a range. @return list<array{dates: string, limit: int}> */
    private static function months(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $months = [];
        for ($month = $from->startOfMonth(); $month->lessThanOrEqualTo($to); $month = $month->addMonth()) {
            $months[] = ['dates' => $month->format('Ym'), 'limit' => 300];
        }

        return $months;
    }

    /**
     * The round of the league's next match, the one before (it may hold today's finished matches) and the one after.
     * By round because TheSportsDB's free list by day stops at three matches. Empty between two seasons.
     *
     * @return list<array{id: int, r: int, s: string}>|null null when the request failed
     */
    private function rounds(): ?array
    {
        $json = $this->get(self::EGYPTIAN_LEAGUE, self::LEAGUE_URL.'eventsnextleague.php', ['id' => self::EGYPTIAN_LEAGUE]);
        if ($json === null) {
            return null;
        }

        $round = (int) ($json['events'][0]['intRound'] ?? 0);
        $season = (string) ($json['events'][0]['strSeason'] ?? '');
        if ($round < 1 || $season === '') {
            return [];
        }

        return array_map(
            fn (int $r) => ['id' => self::EGYPTIAN_LEAGUE, 'r' => $r, 's' => $season],
            range(max(1, $round - 1), $round + 1),
        );
    }

    /**
     * @param  list<array<string, int|string>>  $pages  query strings of the league's address
     * @return array<int|string, array<string, mixed>>|null keyed by match id; null when one request failed
     */
    private function fetchAll(int|string $league, array $pages): ?array
    {
        $matches = [];
        foreach ($pages as $page) {
            $egyptian = $league === self::EGYPTIAN_LEAGUE;
            $json = $this->get($league, $egyptian ? self::LEAGUE_URL.'eventsround.php' : self::URL.$league.'/scoreboard', $page);
            if ($json === null) {
                return null;
            }
            $matches += $egyptian ? self::readRound($json, $page) : self::readScoreboard($json);
        }

        return $matches;
    }

    /**
     * @param  array<string, int|string>  $query
     * @return array<string, mixed>|null the answer; null (and a warning in the log) when it is not a list of events
     */
    private function get(int|string $league, string $url, array $query): ?array
    {
        try {
            $response = Http::withUserAgent(self::USER_AGENT)->acceptJson()->connectTimeout(4)->timeout(12)->get($url, $query);
            $json = $response->successful() ? $response->json() : null;
            // TheSportsDB answers {"events": null} when there are none.
            if (is_array($json) && array_key_exists('events', $json) && (is_array($json['events']) || $json['events'] === null)) {
                return ['events' => $json['events'] ?? []];
            }
            $why = 'HTTP '.$response->status().': no list of events.';
        } catch (Throwable $e) {
            $why = $e->getMessage();
        }

        Log::warning("Matches: could not refresh {$league}; its last known matches stay. {$why}");

        return null;
    }

    /**
     * ESPN: only the matches of Egyptian teams. An event without two named teams or a valid time is skipped.
     *
     * @param  array{events: array<mixed>}  $json
     * @return array<int|string, array<string, mixed>>
     */
    private static function readScoreboard(array $json): array
    {
        $matches = [];
        foreach ($json['events'] as $event) {
            $competition = $event['competitions'][0] ?? null;
            if (! is_array($competition)) {
                continue;
            }

            $type = $event['status']['type'] ?? [];
            $name = (string) ($type['name'] ?? '');
            $state = match (true) {
                preg_match('/CANCEL|ABANDON|FORFEIT/', $name) === 1 => 'gone',
                preg_match('/POSTPONED|SUSPEND/', $name) === 1 => 'off',
                in_array($type['state'] ?? null, ['in', 'post'], true) => $type['state'],
                default => 'pre',
            };

            $sides = [];
            foreach ($competition['competitors'] ?? [] as $side) {
                $sides[$side['homeAway'] ?? ''] = [(int) ($side['team']['id'] ?? 0), $side['team']['displayName'] ?? null, $side['score'] ?? null];
            }

            $match = self::match($event['date'] ?? null, $state, $sides['home'] ?? null, $sides['away'] ?? null, ($competition['timeValid'] ?? true) === false);
            if ($match === null || array_intersect([$match['home']['id'], $match['away']['id']], Teams::EGYPTIAN) === []) {
                continue;
            }

            // ESPN files a match under its US Eastern date.
            $day = CarbonImmutable::parse($match['at'])->setTimezone('America/New_York')->format('Ymd');
            $matches['e'.($event['id'] ?? '')] = $match + ['page' => ['dates' => $day, 'limit' => 300]];
        }

        return $matches;
    }

    /**
     * TheSportsDB: every match of the round. Its team ids are stored negative, apart from ESPN's.
     *
     * @param  array{events: array<mixed>}  $json
     * @param  array<string, int|string>  $page
     * @return array<int|string, array<string, mixed>>
     */
    private static function readRound(array $json, array $page): array
    {
        $matches = [];
        foreach ($json['events'] as $event) {
            $status = strtoupper((string) ($event['strStatus'] ?? ''));
            $state = match (true) {
                in_array($status, ['CANC', 'ABD', 'AWD', 'WO'], true) => 'gone',
                in_array($status, ['PST', 'SUSP', 'INT'], true) || ($event['strPostponed'] ?? '') === 'yes' => 'off',
                in_array($status, ['FT', 'AET', 'PEN', 'MATCH FINISHED'], true) => 'post',
                in_array($status, ['1H', 'HT', '2H', 'ET', 'BT', 'P', 'LIVE'], true) => 'in',
                default => 'pre',
            };

            $match = self::match(
                $event['strTimestamp'] ?? null,
                $state,
                [-(int) ($event['idHomeTeam'] ?? 0), $event['strHomeTeam'] ?? null, $event['intHomeScore'] ?? null],
                [-(int) ($event['idAwayTeam'] ?? 0), $event['strAwayTeam'] ?? null, $event['intAwayScore'] ?? null],
                $status === 'TBD',
            );
            if ($match !== null) {
                $matches['s'.($event['idEvent'] ?? '')] = $match + ['page' => $page];
            }
        }

        return $matches;
    }

    /**
     * @param  array{int, mixed, mixed}|null  $home  id, name, score
     * @param  array{int, mixed, mixed}|null  $away
     * @return array{at: string, tbd: bool, state: string, seen: string, home: array{id: int, name: string, score: ?int}, away: array{id: int, name: string, score: ?int}}|null
     */
    private static function match(mixed $at, string $state, ?array $home, ?array $away, bool $tbd): ?array
    {
        $side = fn (?array $team): ?array => $team === null || ! is_string($team[1]) || $team[1] === '' ? null : [
            'id' => $team[0],
            'name' => mb_substr($team[1], 0, 60),
            'score' => in_array($state, ['in', 'post'], true) && is_numeric($team[2]) ? (int) $team[2] : null,
        ];
        $home = $side($home);
        $away = $side($away);

        if ($home === null || $away === null || ! is_string($at) || $at === '') {
            return null;
        }

        try {
            // Both send UTC; TheSportsDB does not say so in the value.
            $at = CarbonImmutable::parse($at, 'UTC')->utc()->toIso8601String();
        } catch (Throwable) {
            return null;
        }

        return ['at' => $at, 'tbd' => $tbd, 'state' => $state, 'seen' => CarbonImmutable::now()->toIso8601String(), 'home' => $home, 'away' => $away];
    }
}
