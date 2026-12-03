<?php

namespace App\Filament\Support;

use App\Services\InfoBar;
use App\Services\SiteSettings;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;

/**
 * The "Top info bar" part of Site > Site settings (ManageSiteSettings): the on/off switch, the gold prices typed by
 * the newsroom (they win over the automatic Masrawy price while fresh) and an optional dollar rate that wins over the automatic one. Saving a changed price stamps its time,
 * which the bar prints beside it (and hides the price once it is older than InfoBar::GOLD_MAX_AGE_DAYS).
 */
final class InfoBarSettings
{
    public static function section(SiteSettings $settings): Section
    {
        $stamp = function (string $key) use ($settings): string {
            $at = $settings->get($key);

            return $at ? __('Last updated: :time (Cairo time)', ['time' => CarbonImmutable::parse($at)->setTimezone(config('site.timezone'))->format('Y-m-d H:i')]) : __('Not set yet.');
        };

        return Section::make(__('Top info bar'))
            ->description(__('The thin bar above the logo shows Cairo weather, the dollar and the gold price; the home page shows Cairo prayer times with the Hijri date. Weather, the dollar and gold (from Masrawy) update by themselves; prayer times are calculated. Gold typed here replaces the automatic price until :days days after its last update.', ['days' => InfoBar::GOLD_MAX_AGE_DAYS]))
            ->collapsible()
            ->columns(['default' => 1, 'md' => 3])
            ->schema([
                Toggle::make(InfoBar::ENABLED)
                    ->label(__('Show weather and prices in the top bar and prayer times on the home page'))
                    ->columnSpanFull(),
                self::price(InfoBar::GOLD['21'], __('Gold 21 carat, pounds per gram'))
                    ->helperText($stamp(InfoBar::GOLD_UPDATED).' '.__('The time changes when a price changes.')),
                self::price(InfoBar::GOLD['24'], __('Gold 24 carat, pounds per gram')),
                self::price(InfoBar::GOLD['18'], __('Gold 18 carat, pounds per gram')),
                self::price(InfoBar::USD_OVERRIDE, __('Dollar rate typed by hand (pounds)'))
                    ->helperText(__('Leave empty to use the automatic rate. When filled, it replaces the automatic rate until you empty it.'))
                    ->maxValue(1000)
                    ->columnSpanFull(),
            ]);
    }

    private static function price(string $key, string $label): TextInput
    {
        return TextInput::make($key)
            ->label($label)
            ->numeric()
            ->minValue(0.01)
            ->maxValue(1_000_000)
            ->step(0.01)
            ->autocomplete(false)
            ->extraInputAttributes(['dir' => 'ltr']);
    }

    /** @return array<string, mixed> */
    public static function fill(SiteSettings $settings): array
    {
        return [
            InfoBar::ENABLED => $settings->get(InfoBar::ENABLED) !== '0',
            ...collect([...array_values(InfoBar::GOLD), InfoBar::USD_OVERRIDE])
                ->mapWithKeys(fn (string $key): array => [$key => $settings->get($key)])
                ->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data  the validated form state
     * @param  callable(string, ?string): void  $put  writes a key only once it holds something (or held something before)
     */
    public static function save(array $data, callable $put, SiteSettings $settings): void
    {
        $put(InfoBar::ENABLED, ($data[InfoBar::ENABLED] ?? true) ? null : '0');

        $now = CarbonImmutable::now()->toIso8601String();
        $value = fn (string $key): ?string => is_numeric($data[$key] ?? null) && (float) $data[$key] > 0
            ? rtrim(rtrim(number_format((float) $data[$key], 2, '.', ''), '0'), '.')
            : null;

        $goldChanged = false;
        foreach (InfoBar::GOLD as $key) {
            $new = $value($key);
            $goldChanged = $goldChanged || ($new !== null && $new !== $settings->get($key));
            $put($key, $new);
        }
        if ($goldChanged) {
            $put(InfoBar::GOLD_UPDATED, $now);
        }

        $usd = $value(InfoBar::USD_OVERRIDE);
        if ($usd !== $settings->get(InfoBar::USD_OVERRIDE)) {
            $put(InfoBar::USD_OVERRIDE_UPDATED, $usd === null ? null : $now);
        }
        $put(InfoBar::USD_OVERRIDE, $usd);
    }
}
