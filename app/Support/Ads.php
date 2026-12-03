<?php

namespace App\Support;

use App\Services\SiteSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Advertising: Google AdSense and the site's own ("house") banners. One rule for the layout, the ad slots,
 * /ads.txt and the Content-Security-Policy.
 *
 * - Publisher id: Site settings (admins) win over config site.adsense.publisher_id (.env ADSENSE_PUBLISHER_ID). Without
 *   a valid one there is no AdSense loader, no AdSense slot and /ads.txt answers 404.
 * - The loader goes only on pages that opt in with @section('ads', 'on') (pages with real content: home with stories,
 *   a published story, a section, a writer, a static page), never on error, search, preview or other noindex pages.
 * - Slots: each one is off (default), an AdSense ad unit or a house banner (picture + link). A slot that has nothing
 *   to show renders nothing at all.
 */
final class Ads
{
    /** Slot => what the panel calls it (translated there). Each has a place in a template; see slot(). */
    public const SLOTS = [
        'home_middle' => 'Home page, between the latest news and the sections',
        'article_inline' => 'Story page, inside the text',
        'article_end' => 'Story page, after the text',
        'sidebar' => 'Sidebar of the home page and the story page',
    ];

    public const MODES = ['off', 'adsense', 'house'];

    public const PUBLISHER_ID = 'ads_publisher_id';

    /** The story-page slot goes after this many paragraphs (and only when at least one more follows). */
    public const PARAGRAPH = 'ads_article_paragraph';

    public const DEFAULT_PARAGRAPH = 3;

    /** Google's certification authority id for AdSense, the fourth field of its ads.txt line. */
    private const GOOGLE_TAG_ID = 'f08c47fec0942fa0';

    /** Set on the request by the layout when it prints the loader; SecurityHeaders then allows what AdSense needs. */
    public const LOADED_ATTRIBUTE = 'sisi.ads.loader';

    public static function key(string $slot, string $field): string
    {
        return "ads_{$slot}_{$field}";
    }

    /** "pub-" and 16 digits, from "pub-…", "ca-pub-…" or the bare digits; null when not set or not valid. */
    public static function normalisePublisherId(?string $value): ?string
    {
        $value = trim((string) $value);

        return preg_match('/^(?:ca-)?(?:pub-)?(\d{10,20})$/i', $value, $m) === 1 ? 'pub-'.$m[1] : null;
    }

    public static function publisherId(): ?string
    {
        $setting = app(SiteSettings::class)->get(self::PUBLISHER_ID);

        return self::normalisePublisherId($setting ?? config('site.adsense.publisher_id'));
    }

    /** The data-ad-client / ?client= value, "ca-pub-…". */
    public static function client(): ?string
    {
        return ($id = self::publisherId()) === null ? null : 'ca-'.$id;
    }

    /** The /ads.txt body, or null when there is no publisher id. */
    public static function adsTxt(): ?string
    {
        $id = self::publisherId();

        return $id === null ? null : 'google.com, '.$id.', DIRECT, '.self::GOOGLE_TAG_ID."\n";
    }

    public static function markLoaded(): void
    {
        request()->attributes->set(self::LOADED_ATTRIBUTE, true);
    }

    public static function loadedOn(Request $request): bool
    {
        return $request->attributes->get(self::LOADED_ATTRIBUTE) === true;
    }

    public static function paragraph(): int
    {
        $n = filter_var(app(SiteSettings::class)->get(self::PARAGRAPH), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 20]]);

        return $n === false ? self::DEFAULT_PARAGRAPH : $n;
    }

    /**
     * What a slot shows, or null for nothing.
     *
     * @return array{kind: 'adsense', slot: string, client: string, unit: string}|array{kind: 'house', slot: string, image: string, width: int|null, height: int|null, link: string, alt: string}|null
     */
    public static function slot(string $slot): ?array
    {
        if (! array_key_exists($slot, self::SLOTS)) {
            return null;
        }

        $settings = app(SiteSettings::class);
        $get = fn (string $field): ?string => $settings->get(self::key($slot, $field));

        return match ($get('mode')) {
            'adsense' => self::adsenseSlot($slot, $get('unit')),
            'house' => self::houseSlot($slot, $get('image'), $get('link'), $get('alt'), $get('size')),
            default => null,
        };
    }

    public static function validUnit(?string $unit): bool
    {
        return preg_match('/^\d{5,20}$/', trim((string) $unit)) === 1;
    }

    private static function adsenseSlot(string $slot, ?string $unit): ?array
    {
        $client = self::client();
        if ($client === null || ! self::validUnit($unit)) {
            return null;
        }

        return ['kind' => 'adsense', 'slot' => $slot, 'client' => $client, 'unit' => trim((string) $unit)];
    }

    private static function houseSlot(string $slot, ?string $image, ?string $link, ?string $alt, ?string $size): ?array
    {
        $image = trim((string) $image);
        $link = trim((string) $link);
        // Uploaded through the panel only: a relative path under ads/ on the public disk, never a URL from elsewhere.
        if (! preg_match('#^ads/[A-Za-z0-9._/-]+$#', $image) || str_contains($image, '..') || ! Str::startsWith($link, ['https://', 'http://'])) {
            return null;
        }

        [$width, $height] = preg_match('/^(\d{1,5})x(\d{1,5})$/', (string) $size, $m) === 1 && (int) $m[1] > 0 && (int) $m[2] > 0
            ? [(int) $m[1], (int) $m[2]]
            : [null, null];

        return [
            'kind' => 'house',
            'slot' => $slot,
            'image' => Storage::disk('public')->url($image),
            'width' => $width,
            'height' => $height,
            'link' => $link,
            'alt' => trim((string) $alt),
        ];
    }

    /** "WxH" of an uploaded banner, stored on save so the page can reserve its space. */
    public static function measure(string $path): ?string
    {
        $disk = Storage::disk('public');
        if (! $disk->exists($path)) {
            return null;
        }

        $size = @getimagesize($disk->path($path));

        return is_array($size) && $size[0] > 0 && $size[1] > 0 ? $size[0].'x'.$size[1] : null;
    }
}
