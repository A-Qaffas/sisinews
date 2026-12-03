<?php

namespace App\Support\InfoBar;

use Carbon\CarbonImmutable;
use DateTimeZone;

/**
 * The five daily prayers for one place, computed here (no external service), with the Egyptian General Authority of
 * Survey method: Fajr at the sun 19.5 degrees below the horizon, Isha at 17.5, Asr when a shadow equals its object's
 * length plus its noon shadow (Shafi'i), Maghrib at sunset (0.833 degrees, refraction and the sun's radius).
 *
 * The astronomy is the public-domain PrayTimes.org algorithm (one refinement pass, as there): the sun's declination
 * and equation of time from the low-precision almanac formulas, accurate to well under a minute for this century.
 * Times are computed in UTC and converted to the place's zone, so Egypt's summer time is whatever PHP's tz database
 * says (Africa/Cairo has had DST again since 2023).
 */
final class PrayerTimes
{
    public const PRAYERS = ['fajr', 'dhuhr', 'asr', 'maghrib', 'isha'];

    private const FAJR_ANGLE = 19.5;

    private const ISHA_ANGLE = 17.5;

    private const SUNSET_ANGLE = 0.833;

    private const ASR_FACTOR = 1;

    public function __construct(
        private float $latitude = 30.0444,
        private float $longitude = 31.2357,
        private string $timezone = 'Africa/Cairo',
    ) {}

    /** Cairo, the place the info bar shows. */
    public static function cairo(): self
    {
        return new self(30.0444, 31.2357, 'Africa/Cairo');
    }

    /**
     * The prayers of the local calendar day that contains $day, in the place's time zone, rounded to the minute.
     *
     * @return array<'fajr'|'dhuhr'|'asr'|'maghrib'|'isha', CarbonImmutable>
     */
    public function forDay(\DateTimeInterface $day): array
    {
        $local = CarbonImmutable::instance($day)->setTimezone($this->timezone);
        $jDate = self::julian($local->year, $local->month, $local->day) - $this->longitude / (15 * 24);

        // First guesses (hours, local mean time), refined once with the sun's position at each guess.
        $guess = ['fajr' => 5, 'sunrise' => 6, 'dhuhr' => 12, 'asr' => 13, 'maghrib' => 18, 'isha' => 18];
        $t = array_map(fn (float|int $h): float => $h / 24, $guess);

        $hours = [
            'fajr' => $this->sunAngleTime($jDate, self::FAJR_ANGLE, $t['fajr'], true),
            'dhuhr' => $this->midDay($jDate, $t['dhuhr']),
            'asr' => $this->asrTime($jDate, $t['asr']),
            'maghrib' => $this->sunAngleTime($jDate, self::SUNSET_ANGLE, $t['maghrib']),
            'isha' => $this->sunAngleTime($jDate, self::ISHA_ANGLE, $t['isha']),
        ];

        $midnightUtc = CarbonImmutable::create($local->year, $local->month, $local->day, 0, 0, 0, 'UTC');
        $zone = new DateTimeZone($this->timezone);

        return array_map(function (float $h) use ($midnightUtc, $zone): CarbonImmutable {
            // Local mean time -> UTC, then round to the nearest minute.
            $minutes = (int) round(($h - $this->longitude / 15) * 60);

            return $midnightUtc->addMinutes($minutes)->setTimezone($zone);
        }, $hours);
    }

    /**
     * The next prayer after $now (today's, or tomorrow's Fajr once Isha has passed).
     *
     * @return array{name: string, at: CarbonImmutable}
     */
    public function next(\DateTimeInterface $now): array
    {
        $now = CarbonImmutable::instance($now);

        foreach ($this->forDay($now) as $name => $at) {
            if ($at->greaterThan($now)) {
                return ['name' => $name, 'at' => $at];
            }
        }

        return ['name' => 'fajr', 'at' => $this->forDay($now->setTimezone($this->timezone)->addDay())['fajr']];
    }

    private function midDay(float $jDate, float $time): float
    {
        return self::fixHour(12 - $this->sun($jDate + $time)['equation']);
    }

    private function sunAngleTime(float $jDate, float $angle, float $time, bool $beforeNoon = false): float
    {
        $decl = $this->sun($jDate + $time)['declination'];
        $noon = $this->midDay($jDate, $time);
        $cos = (-self::sin($angle) - self::sin($decl) * self::sin($this->latitude)) / (self::cos($decl) * self::cos($this->latitude));
        $t = rad2deg(acos(max(-1.0, min(1.0, $cos)))) / 15;

        return $noon + ($beforeNoon ? -$t : $t);
    }

    private function asrTime(float $jDate, float $time): float
    {
        $decl = $this->sun($jDate + $time)['declination'];
        $angle = -rad2deg(atan(1 / (self::ASR_FACTOR + tan(deg2rad(abs($this->latitude - $decl))))));

        return $this->sunAngleTime($jDate, $angle, $time);
    }

    /** @return array{declination: float, equation: float} degrees, hours */
    private function sun(float $jd): array
    {
        $d = $jd - 2451545.0;
        $g = self::fixAngle(357.529 + 0.98560028 * $d);
        $q = self::fixAngle(280.459 + 0.98564736 * $d);
        $l = self::fixAngle($q + 1.915 * self::sin($g) + 0.020 * self::sin(2 * $g));
        $e = 23.439 - 0.00000036 * $d;

        $ra = self::fixHour(rad2deg(atan2(self::cos($e) * self::sin($l), self::cos($l))) / 15);

        return [
            'declination' => rad2deg(asin(self::sin($e) * self::sin($l))),
            'equation' => $q / 15 - $ra,
        ];
    }

    private static function julian(int $year, int $month, int $day): float
    {
        if ($month <= 2) {
            $year--;
            $month += 12;
        }
        $a = intdiv($year, 100);
        $b = 2 - $a + intdiv($a, 4);

        return floor(365.25 * ($year + 4716)) + floor(30.6001 * ($month + 1)) + $day + $b - 1524.5;
    }

    private static function sin(float $degrees): float
    {
        return sin(deg2rad($degrees));
    }

    private static function cos(float $degrees): float
    {
        return cos(deg2rad($degrees));
    }

    private static function fixAngle(float $a): float
    {
        $a = fmod($a, 360.0);

        return $a < 0 ? $a + 360 : $a;
    }

    private static function fixHour(float $h): float
    {
        $h = fmod($h, 24.0);

        return $h < 0 ? $h + 24 : $h;
    }
}
