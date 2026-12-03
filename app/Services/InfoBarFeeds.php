<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Fetches the three outside values of the top info bar and stores the last good one as a JSON site setting (InfoBar).
 * Runs ONLY from `php artisan sisi:info-bar` (the scheduler), never during a page request. A failed fetch logs a
 * warning and keeps the stored value, which the bar keeps showing until it is too old (InfoBar::*_MAX_AGE_*).
 *
 * - Weather: MET Norway Locationforecast 2.0 "compact" (api.met.no; free, also for commercial sites, under its terms:
 *   an identifying User-Agent, at most 4 decimals in the coordinates, no more often than needed).
 * - Dollar: ExchangeRate-API's open endpoint (open.er-api.com, no key; updated once a day; its terms ask for the
 *   attribution link the bar prints). Open-Meteo is NOT used: its free tier is non-commercial and the site runs ads.
 * - Gold: masrawy.com/gold (the owner's choice, 2026-12-03). Read from the page's schema.org JSON-LD
 *   (UnitPriceSpecification items named "سعر الذهب عيار 21" ...), never from its HTML layout, so a redesign of the
 *   page does not silently print a wrong number: without a sane 21-carat EGP price the fetch counts as failed.
 */
final class InfoBarFeeds
{
    public const USER_AGENT = 'sisi.news/1.0 (+https://sisi.news)';

    public const WEATHER_URL = 'https://api.met.no/weatherapi/locationforecast/2.0/compact';

    public const RATE_URL = 'https://open.er-api.com/v6/latest/USD';

    public const GOLD_URL = 'https://www.masrawy.com/gold';

    /** Masrawy serves a web page, not an API: a browser-style User-Agent that still names the site and its address. */
    public const GOLD_USER_AGENT = 'Mozilla/5.0 (compatible; sisi.news/1.0; +https://sisi.news)';

    /** Pounds per gram outside this range is a parsing mistake or a wrong unit, not a price. */
    public const GOLD_MIN = 1_000;

    public const GOLD_MAX = 50_000;

    /** The gold pound (8 g of 21 carat) is about eight grams' worth; outside this range the reading is not trusted. */
    public const GOLD_POUND_MIN = 8_000;

    public const GOLD_POUND_MAX = 400_000;

    /** Cairo (Tahrir Square), 4 decimals as MET Norway asks. */
    public const LATITUDE = 30.0444;

    public const LONGITUDE = 31.2357;

    public function __construct(private SiteSettings $settings) {}

    public function refreshWeather(): bool
    {
        try {
            $response = $this->client()->get(self::WEATHER_URL, ['lat' => self::LATITUDE, 'lon' => self::LONGITUDE]);
            $reading = $response->successful() ? self::readWeather($response->json()) : null;
        } catch (Throwable $e) {
            return $this->failed('weather', $e->getMessage());
        }

        if ($reading === null) {
            return $this->failed('weather', self::describe($response));
        }

        $this->settings->set(InfoBar::WEATHER, json_encode($reading + ['fetched_at' => CarbonImmutable::now()->toIso8601String()]));

        return true;
    }

    public function refreshRate(): bool
    {
        try {
            $response = $this->client()->get(self::RATE_URL);
            $json = $response->successful() ? $response->json() : null;
        } catch (Throwable $e) {
            return $this->failed('exchange rate', $e->getMessage());
        }

        $rate = is_array($json) && ($json['result'] ?? null) === 'success' ? ($json['rates']['EGP'] ?? null) : null;

        // A sanity range: a parsing mistake or a wrong currency must not print a nonsense price.
        if (! is_numeric($rate) || (float) $rate < 1 || (float) $rate > 1000) {
            return $this->failed('exchange rate', self::describe($response));
        }

        $updated = filter_var($json['time_last_update_unix'] ?? null, FILTER_VALIDATE_INT);

        $this->settings->set(InfoBar::RATE, json_encode([
            'rate' => round((float) $rate, 4),
            'updated_at' => $updated === false ? null : CarbonImmutable::createFromTimestamp($updated)->toIso8601String(),
            'fetched_at' => CarbonImmutable::now()->toIso8601String(),
        ]));

        return true;
    }

    public function refreshGold(): bool
    {
        try {
            $response = Http::withUserAgent(self::GOLD_USER_AGENT)
                ->accept('text/html')
                ->connectTimeout(4)
                ->timeout(8)
                ->get(self::GOLD_URL);
            $prices = $response->successful() ? self::readGold($response->body()) : null;
        } catch (Throwable $e) {
            return $this->failed('gold price', $e->getMessage());
        }

        if ($prices === null) {
            return $this->failed('gold price', 'HTTP '.$response->status().': no 21-carat EGP price between '.self::GOLD_MIN.' and '.self::GOLD_MAX.' in the JSON-LD.');
        }

        $this->settings->set(InfoBar::GOLD_AUTO, json_encode($prices + ['fetched_at' => CarbonImmutable::now()->toIso8601String()]));

        return true;
    }

    /**
     * The gold prices per gram in the page's JSON-LD: every UnitPriceSpecification whose name carries "عيار <n>"
     * (or "<n>K") and whose currency is EGP; only 21, 24 and 18 carat are kept, plus the gold pound ("الجنيه الذهب")
     * under the key "pound". Null without a sane 21-carat price.
     *
     * @return array{21: float, 24?: float, 18?: float, pound?: float}|null
     */
    public static function readGold(string $html): ?array
    {
        preg_match_all('#<script[^>]+type\s*=\s*["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', $html, $blocks);

        $found = [];
        $walk = function (mixed $node) use (&$walk, &$found): void {
            if (! is_array($node)) {
                return;
            }

            if (($node['@type'] ?? null) === 'UnitPriceSpecification' && is_string($node['name'] ?? null)) {
                // Arabic-Indic digits as well, in case the page switches to them.
                $name = strtr($node['name'], ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
                $price = $node['price'] ?? null;

                if (str_contains($name, 'الجنيه الذهب')
                    && ($node['priceCurrency'] ?? null) === 'EGP'
                    && is_numeric($price) && $price >= self::GOLD_POUND_MIN && $price <= self::GOLD_POUND_MAX) {
                    $found['pound'] ??= round((float) $price, 2);
                } elseif (preg_match('/(?:عيار\s*(\d{2})|\b(\d{2})\s*K\b)/u', $name, $m)
                    && ($node['priceCurrency'] ?? null) === 'EGP'
                    && is_numeric($price) && $price >= self::GOLD_MIN && $price <= self::GOLD_MAX) {
                    $found[$m[1] !== '' ? $m[1] : $m[2]] ??= round((float) $price, 2);
                }
            }

            foreach ($node as $child) {
                $walk($child);
            }
        };

        foreach ($blocks[1] as $block) {
            $walk(json_decode(trim($block), true));
        }

        if (! isset($found['21'])) {
            return null;
        }

        return array_intersect_key($found, array_flip(['21', '24', '18', 'pound']));
    }

    /**
     * The reading for the current hour: the last forecast step that has started (the first step is the current hour).
     *
     * @return array{temperature: float, symbol: string, valid_at: string}|null
     */
    public static function readWeather(mixed $json): ?array
    {
        $series = is_array($json) ? ($json['properties']['timeseries'] ?? null) : null;
        if (! is_array($series) || $series === []) {
            return null;
        }

        $now = CarbonImmutable::now();
        $step = $series[0];
        foreach ($series as $candidate) {
            $time = is_string($candidate['time'] ?? null) ? CarbonImmutable::parse($candidate['time']) : null;
            if ($time === null || $time->greaterThan($now)) {
                break;
            }
            $step = $candidate;
        }

        $temperature = $step['data']['instant']['details']['air_temperature'] ?? null;
        if (! is_numeric($temperature) || $temperature < -30 || $temperature > 60) {
            return null;
        }

        $symbol = $step['data']['next_1_hours']['summary']['symbol_code']
            ?? $step['data']['next_6_hours']['summary']['symbol_code']
            ?? '';

        return [
            'temperature' => (float) $temperature,
            'symbol' => is_string($symbol) ? mb_substr($symbol, 0, 40) : '',
            'valid_at' => (string) ($step['time'] ?? ''),
        ];
    }

    private function client(): PendingRequest
    {
        return Http::withUserAgent(self::USER_AGENT)->acceptJson()->connectTimeout(4)->timeout(8);
    }

    private function failed(string $what, string $why): bool
    {
        Log::warning("Info bar: could not refresh the {$what}; the last good value stays. {$why}");

        return false;
    }

    private static function describe(?Response $response): string
    {
        return $response === null ? '' : 'HTTP '.$response->status().': '.mb_substr($response->body(), 0, 200);
    }
}
