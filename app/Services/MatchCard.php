<?php

namespace App\Services;

use App\Enums\Locale;
use App\Support\Matches\Teams;
use Carbon\CarbonImmutable;

/**
 * The matches card on the home page, under the prayer times (owner, 2026-12-30; it took the place of "top stories").
 * Shows today's matches (Cairo day), or the next day that has any. Egyptian sides come first, then the big clubs, then
 * MatchFeed::LEAGUES order. Reads only what MatchFeed stored; null when there is nothing fresh enough to print.
 */
final class MatchCard
{
    /** What fits beside the slider under the prayer times. */
    public const LIMIT = 5;

    /** Fixtures from a league not read for this long may have moved: they are not printed. */
    private const FIXTURES_MAX_AGE_HOURS = 24;

    /** A running score older than this is not "live" any more: only the kick-off time is printed. */
    private const LIVE_MAX_AGE_MINUTES = 30;

    public function __construct(private MatchFeed $feed) {}

    /**
     * @return array{when: string, date: string, list: list<array{league: string, home: string, away: string, state: string, time: string, iso: string, score: ?array{int, int}}>}|null
     */
    public function forLocale(Locale $locale, ?CarbonImmutable $now = null): ?array
    {
        $now = ($now ?? CarbonImmutable::now())->setTimezone(config('site.timezone'))->locale($locale->value);
        $today = $now->toDateString();

        $days = [];
        foreach ($this->matches($now) as $match) {
            $day = $match['at']->toDateString();
            // A match that kicked off before midnight and is still being played belongs to today's list.
            if ($day < $today && $match['state'] === 'in') {
                $day = $today;
            }
            if ($day >= $today) {
                $days[$day][] = $match;
            }
        }

        if ($days === []) {
            return null;
        }

        ksort($days);
        $day = (string) array_key_first($days);
        $list = $days[$day];
        usort($list, fn (array $a, array $b) => $a['rank'] <=> $b['rank'] ?: $a['at'] <=> $b['at']);
        $list = array_slice($list, 0, self::LIMIT);

        $date = CarbonImmutable::parse($day, config('site.timezone'))->locale($locale->value);

        return [
            'when' => match ($day) {
                $today => 'today',
                $now->addDay()->toDateString() => 'tomorrow',
                default => 'next',
            },
            'date' => $date->translatedFormat('l j F'),
            'list' => array_map(fn (array $match) => [
                'league' => __('layout.matches.leagues.'.MatchFeed::LEAGUES[$match['league']], [], $locale->value),
                'home' => Teams::name($match['home']['id'], $match['home']['name'], $locale),
                'away' => Teams::name($match['away']['id'], $match['away']['name'], $locale),
                'state' => $match['state'],
                'time' => $match['tbd'] ? __('layout.matches.tbd', [], $locale->value) : InfoBar::clock($match['at'], $locale),
                'iso' => $match['at']->toIso8601String(),
                'score' => $match['home']['score'] !== null && $match['away']['score'] !== null
                    ? [$match['home']['score'], $match['away']['score']]
                    : null,
            ], $list),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function matches(CarbonImmutable $now): array
    {
        $order = array_flip(array_keys(MatchFeed::LEAGUES));
        $matches = [];

        foreach ($this->feed->stored() as $league => $entry) {
            if (CarbonImmutable::parse($entry['fetched_at'])->lessThan($now->subHours(self::FIXTURES_MAX_AGE_HOURS))) {
                continue;
            }

            foreach ($entry['matches'] as $match) {
                $ids = [$match['home']['id'], $match['away']['id']];
                $egyptian = array_intersect($ids, Teams::EGYPTIAN) !== [];

                // Friendlies all over the world every day: only Egypt's own.
                if ($match['state'] === 'gone' || ($league === 'fifa.friendly' && ! $egyptian)) {
                    continue;
                }

                if ($match['state'] === 'in' && CarbonImmutable::parse($match['seen'])->lessThan($now->subMinutes(self::LIVE_MAX_AGE_MINUTES))) {
                    $match['state'] = 'pre';
                    $match['home']['score'] = $match['away']['score'] = null;
                }

                $importance = match (true) {
                    $egyptian => 0,
                    array_intersect($ids, Teams::BIG) !== [] => 1,
                    default => 2,
                };

                $matches[] = [
                    ...$match,
                    'league' => $league,
                    'at' => CarbonImmutable::parse($match['at'])->setTimezone(config('site.timezone')),
                    'rank' => $importance * 100 + $order[$league],
                ];
            }
        }

        return $matches;
    }
}
