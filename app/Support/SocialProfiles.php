<?php

namespace App\Support;

use App\Services\SiteSettings;
use Illuminate\Support\Str;

/**
 * The site's own social accounts (not the share buttons): the footer and header icons and the publisher's sameAs share
 * one rule. An admin sets each address in Site > Site settings; until then the value from config/site.php (.env) is
 * used. Blank or non-http(s) addresses are dropped, so an account without an address shows no icon.
 */
final class SocialProfiles
{
    /** Network => label, in the order the icons appear. Each has a glyph in components/site/icon.blade.php. */
    public const NETWORKS = ['facebook' => 'Facebook', 'x' => 'X', 'youtube' => 'YouTube', 'telegram' => 'Telegram', 'instagram' => 'Instagram'];

    public static function key(string $network): string
    {
        return "social_{$network}";
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_map(self::key(...), array_keys(self::NETWORKS));
    }

    /** @return array<string, string> label => url */
    public static function links(): array
    {
        return array_column(array_map(fn (array $p) => [$p['label'], $p['url']], self::profiles()), 1, 0);
    }

    /** @return list<array{network: string, label: string, url: string}> */
    public static function profiles(): array
    {
        $settings = app(SiteSettings::class);
        $profiles = [];

        foreach (self::NETWORKS as $network => $label) {
            $url = $settings->get(self::key($network)) ?? config("site.social.{$network}");

            if (is_string($url) && Str::startsWith($url, ['https://', 'http://'])) {
                $profiles[] = ['network' => $network, 'label' => $label, 'url' => $url];
            }
        }

        return $profiles;
    }
}
