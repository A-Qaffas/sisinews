<?php

namespace App\Filament\Widgets;

use App\Enums\Locale;
use App\Services\SiteAnalytics;
use Filament\Widgets\Widget;

/** Dashboard: sections and writers by reads (both languages) over the last 7 or 30 Cairo days, today included. */
class TopSectionsAndWriters extends Widget
{
    public const PERIODS = [7, 30];

    public int $days = 7;

    protected static ?int $sort = 6;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.top-sections-and-writers';

    public function setDays(int $days): void
    {
        $this->days = in_array($days, self::PERIODS, true) ? $days : 7;
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $analytics = app(SiteAnalytics::class);

        return [
            'periods' => [7 => __('Last 7 days'), 30 => __('Last 30 days')],
            'lists' => [
                __('Top sections') => $analytics->topCategories($this->days, Locale::current()),
                __('Top writers') => $analytics->topWriters($this->days, Locale::current()),
            ],
        ];
    }
}
