<?php

namespace App\Support\Video;

use App\Enums\VideoProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Turns a pasted video link into [provider, ref]. Full links are read offline (VideoProvider::fromUrl). Short links
 * (fb.watch/..., facebook.com/share/v/..., vm.tiktok.com/..., tiktok.com/t/...) only say where the video is after a
 * redirect, so they are followed here, once, when a journalist inserts the video: the full address is what gets
 * stored, and nothing is ever fetched when a story is saved or shown.
 *
 * Only redirects that stay on Facebook or TikTok are followed (at most 5), without cookies, with a short timeout.
 */
final class ShortLinks
{
    private const MAX_HOPS = 5;

    private const FOLLOW_HOSTS = '/(?:^|\.)(?:facebook\.com|fb\.watch|fb\.com|tiktok\.com)$/i';

    /** @var array<string, array{0: VideoProvider, 1: string}|null> one lookup per link per request (the rule and the save both ask) */
    private static array $memo = [];

    /** @return array{0: VideoProvider, 1: string}|null */
    public static function resolve(string $input): ?array
    {
        $input = trim($input);
        if (($found = VideoProvider::fromUrl($input)) !== null) {
            return $found;
        }
        if (! VideoProvider::isShortLink($input)) {
            return null;
        }

        return self::$memo[$input] ??= self::follow($input);
    }

    /** @return array{0: VideoProvider, 1: string}|null */
    private static function follow(string $url): ?array
    {
        try {
            for ($hop = 0; $hop < self::MAX_HOPS; $hop++) {
                $response = Http::withOptions(['allow_redirects' => false])
                    ->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; sisi.news link check)'])
                    ->timeout(6)
                    ->get($url);

                $location = $response->header('Location');
                if (! $response->redirect() || $location === '') {
                    return null;
                }

                $next = self::absolute($url, $location);
                if ($next === null) {
                    return null;
                }
                if (($found = VideoProvider::fromUrl($next)) !== null) {
                    return $found;
                }

                $host = (string) parse_url($next, PHP_URL_HOST);
                if (preg_match(self::FOLLOW_HOSTS, $host) !== 1) {
                    return null;
                }
                $url = $next;
            }
        } catch (ConnectionException|Throwable) {
            return null;
        }

        return null;
    }

    private static function absolute(string $base, string $location): ?string
    {
        if (str_starts_with($location, 'https://')) {
            return $location;
        }
        if (str_starts_with($location, '/') && ! str_starts_with($location, '//')) {
            $parts = parse_url($base);

            return 'https://'.($parts['host'] ?? '').$location;
        }

        return null;
    }

    /** Tests only. */
    public static function forget(): void
    {
        self::$memo = [];
    }
}
