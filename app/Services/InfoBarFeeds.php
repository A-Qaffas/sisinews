<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Fetches the two outside values of the top info bar and stores the last good one as a JSON site setting (InfoBar).
 * Runs ONLY from `php artisan sisi:info-bar` (the scheduler), never during a page request. A failed fetch logs a
 * warning and keeps the stored value, which the bar keeps showing until it is too old (InfoBar::*_MAX_AGE_*).
 *
 * - Weather: MET Norway Locationforecast 2.0 "compact" (api.met.no; free, also for commercial sites, under its terms:
 *   an identifying User-Agent, at most 4 decimals in the coordinates, no more often than needed).
 * - Dollar: ExchangeRate-API's open endpoint (open.er-api.com, no key; updated once a day; its terms ask for the
 *   attribution link the bar prints). Open-Meteo is NOT used: its free tier is non-commercial and the site runs ads.
 */
final class InfoBarFeeds
{
    public const USER_AGENT = 'sisi.news/1.0 (+https://sisi.news)';

    public const WEATHER_URL = 'https://api.met.no/weatherapi/locationforecast/2.0/compact';

    public const RATE_URL = 'https://open.er-api.com/v6/latest/USD';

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
