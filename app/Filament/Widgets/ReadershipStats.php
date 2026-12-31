<?php

namespace App\Filament\Widgets;

use App\Services\SiteAnalytics;
use App\Support\SiteDay;
use Carbon\CarbonImmutable;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Readership at a glance (Cairo days): reads today against yesterday by the same hour, reads over the last 7 and 30
 * complete days against the 7/30 days before, and visitors today and over the last 7 complete days. Visitors are
 * counted from the deploy of 2026-12 on (App\Services\SiteTraffic), so those cards say since when. A comparison that
 * reaches back to days when crawlers posing as browsers were counted is replaced by a note saying so.
 */
class ReadershipStats extends StatsOverviewWidget
{
    protected static ?int $sort = 3;

    protected ?string $pollingInterval = null;

    protected function getHeading(): ?string
    {
        return __('Readership');
    }

    protected function getStats(): array
    {
        $analytics = app(SiteAnalytics::class);
        $today = SiteDay::today();

        $readsToday = $analytics->readsBetween($today, $today);
        $yesterdaySoFar = $analytics->readsYesterdaySoFar();
        $todayCard = Stat::make(__('Reads today'), number_format($readsToday))->icon(Heroicon::OutlinedEye);
        if ($yesterdaySoFar === null) {
            $yesterday = SiteDay::daysAgo(1);
            $todayCard->description(__('Yesterday: :count', ['count' => number_format($analytics->readsBetween($yesterday, $yesterday))]));
        } elseif (SiteAnalytics::countedBots(SiteDay::daysAgo(1))) {
            $todayCard->description($this->sinceNote());
        } else {
            $this->compare($todayCard, $readsToday, $yesterdaySoFar, __('vs. yesterday by this hour'));
        }

        $first = $analytics->firstTrafficDay();

        return [
            $todayCard,
            $this->readsOver($analytics, 7),
            $this->readsOver($analytics, 30),
            $this->visitorsToday($analytics, $first),
            $this->visitorsOver($analytics, 7, $first),
        ];
    }

    /** Reads on the last $days complete days (yesterday and before), against the $days days before them. */
    private function readsOver(SiteAnalytics $analytics, int $days): Stat
    {
        $current = $analytics->readsBetween(SiteDay::daysAgo($days), SiteDay::daysAgo(1));
        $previous = $analytics->readsBetween(SiteDay::daysAgo(2 * $days), SiteDay::daysAgo($days + 1));

        $stat = Stat::make(__('Reads, last :days days', ['days' => $days]), number_format($current))
            ->icon(Heroicon::OutlinedChartBar);

        // Reads were first counted on 2026-11-22: a comparison against a period that started before the first counted
        // day would be against a partly empty period (+500000% or a fake drop), so it waits until the history is there.
        $firstRead = \Illuminate\Support\Facades\Cache::remember('analytics:first-read-day', 3600, fn () => \Illuminate\Support\Facades\DB::table('article_daily_views')->min('day'));
        if ($firstRead === null || $firstRead > SiteDay::daysAgo(2 * $days)) {
            return $stat->description(__('Comparison once :days days of earlier reads exist', ['days' => $days]));
        }

        if (SiteAnalytics::countedBots(SiteDay::daysAgo(2 * $days))) {
            return $stat->description($this->sinceNote());
        }

        return $this->compare($stat, $current, $previous, __('vs. the :days days before', ['days' => $days]));
    }

    private function visitorsToday(SiteAnalytics $analytics, ?string $first): Stat
    {
        $today = SiteDay::today();
        if ($first === null) {
            return Stat::make(__('Visitors today'), '—')
                ->description(__('Counting starts with the first visit after this update'))
                ->icon(Heroicon::OutlinedUsers);
        }

        $stat = Stat::make(__('Visitors today'), number_format($analytics->visitorsBetween($today, $today)))
            ->icon(Heroicon::OutlinedUsers);

        $yesterday = SiteDay::daysAgo(1);
        if (SiteAnalytics::countedBots($yesterday)) {
            return $stat->description($this->sinceNote());
        }

        return $first <= $yesterday
            ? $stat->description(__('Yesterday: :count', ['count' => number_format($analytics->visitorsBetween($yesterday, $yesterday))]))
            : $stat->description(__('Counted from :date', ['date' => $this->date($first)]));
    }

    /** A sum of daily visitors: the same person on two days counts twice (the visitor hash changes every day). */
    private function visitorsOver(SiteAnalytics $analytics, int $days, ?string $first): Stat
    {
        $from = SiteDay::daysAgo($days);
        $to = SiteDay::daysAgo(1);
        $label = __('Visitors, last :days days', ['days' => $days]);

        if ($first === null || $first > $to) {
            return Stat::make($label, '—')
                ->description($first === null ? __('No visits counted yet') : __('Counted from :date', ['date' => $this->date($first)]))
                ->icon(Heroicon::OutlinedUsers);
        }

        $stat = Stat::make($label, number_format($analytics->visitorsBetween($from, $to)))->icon(Heroicon::OutlinedUsers);

        if (SiteAnalytics::countedBots(max($first, $from))) {
            return $stat->description($this->sinceNote());
        }

        return $first > $from
            ? $stat->description(__('Counted from :date', ['date' => $this->date($first)]))
            : $stat->description(__('Daily visitors added up'));
    }

    private function compare(Stat $stat, int $current, int $previous, string $against): Stat
    {
        if ($previous === 0) {
            return $stat->description($against.': —');
        }

        $change = (int) round(($current - $previous) / $previous * 100);
        $up = $change >= 0;

        return $stat
            ->description(($up ? '+' : '').$change.'% '.$against)
            ->descriptionIcon($up ? Heroicon::ArrowTrendingUp : Heroicon::ArrowTrendingDown)
            ->color($up ? 'success' : 'danger');
    }

    private function sinceNote(): string
    {
        return __('Only real browsers since :date; earlier numbers included bots', ['date' => $this->date((string) SiteAnalytics::realReadersSince())]);
    }

    private function date(string $day): string
    {
        return CarbonImmutable::parse($day)->locale(app()->getLocale())->translatedFormat('j F');
    }
}
