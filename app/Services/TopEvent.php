<?php

namespace App\Services;

use App\Enums\Locale;
use App\Models\Tag;
use Illuminate\Support\Facades\Cache;

/**
 * "الحدث الأبرز", the top-event banner under the home page's Most Read list (owner, 2026-12-02). An admin picks a
 * keyword (tag), writes a title and turns it on in Site settings; the banner leads to that tag's page. It hides itself
 * in a language with no visible story under the tag, so it never leads to an empty page.
 */
final class TopEvent
{
    public const ENABLED = 'top_event_enabled';

    public const TAG = 'top_event_tag';

    public const MAX_TITLE = 80;

    public function __construct(private SiteSettings $settings) {}

    public static function titleKey(Locale $locale): string
    {
        return "top_event_title_{$locale->value}";
    }

    /** @return list<string> every setting key the banner reads */
    public static function keys(): array
    {
        return [self::ENABLED, self::TAG, ...array_map(self::titleKey(...), Locale::cases())];
    }

    /** @return array{title: string, url: string}|null */
    public function forLocale(Locale $locale): ?array
    {
        $tagId = filter_var($this->settings->get(self::TAG), FILTER_VALIDATE_INT);

        if ($this->settings->get(self::ENABLED) !== '1' || $tagId === false) {
            return null;
        }

        // The settings decide at once (their cache is dropped on save); only the tag lookup waits for the home cache.
        $banner = Cache::remember(
            "site:top-event:{$locale->value}:{$tagId}",
            (int) config('site.cache.home'),
            fn (): ?array => $this->lookUp($locale, $tagId),
        );

        if ($banner === null) {
            return null;
        }

        $title = trim((string) $this->settings->get(self::titleKey($locale)));

        return ['title' => $title !== '' ? $title : $banner['name'], 'url' => $banner['url']];
    }

    /** @return array{name: string, url: string}|null */
    private function lookUp(Locale $locale, int $tagId): ?array
    {
        $tag = Tag::query()->with('translations')->find($tagId);
        $url = $tag?->urlIn($locale);

        if ($url === null || ! StoryQuery::visible($locale, fn ($shell) => $shell->whereHas('tags', fn ($t) => $t->whereKey($tagId)))->exists()) {
            return null;
        }

        return ['name' => $tag->nameIn($locale), 'url' => $url];
    }
}
