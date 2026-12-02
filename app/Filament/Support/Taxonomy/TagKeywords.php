<?php

namespace App\Filament\Support\Taxonomy;

use App\Enums\Locale;
use App\Models\Tag;
use App\Models\TagTranslation;
use App\Support\Slugger;
use Illuminate\Support\Collection;

/**
 * The story form's keyword box works with names, not ids: a journalist types a word, picks it from the
 * type-ahead or a suggestion chip, and presses Enter. On save each name becomes a tag: an existing tag when a
 * tag already has that name (same slug) in either language, otherwise a new tag named in the language the word
 * is written in. No dialog, no second step (asked for by the newsroom on 2026-12-02).
 */
final class TagKeywords
{
    public const MAX_NAME = 120;

    public const MAX_PER_STORY = 20;

    /**
     * Every tag name in both languages, for the type-ahead and the suggestion chips.
     *
     * @return list<string>
     */
    public static function allNames(): array
    {
        return TagTranslation::query()
            ->orderBy('name')
            ->pluck('name')
            ->map(fn (string $name): string => trim($name))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * How a story's tags show in the box: in the staff member's language, else the other one.
     *
     * @param  Collection<int, Tag>  $tags
     * @return list<string>
     */
    public static function names(Collection $tags): array
    {
        $locale = Locale::tryFrom(app()->getLocale()) ?? Locale::Ar;

        return $tags->loadMissing('translations')
            ->map(fn (Tag $tag): string => $tag->nameIn($locale))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Tag ids for the names in the box, creating the missing tags.
     *
     * @param  array<mixed>  $names
     * @return list<int>
     */
    public static function resolve(array $names): array
    {
        $writer = app(TagWriter::class);
        $ids = [];
        $seen = [];

        foreach ($names as $name) {
            $name = trim(preg_replace('/\s+/u', ' ', (string) $name));
            $name = mb_substr($name, 0, self::MAX_NAME);
            $slug = Slugger::make($name);
            if ($slug === '' || isset($seen[$slug]) || count($ids) >= self::MAX_PER_STORY) {
                continue;
            }
            $seen[$slug] = true;

            $tag = self::existing($slug) ?? (self::isArabic($name)
                ? $writer->findOrCreate(null, $name)
                : $writer->findOrCreate($name, null));

            $ids[] = (int) $tag->getKey();
        }

        return array_values(array_unique($ids));
    }

    /** A tag that already has this name in either language. */
    private static function existing(string $slug): ?Tag
    {
        return TagTranslation::query()->where('slug', $slug)->orderBy('id')->first()?->tag;
    }

    private static function isArabic(string $name): bool
    {
        return preg_match('/\p{Arabic}/u', $name) === 1;
    }
}
