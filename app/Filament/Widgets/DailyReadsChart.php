<?php

namespace App\Filament\Widgets;

use App\Services\SiteAnalytics;
use App\Support\SiteDay;
use Carbon\CarbonImmutable;
use Filament\Widgets\ChartWidget;

/** Reads per Cairo day over the last 30 days (today included), one line per language. */
class DailyReadsChart extends ChartWidget
{
    public const DAYS = 30;

    protected static ?int $sort = 4;

    protected ?string $pollingInterval = null;

    protected ?string $maxHeight = '260px';

    public function getHeading(): string
    {
        return __('Daily reads, last 30 days');
    }

    public function getDescription(): ?string
    {
        return self::sinceNote();
    }

    /** Shown while the chart still holds days on which crawlers posing as browsers were counted. */
    public static function sinceNote(): ?string
    {
        return SiteAnalytics::countedBots(SiteDay::daysAgo(self::DAYS - 1))
            ? __('Only real browsers since :date; earlier numbers included bots', ['date' => self::labels([(string) SiteAnalytics::realReadersSince()])[0]])
            : null;
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        $series = app(SiteAnalytics::class)->dailyReads(self::DAYS);

        return [
            'datasets' => [
                ['label' => __('Arabic'), 'data' => $series['ar'], 'borderColor' => '#b91c1c', 'backgroundColor' => '#b91c1c'],
                ['label' => __('English'), 'data' => $series['en'], 'borderColor' => '#1e3a5f', 'backgroundColor' => '#1e3a5f'],
            ],
            'labels' => self::labels($series['days']),
        ];
    }

    /**
     * @param  list<string>  $days
     * @return list<string>
     */
    public static function labels(array $days): array
    {
        return array_map(fn (string $day) => CarbonImmutable::parse($day)->locale(app()->getLocale())->translatedFormat('j M'), $days);
    }
}
