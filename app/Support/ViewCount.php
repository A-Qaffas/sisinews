<?php

namespace App\Support;

use App\Enums\Locale;

/**
 * A read count as readers see it beside a story: compact and in the page's language. 950 -> "950", 1234 -> "1.2K" /
 * "1.2 ألف", 2500000 -> "2.5M" / "2.5 مليون". Digits stay Western in Arabic, as every date and number on the site does.
 * Also used by the staff panel's views badge.
 */
final class ViewCount
{
    public static function compact(int $views, Locale $locale): string
    {
        $views = max(0, $views);

        [$value, $unit] = match (true) {
            $views >= 1_000_000 => [$views / 1_000_000, 'million'],
            $views >= 1_000 => [$views / 1_000, 'thousand'],
            default => [$views, null],
        };

        if ($unit === null) {
            return number_format($value);
        }

        // One decimal below ten ("1.2K"), none above ("12K"); never "1.0K".
        $number = $value < 10 ? rtrim(rtrim(number_format(floor($value * 10) / 10, 1), '0'), '.') : number_format(floor($value));

        return match ([$locale, $unit]) {
            [Locale::Ar, 'thousand'] => $number.' ألف',
            [Locale::Ar, 'million'] => $number.' مليون',
            [Locale::En, 'thousand'] => $number.'K',
            default => $number.'M',
        };
    }

    /** The full number for a tooltip or screen reader: "1,234 views" / "1,234 مشاهدة". */
    public static function full(int $views, Locale $locale): string
    {
        return trans_choice('article.views', $views, ['count' => number_format(max(0, $views))], $locale->value);
    }
}
