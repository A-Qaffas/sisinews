<?php

namespace App\Services;

use App\Enums\Locale;
use App\Support\Matches\Teams;
use Carbon\CarbonImmutable;

/**
 * The matches card on the home page, under the prayer times (owner, 2026-12-30; it took the place of "top stories"):
 * the next matches of Egyptian teams, today's (Cairo day) with their scores first. Reads only what MatchFeed stored;
 * null when there is nothing fresh enough to print.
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

    /** @return list<array{league: string, day: string, home: string, away: string, state: string, time: string, iso: string, score: ?array{int, int}}>|null */
    public function forLocale(Locale $locale, ?CarbonImmutable $now = null): ?array
    {
        $now = ($now ?? CarbonImmutable::now())->setTimezone(config('site.timezone'));
        $today = $now->toDateString();

        $list = array_filter($this->matches($now), function (array $match) use ($today): bool {
            $day = $match['at']->toDateString();

            return match ($match['state']) {
                // Kicked off before midnight and still being played.
                'in' => true,
                // A postponed match keeps its old date until it gets a new one: news on the day only.
                'off' => $day === $today,
                'gone' => false,
                default => $day >= $today,
            };
        });

        if ($list === []) {
            return null;
        }

        $first = fn (array $match): int => array_intersect([$match['home']['id'], $match['away']['id']], Teams::FIRST) === [] ? 1 : 0;
        usort($list, fn (array $a, array $b) => $a['at'] <=> $b['at'] ?: $first($a) <=> $first($b));

        return array_map(fn (array $match) => [
            'league' => __('layout.matches.leagues.'.MatchFeed::LEAGUES[$match['league']], [], $locale->value),
            'day' => match ($match['at']->toDateString()) {
                $today => __('layout.matches.today', [], $locale->value),
                $now->addDay()->toDateString() => __('layout.matches.tomorrow', [], $locale->value),
                default => $match['at']->locale($locale->value)->translatedFormat('l j F'),
            },
            'home' => Teams::name($match['home']['id'], $match['home']['name'], $locale),
            'away' => Teams::name($match['away']['id'], $match['away']['name'], $locale),
            'state' => $match['state'],
            'time' => $match['tbd'] ? __('layout.matches.tbd', [], $locale->value) : InfoBar::clock($match['at'], $locale),
            'iso' => $match['at']->toIso8601String(),
            'score' => $match['home']['score'] !== null && $match['away']['score'] !== null
                ? [$match['home']['score'], $match['away']['score']]
                : null,
        ], array_slice($list, 0, self::LIMIT));
    }

    /** @return list<array<string, mixed>> */
    private function matches(CarbonImmutable $now): array
    {
        $matches = [];

        foreach ($this->feed->stored() as $league => $entry) {
            if (CarbonImmutable::parse($entry['fetched_at'])->lessThan($now->subHours(self::FIXTURES_MAX_AGE_HOURS))) {
                continue;
            }

            foreach ($entry['matches'] as $match) {
                if ($match['state'] === 'in' && CarbonImmutable::parse($match['seen'])->lessThan($now->subMinutes(self::LIVE_MAX_AGE_MINUTES))) {
                    $match['state'] = 'pre';
                    $match['home']['score'] = $match['away']['score'] = null;
                }

                $matches[] = [
                    ...$match,
                    'league' => $league,
                    'at' => CarbonImmutable::parse($match['at'])->setTimezone(config('site.timezone')),
                ];
            }
        }

        return $matches;
    }
}
