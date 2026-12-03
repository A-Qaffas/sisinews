<?php

namespace App\Support\Media;

use App\Enums\Locale;
use App\Models\Article;
use App\Models\Media;
use App\Models\User;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\FilesystemException;
use Throwable;

/**
 * Keeps the picture library (App\Models\Media) in step with the pictures stories use, without ever moving, renaming
 * or deleting a file:
 *
 * - every story save registers its hero image and the pictures in its text (ArticleWriter), so a picture uploaded
 *   once is in the library from then on;
 * - `sisi:media-backfill` does the same once for the back catalogue and adds the remaining files of the folder;
 * - a caption or keyword already in the library is never overwritten (an editor may have improved it): only blank
 *   ones are filled, from the picture's caption in the story or else the story's headline.
 *
 * Thumbnails: the grid shows the 480 px WebP that HeroImages already makes for hero images
 * (articles/variants/thumb/<file>.webp). A picture in a story's text gets that one size made when it is registered.
 */
final class MediaLibrary
{
    public const DISK = 'public';

    /** Library uploads go beside the hero images, so backups and the folder scan see one place. */
    public const DIRECTORY = 'articles';

    private const STATUS_ADDED = 'added';

    private const STATUS_UPDATED = 'updated';

    private const STATUS_UNCHANGED = 'unchanged';

    private const STATUS_SKIPPED = 'skipped';

    public static function url(string $path): string
    {
        return Storage::disk(self::DISK)->url($path);
    }

    /** The small WebP when it exists, else the picture itself. */
    public static function thumbUrl(string $path): string
    {
        return HeroImages::url($path, 'thumb') ?? self::url($path);
    }

    public static function hasThumb(string $path): bool
    {
        return Storage::disk(self::DISK)->exists(HeroImages::variantPath($path, 'thumb'));
    }

    /**
     * A library path: safe (HeroImages::safePath), an image, and not one of the generated variants.
     */
    public static function isLibraryPath(?string $path): bool
    {
        $path = HeroImages::safePath($path);

        return $path !== null && ! str_contains('/'.$path, '/variants/');
    }

    /**
     * The public-disk path behind a picture URL in a story's text (https://sisi.news/storage/articles/inline/x.jpg →
     * articles/inline/x.jpg). Any host is accepted, so pictures saved under an earlier address (preview domain, http)
     * are found too; the file must still exist on this disk before it is registered.
     */
    public static function pathFromUrl(?string $src): ?string
    {
        if (blank($src)) {
            return null;
        }

        $path = parse_url((string) $src, PHP_URL_PATH);
        $prefix = rtrim((string) parse_url(Storage::disk(self::DISK)->url('x'), PHP_URL_PATH), 'x');

        if (! is_string($path) || $prefix === '' || ! str_starts_with($path, $prefix)) {
            return null;
        }

        $relative = rawurldecode(substr($path, strlen($prefix)));

        return self::isLibraryPath($relative) ? $relative : null;
    }

    /**
     * Pictures in a story's HTML, as src => alt (first alt wins when the same picture appears twice).
     *
     * @return array<string, ?string>
     */
    public static function bodyImages(?string $html): array
    {
        if ($html === null || ! str_contains($html, '<img')) {
            return [];
        }

        $doc = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><div>'.$html.'</div>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $images = [];
        foreach ($doc->getElementsByTagName('img') as $img) {
            /** @var DOMElement $img */
            $src = trim($img->getAttribute('src'));
            if ($src !== '' && ! array_key_exists($src, $images)) {
                $alt = trim($img->getAttribute('alt'));
                $images[$src] = $alt === '' ? null : $alt;
            }
        }

        return $images;
    }

    /**
     * Registers the hero image (and the English edition's own hero, when set) and every picture in the text of
     * $article. Never throws: a story save must not fail because of the library.
     *
     * @return array<string, string> path => added|updated|unchanged|skipped
     */
    public static function registerArticle(Article $article, ?User $by = null, bool $dryRun = false, bool $thumbnails = true): array
    {
        try {
            return self::collect($article, $by, $dryRun, $thumbnails);
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    /** @return array<string, string> */
    private static function collect(Article $article, ?User $by, bool $dryRun, bool $thumbnails): array
    {
        $article->loadMissing(['translations', 'tags.translations']);
        $keywords = self::keywordsOf($article);
        $uploader = $by?->getKey() ?? $article->author_id;
        $results = [];

        if (filled($article->hero_image)) {
            $captions = [];
            foreach (Locale::cases() as $locale) {
                $version = $article->translation($locale);
                $captions[$locale->value] = $version?->hero_caption ?: $version?->title;
            }
            // Hero images already get every size from ArticleObserver; no thumbnail work here.
            $results[$article->hero_image] = self::register($article->hero_image, $captions, $keywords, $uploader, $dryRun, thumbnail: false);
        }

        // The English edition's own hero: its caption is English; the Arabic side gets the Arabic headline.
        if (filled($article->hero_image_en)) {
            $captions = [
                Locale::Ar->value => $article->translation(Locale::Ar)?->title,
                Locale::En->value => $article->hero_caption_en ?: $article->translation(Locale::En)?->title,
            ];
            $results[$article->hero_image_en] ??= self::register($article->hero_image_en, $captions, $keywords, $uploader, $dryRun, thumbnail: false);
        }

        // Body pictures: the caption comes from the version the picture is in; the other language from the same
        // picture in the other version, else that version's headline.
        $found = [];
        foreach (Locale::cases() as $locale) {
            $version = $article->translation($locale);
            foreach (self::bodyImages($version?->body) as $src => $alt) {
                $path = self::pathFromUrl($src);
                if ($path === null) {
                    continue;
                }
                $found[$path][$locale->value] ??= $alt;
            }
        }

        foreach ($found as $path => $alts) {
            $captions = [];
            foreach (Locale::cases() as $locale) {
                $captions[$locale->value] = $alts[$locale->value] ?? $article->translation($locale)?->title;
            }
            $results[$path] = self::register($path, $captions, $keywords, $uploader, $dryRun, $thumbnails);
        }

        return $results;
    }

    /**
     * Adds $path to the library, or fills the blank fields of its row. Returns what happened (or would, on a dry run).
     *
     * @param  array<string, ?string>  $captions  locale value => caption
     */
    public static function register(string $path, array $captions = [], ?string $keywords = null, ?int $uploadedBy = null, bool $dryRun = false, bool $thumbnail = true): string
    {
        if (! self::isLibraryPath($path)) {
            return self::STATUS_SKIPPED;
        }

        $disk = Storage::disk(self::DISK);

        try {
            if (! $disk->exists($path)) {
                return self::STATUS_SKIPPED;
            }
        } catch (FilesystemException) {
            return self::STATUS_SKIPPED;
        }

        $media = Media::query()->firstOrNew(['path' => $path]);
        $fill = [
            'alt_ar' => self::clip($captions[Locale::Ar->value] ?? null, 300),
            'alt_en' => self::clip($captions[Locale::En->value] ?? null, 300),
            'keywords' => self::clip($keywords, 500),
            'uploaded_by' => $uploadedBy,
        ];
        foreach ($fill as $column => $value) {
            if (blank($media->{$column}) && filled($value)) {
                $media->{$column} = $value;
            }
        }

        if ($media->width === null && ! $dryRun) {
            $info = @getimagesize($disk->path($path));
            if ($info !== false) {
                $media->width = $info[0];
                $media->height = $info[1];
            }
            $media->size = (int) $disk->size($path);
        }

        $status = ! $media->exists ? self::STATUS_ADDED : ($media->isDirty() ? self::STATUS_UPDATED : self::STATUS_UNCHANGED);

        if (! $dryRun) {
            if ($media->isDirty()) {
                $media->save();
            }
            if ($thumbnail && ! self::hasThumb($path)) {
                HeroImages::process($path, ['thumb']);
            }
        }

        return $status;
    }

    /** Tag names of the story in both languages, for keyword search. */
    private static function keywordsOf(Article $article): ?string
    {
        $names = [];
        foreach ($article->tags as $tag) {
            foreach ($tag->translations as $translation) {
                if (filled($translation->name)) {
                    $names[] = trim($translation->name);
                }
            }
        }

        $names = array_values(array_unique($names));

        return $names === [] ? null : implode(', ', $names);
    }

    private static function clip(?string $value, int $max): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : Str::limit($value, $max - 3, '...');
    }
}
