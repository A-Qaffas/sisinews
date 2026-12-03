<?php

namespace Tests\Unit;

use App\Support\InfoBar\PrayerTimes;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Cairo prayer times, Egyptian General Authority of Survey method. References: the same method (Fajr 19.5, Isha
 * 17.5, Shafi'i Asr, no offsets) from aladhan.com's calculator for 30.0444 N, 31.2357 E, Africa/Cairo, taken
 * 2026-12-03. Within one minute, as the request asked; July is in Egyptian summer time (UTC+3).
 */
class PrayerTimesTest extends TestCase
{
    /** @return array<string, array{0: string, 1: array<string, string>}> */
    public static function references(): array
    {
        return [
            'winter' => ['2026-01-15', ['fajr' => '05:21', 'dhuhr' => '12:04', 'asr' => '14:57', 'maghrib' => '17:17', 'isha' => '18:39']],
            'summer time' => ['2026-07-15', ['fajr' => '04:21', 'dhuhr' => '13:01', 'asr' => '16:38', 'maghrib' => '19:58', 'isha' => '21:29']],
            'december' => ['2026-12-03', ['fajr' => '05:03', 'dhuhr' => '11:45', 'asr' => '14:36', 'maghrib' => '16:55', 'isha' => '18:17']],
        ];
    }

    /** @param array<string, string> $expected */
    #[DataProvider('references')]
    public function test_cairo_times_match_the_reference_within_a_minute(string $date, array $expected): void
    {
        $times = PrayerTimes::cairo()->forDay(CarbonImmutable::parse($date.' 12:00', 'Africa/Cairo'));

        $this->assertSame(PrayerTimes::PRAYERS, array_keys($times));
        foreach ($expected as $prayer => $clock) {
            $reference = CarbonImmutable::parse("{$date} {$clock}", 'Africa/Cairo');
            $this->assertSame('Africa/Cairo', $times[$prayer]->getTimezone()->getName());
            $this->assertLessThanOrEqual(60, abs($times[$prayer]->getTimestamp() - $reference->getTimestamp()), "{$date} {$prayer}: got {$times[$prayer]->format('H:i')}, expected {$clock}");
        }
    }

    public function test_the_day_is_the_cairo_calendar_day_whatever_the_input_zone(): void
    {
        // 23:30 UTC on 2 Dec is already 3 Dec in Cairo.
        $times = PrayerTimes::cairo()->forDay(CarbonImmutable::parse('2026-12-02 23:30', 'UTC'));

        $this->assertSame('2026-12-03', $times['fajr']->toDateString());
    }

    public function test_the_next_prayer_rolls_over_to_tomorrows_fajr_after_isha(): void
    {
        $calculator = PrayerTimes::cairo();

        $afternoon = $calculator->next(CarbonImmutable::parse('2026-12-03 13:00', 'Africa/Cairo'));
        $this->assertSame('asr', $afternoon['name']);

        $night = $calculator->next(CarbonImmutable::parse('2026-12-03 22:00', 'Africa/Cairo'));
        $this->assertSame('fajr', $night['name']);
        $this->assertSame('2026-12-04', $night['at']->toDateString());
    }
}
