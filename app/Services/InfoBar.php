<?php

namespace App\Services;

use App\Enums\Locale;
use App\Support\InfoBar\PrayerTimes;
use Carbon\CarbonImmutable;
use IntlDateFormatter;
use Throwable;

/**
 * The info items of the top bar above the masthead (newsroom request, 2026-12-03, as on masrawy.com / elbalad.news):
 * Cairo weather, the dollar and the gold price; and the prayer-times card with the Hijri date on the home page
 * (prayerCard()).
 *
 * Nothing here talks to another site. Weather and the exchange rate are fetched by `php artisan sisi:info-bar`
 * (scheduled in routes/console.php; InfoBarFeeds) and stored as JSON site settings; so is gold, read from
 * masrawy.com, but prices typed by an admin in Site settings > Top info bar win while they are fresh. An optional
 * dollar override wins over the automatic rate. Prayer times are computed (PrayerTimes). Every
 * item hides itself when it has no value or its value is too old to print; one switch turns all of them off.
 */
final class InfoBar
{
    /** '0' = off. Absent (never saved) or empty = on: the bar is on by default. */
    public const ENABLED = 'info_bar_enabled';

    public const GOLD = ['21' => 'gold_21k', '24' => 'gold_24k', '18' => 'gold_18k'];

    public const GOLD_UPDATED = 'gold_updated_at';

    public const USD_OVERRIDE = 'usd_egp_override';

    public const USD_OVERRIDE_UPDATED = 'usd_egp_override_at';

    /** Written by the scheduled command only (JSON). */
    public const WEATHER = 'info_weather';

    public const RATE = 'info_usd_egp';

    /**
     * Gold read from masrawy.com by the scheduled command (JSON {"21": float, "24"?: float, "18"?: float,
     * "fetched_at": ISO-8601}). The typed prices (GOLD) win whenever the 21-carat one is fresh.
     */
    public const GOLD_AUTO = 'info_gold';

    /** A typed gold price older than this is not printed: the newsroom has stopped updating it. */
    public const GOLD_MAX_AGE_DAYS = 3;

    /** The automatic gold price is refreshed every half hour; a day without a successful fetch and it is hidden. */
    public const GOLD_AUTO_MAX_AGE_HOURS = 24;

    /** A temperature from a fetch older than this is not "now" any more. */
    public const WEATHER_MAX_AGE_HOURS = 3;

    /** The API rate changes once a day; three days without a successful fetch and it is hidden. */
    public const RATE_MAX_AGE_HOURS = 72;

    public const ATTRIBUTION_URL = 'https://www.exchangerate-api.com';

    public function __construct(private SiteSettings $settings) {}

    public function enabled(): bool
    {
        return $this->settings->get(self::ENABLED) !== '0';
    }

    /**
     * Everything the bar prints, in $locale; null when the bar is switched off.
     *
     * @return array{
     *     weather: ?array{temp: int, icon: string, label: string},
     *     usd: ?array{rate: string, manual: bool, updated: string},
     *     gold: ?array{prices: array<string, string>, manual: bool, updated: string},
     * }|null
     */
    public function forLocale(Locale $locale, ?CarbonImmutable $now = null): ?array
    {
        if (! $this->enabled()) {
            return null;
        }

        $now = ($now ?? CarbonImmutable::now())->setTimezone(config('site.timezone'))->locale($locale->value);

        return [
            'weather' => $this->weather($now, $locale),
            'usd' => $this->usd($now, $locale),
            'gold' => $this->gold($now, $locale),
        ];
    }

    /** Umm al-Qura calendar via ICU; null where the intl extension is missing. Egypt's own sighting can differ by a day. */
    public static function hijri(CarbonImmutable $now, Locale $locale): ?string
    {
        if (! class_exists(IntlDateFormatter::class)) {
            return null;
        }

        try {
            $formatter = new IntlDateFormatter(
                $locale->value.'@calendar=islamic-umalqura;numbers=latn',
                IntlDateFormatter::LONG,
                IntlDateFormatter::NONE,
                $now->getTimezone()->getName(),
                IntlDateFormatter::TRADITIONAL,
                'd MMMM y',
            );
            $text = $formatter->format($now->getTimestamp());
        } catch (Throwable) {
            return null;
        }

        return is_string($text) && $text !== '' ? $text.($locale === Locale::Ar ? ' هـ' : ' AH') : null;
    }

    /**
     * The home page's prayer-times card; null when the info items are switched off. Shows the day of the next prayer:
     * today's five times, or tomorrow's once Isha has passed (then 'tomorrow' is true and Fajr is next).
     *
     * @return array{hijri: ?string, tomorrow: bool, list: list<array{name: string, label: string, time: string, iso: string, next: bool}>}|null
     */
    public function prayerCard(Locale $locale, ?CarbonImmutable $now = null): ?array
    {
        if (! $this->enabled()) {
            return null;
        }

        $now = ($now ?? CarbonImmutable::now())->setTimezone(config('site.timezone'))->locale($locale->value);

        return ['hijri' => self::hijri($now, $locale), ...self::prayers($now, $locale)];
    }

    /** @return array{tomorrow: bool, list: list<array{name: string, label: string, time: string, iso: string, next: bool}>} */
    public static function prayers(CarbonImmutable $now, Locale $locale): array
    {
        $calculator = PrayerTimes::cairo();
        $next = $calculator->next($now);
        $list = [];

        foreach ($calculator->forDay($next['at']) as $name => $at) {
            $list[] = [
                'name' => $name,
                'label' => __('layout.info.prayers.'.$name, [], $locale->value),
                'time' => self::clock($at, $locale),
                'iso' => $at->toIso8601String(),
                'next' => $next['name'] === $name,
            ];
        }

        return ['tomorrow' => ! $next['at']->isSameDay($now), 'list' => $list];
    }

    /** @return array{temp: int, icon: string, label: string}|null */
    private function weather(CarbonImmutable $now, Locale $locale): ?array
    {
        $data = $this->json(self::WEATHER);
        $at = self::time($data['fetched_at'] ?? null);

        if ($at === null || ! is_numeric($data['temperature'] ?? null) || $at->lessThan($now->subHours(self::WEATHER_MAX_AGE_HOURS))) {
            return null;
        }

        $icon = self::icon((string) ($data['symbol'] ?? ''));

        return [
            'temp' => (int) round((float) $data['temperature']),
            'icon' => $icon,
            'label' => __('layout.info.weather.'.$icon, [], $locale->value),
        ];
    }

    /** Weather icon for a MET Norway symbol code ("partlycloudy_day", "lightrainshowers_night", ...). */
    public static function icon(string $symbol): string
    {
        $night = str_ends_with($symbol, '_night') || str_ends_with($symbol, '_polartwilight');
        $base = preg_replace('/_(day|night|polartwilight)$/', '', $symbol) ?? '';

        return match (true) {
            str_contains($base, 'thunder') => 'thunder',
            str_contains($base, 'snow') || str_contains($base, 'sleet') => 'snow',
            str_contains($base, 'rain') => 'rain',
            $base === 'fog' => 'fog',
            $base === 'cloudy' => 'cloudy',
            $base === 'fair' || $base === 'partlycloudy' => $night ? 'partly-night' : 'partly',
            default => $night ? 'clear-night' : 'clear',
        };
    }

    /** @return array{rate: string, manual: bool, updated: string}|null */
    private function usd(CarbonImmutable $now, Locale $locale): ?array
    {
        $override = self::price($this->settings->get(self::USD_OVERRIDE));
        if ($override !== null) {
            $at = self::time($this->settings->get(self::USD_OVERRIDE_UPDATED));

            return ['rate' => number_format($override, 2), 'manual' => true, 'updated' => $at ? self::when($at, $now, $locale) : ''];
        }

        $data = $this->json(self::RATE);
        $rate = self::price($data['rate'] ?? null);
        $fetched = self::time($data['fetched_at'] ?? null);

        if ($rate === null || $fetched === null || $fetched->lessThan($now->subHours(self::RATE_MAX_AGE_HOURS))) {
            return null;
        }

        $updated = self::time($data['updated_at'] ?? null) ?? $fetched;

        return ['rate' => number_format($rate, 2), 'manual' => false, 'updated' => self::when($updated, $now, $locale)];
    }

    /**
     * Gold per gram, 21 carat first (always present), then 24 and 18 when known. The typed prices win while the
     * 21-carat one is fresh; otherwise the automatic reading (GOLD_AUTO), stamped with its fetch time.
     *
     * The gold pound (8 g of 21 carat) comes with the automatic reading only.
     *
     * @return array{prices: array<string, string>, pound: ?string, manual: bool, updated: string}|null
     */
    private function gold(CarbonImmutable $now, Locale $locale): ?array
    {
        $auto = $this->json(self::GOLD_AUTO);

        $sources = [
            [
                'manual' => true,
                'at' => self::time($this->settings->get(self::GOLD_UPDATED)),
                'oldest' => $now->subDays(self::GOLD_MAX_AGE_DAYS),
                'prices' => array_map(fn (string $key) => $this->settings->get($key), self::GOLD),
            ],
            [
                'manual' => false,
                'at' => self::time($auto['fetched_at'] ?? null),
                'oldest' => $now->subHours(self::GOLD_AUTO_MAX_AGE_HOURS),
                'prices' => ['21' => $auto['21'] ?? null, '24' => $auto['24'] ?? null, '18' => $auto['18'] ?? null],
                'pound' => $auto['pound'] ?? null,
            ],
        ];

        foreach ($sources as $source) {
            if (self::price($source['prices']['21']) === null || $source['at'] === null || $source['at']->lessThan($source['oldest'])) {
                continue;
            }

            $prices = [];
            foreach (['21', '24', '18'] as $karat) {
                if (($price = self::price($source['prices'][$karat] ?? null)) !== null) {
                    $prices[$karat] = self::money($price);
                }
            }

            $pound = self::price($source['pound'] ?? null);

            return ['prices' => $prices, 'pound' => $pound !== null ? self::money($pound) : null, 'manual' => $source['manual'], 'updated' => self::when($source['at'], $now, $locale)];
        }

        return null;
    }

    /** A clock time as the story pages print one: "2:36 م" / "2:36 PM". */
    public static function clock(CarbonImmutable $at, Locale $locale): string
    {
        return $at->setTimezone(config('site.timezone'))->locale($locale->value)->translatedFormat('g:i A');
    }

    /** "10:30" for today, "2 Dec" before. */
    private static function when(CarbonImmutable $at, CarbonImmutable $now, Locale $locale): string
    {
        $at = $at->setTimezone(config('site.timezone'))->locale($locale->value);

        return $at->isSameDay($now) ? $at->format('H:i') : $at->translatedFormat('j M');
    }

    /** Whole pounds above 100 (gold), two decimals below. */
    private static function money(float $price): string
    {
        return $price >= 100 ? number_format($price) : number_format($price, 2);
    }

    private static function price(mixed $value): ?float
    {
        return is_numeric($value) && (float) $value > 0 ? (float) $value : null;
    }

    private static function time(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array<string, mixed> */
    private function json(string $key): array
    {
        $decoded = json_decode((string) $this->settings->get($key), true);

        return is_array($decoded) ? $decoded : [];
    }
}
