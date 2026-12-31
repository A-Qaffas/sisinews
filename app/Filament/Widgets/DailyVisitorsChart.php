<?php

namespace App\Filament\Widgets;

use App\Services\SiteAnalytics;
use Filament\Widgets\ChartWidget;

/**
 * Page views and visitors per Cairo day over the last 30 days. Counting started with the readership update
 * (App\Services\SiteTraffic), so the chart begins on the first counted day.
 */
class DailyVisitorsChart extends ChartWidget
{
    protected static ?int $sort = 4;

    protected ?string $pollingInterval = null;

    protected ?string $maxHeight = '260px';

    public function getHeading(): string
    {
        return __('Visitors and page views, last 30 days');
    }

    public function getDescription(): ?string
    {
        if ($note = DailyReadsChart::sinceNote()) {
            return $note;
        }

        $first = app(SiteAnalytics::class)->firstTrafficDay();

        return $first === null
            ? __('Counting starts with the first visit after this update')
            : __('Counted from :date', ['date' => DailyReadsChart::labels([$first])[0]]);
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        $series = app(SiteAnalytics::class)->dailyTraffic(DailyReadsChart::DAYS);

        return [
            'datasets' => [
                ['label' => __('Visitors'), 'data' => $series['visitors'], 'borderColor' => '#b91c1c', 'backgroundColor' => '#b91c1c'],
                ['label' => __('Page views'), 'data' => $series['page_views'], 'borderColor' => '#1e3a5f', 'backgroundColor' => '#1e3a5f'],
            ],
            'labels' => DailyReadsChart::labels($series['days']),
        ];
    }
}
