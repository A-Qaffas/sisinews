<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Whole-page cache for anonymous readers (App\Http\Middleware\CachePublicPages), kept as files on local disk:
 * storage/framework/page-cache/<sha1 of the URL>.page, one file per URL that was overwritten in place, so the file
 * count is bounded by the URLs readers asked for (sisi:prune-page-cache deletes those not refreshed for an hour).
 *
 * Why: on 8 Dec 2026 one shared story brought ~4,600 reads in an hour (300 is normal) and the hosting account hit its
 * CPU/process limit ("Resource Limit Is Reached" / 503) for every site on it. A cached page skips the queries and the
 * Blade render; the request still boots Laravel, its session and the traffic/read counters.
 *
 * Freshness: an entry is fresh for site.page_cache.ttl seconds AND while the "generation" is unchanged. Saving or
 * deleting any model a reader can see bumps the generation (AppServiceProvider), so an edit, publication or
 * take-down shows on the next request. A stale entry younger than site.page_cache.stale seconds may still be served
 * to OTHER readers for the few hundred milliseconds one request spends rebuilding it (see the middleware).
 */
final class PageCache
{
    private const GENERATION_FILE = 'generation';

    public static function enabled(): bool
    {
        return (bool) config('site.page_cache.enabled');
    }

    public static function directory(): string
    {
        return (string) config('site.page_cache.path');
    }

    public static function file(string $key): string
    {
        return self::directory().DIRECTORY_SEPARATOR.sha1($key).'.page';
    }

    public static function generation(): string
    {
        $value = @file_get_contents(self::directory().DIRECTORY_SEPARATOR.self::GENERATION_FILE);

        return $value === false ? '0' : trim($value);
    }

    /** Every cached page becomes stale. Never throws: a failed bump must not fail the editor's save. */
    public static function flush(): void
    {
        if (! self::enabled()) {
            return;
        }

        try {
            self::ensureDirectory();
            self::writeAtomically(self::directory().DIRECTORY_SEPARATOR.self::GENERATION_FILE, bin2hex(random_bytes(8)));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** @return array<string, mixed>|null */
    public static function read(string $key): ?array
    {
        $raw = @file_get_contents(self::file($key));
        if ($raw === false) {
            return null;
        }

        $entry = @unserialize($raw, ['allowed_classes' => false]);

        return is_array($entry) && isset($entry['body'], $entry['created'], $entry['generation']) ? $entry : null;
    }

    /** @param  array<string, mixed>  $entry */
    public static function write(string $key, array $entry): void
    {
        try {
            self::ensureDirectory();
            self::writeAtomically(self::file($key), serialize($entry));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** @param  array<string, mixed>  $entry */
    public static function isFresh(array $entry): bool
    {
        return $entry['generation'] === self::generation()
            && now()->getTimestamp() - (int) $entry['created'] < (int) config('site.page_cache.ttl');
    }

    /** @param  array<string, mixed>  $entry */
    public static function isServableStale(array $entry): bool
    {
        return now()->getTimestamp() - (int) $entry['created'] < (int) config('site.page_cache.stale');
    }

    /**
     * One rebuild at a time per URL: the first request takes the lock and renders, the others keep the stale copy.
     * Returns the open lock handle, or null when another request holds it.
     *
     * @return resource|null
     */
    public static function tryLock(string $key)
    {
        try {
            self::ensureDirectory();
            $handle = @fopen(self::file($key).'.lock', 'c');
            if ($handle === false) {
                return null;
            }
            if (! flock($handle, LOCK_EX | LOCK_NB)) {
                fclose($handle);

                return null;
            }

            return $handle;
        } catch (Throwable) {
            return null;
        }
    }

    /** @param  resource|null  $handle */
    public static function unlock($handle): void
    {
        if (is_resource($handle)) {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /** Deletes pages (and their lock files) not written for $seconds. Returns how many files went. */
    public static function prune(int $seconds): int
    {
        $directory = self::directory();
        if (! is_dir($directory)) {
            return 0;
        }

        $deleted = 0;
        $cutoff = time() - $seconds;
        foreach (glob($directory.DIRECTORY_SEPARATOR.'*.page*') ?: [] as $path) {
            if (@filemtime($path) < $cutoff && @unlink($path)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    private static function ensureDirectory(): void
    {
        $directory = self::directory();
        if (! is_dir($directory)) {
            File::ensureDirectoryExists($directory, 0755);
        }
    }

    /** Readers never see a half-written file: write beside it, then rename over it. */
    private static function writeAtomically(string $path, string $contents): void
    {
        $temporary = $path.'.'.bin2hex(random_bytes(4)).'.tmp';
        if (file_put_contents($temporary, $contents) === false) {
            throw new \RuntimeException("Could not write {$temporary}");
        }
        if (! @rename($temporary, $path)) {
            @unlink($temporary);
            throw new \RuntimeException("Could not replace {$path}");
        }
    }
}
