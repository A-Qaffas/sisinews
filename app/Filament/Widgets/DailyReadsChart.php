<?php

namespace App\Filament\Widgets;

use App\Services\SiteAnalytics;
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
