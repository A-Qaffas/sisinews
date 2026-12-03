<?php

namespace App\Enums;

/**
 * The outside services a video inside a story body may come from (the "Insert video" button of the story editor).
 * Same rules as LiveProvider: only a provider + a validated reference is ever stored, every address the page uses is
 * built here from a fixed template, and the player is loaded only after a reader presses play.
 *
 * Shapes: a YouTube Short, a Facebook reel, an Instagram reel and every TikTok are portrait (9:16); an Instagram post
 * is shown in Instagram's own card; X has no player that works without its script, so an X post is a link card.
 */
enum VideoProvider: string
{
    case YouTube = 'youtube';
    case YouTubeShort = 'youtube-short';
    case Vimeo = 'vimeo';
    case Facebook = 'facebook';
    case FacebookReel = 'facebook-reel';
    case Instagram = 'instagram';
    case InstagramReel = 'instagram-reel';
    case TikTok = 'tiktok';
    case X = 'x';

    private const YT_ID = '[A-Za-z0-9_-]{11}';

    /** The service's name as readers and journalists know it. */
    public function label(): string
    {
        return match ($this) {
            self::YouTube, self::YouTubeShort => 'YouTube',
            self::Vimeo => 'Vimeo',
            self::Facebook, self::FacebookReel => 'Facebook',
            self::Instagram, self::InstagramReel => 'Instagram',
            self::TikTok => 'TikTok',
            self::X => 'X',
        };
    }

    /** landscape (16:9), portrait (9:16), instagram (Instagram's card) or card (a link, no player). */
    public function shape(): string
    {
        return match ($this) {
            self::YouTube, self::Vimeo, self::Facebook => 'landscape',
            self::YouTubeShort, self::FacebookReel, self::InstagramReel, self::TikTok => 'portrait',
            self::Instagram => 'instagram',
            self::X => 'card',
        };
    }

    /**
     * The player address, or null when the service has no script-free player (X). Privacy-friendly where the service
     * offers it (youtube-nocookie.com, Vimeo dnt=1); autoplay is fine because it is created only on a reader's click.
     */
    public function embedUrl(string $ref): ?string
    {
        return match ($this) {
            self::YouTube, self::YouTubeShort => 'https://www.youtube-nocookie.com/embed/'.rawurlencode($ref).'?autoplay=1&rel=0&playsinline=1',
            self::Vimeo => 'https://player.vimeo.com/video/'.self::vimeoQuery($ref, 'autoplay=1&dnt=1'),
            self::Facebook, self::FacebookReel => 'https://www.facebook.com/plugins/video.php?href='.rawurlencode($this->watchUrl($ref)).'&show_text=false&autoplay=true',
            self::Instagram => 'https://www.instagram.com/p/'.rawurlencode($ref).'/embed/',
            self::InstagramReel => 'https://www.instagram.com/reel/'.rawurlencode($ref).'/embed/',
            self::TikTok => 'https://www.tiktok.com/player/v1/'.rawurlencode($ref).'?autoplay=1&rel=0',
            self::X => null,
        };
    }

    /** The video on the service itself: the link under the player, the X card, and what the editor's form shows. */
    public function watchUrl(string $ref): string
    {
        return match ($this) {
            self::YouTube => 'https://www.youtube.com/watch?v='.rawurlencode($ref),
            self::YouTubeShort => 'https://www.youtube.com/shorts/'.rawurlencode($ref),
            self::Vimeo => 'https://vimeo.com/'.implode('/', array_map('rawurlencode', explode('/', $ref))),
            self::Facebook => 'https://www.facebook.com/watch/?v='.rawurlencode($ref),
            self::FacebookReel => 'https://www.facebook.com/reel/'.rawurlencode($ref),
            self::Instagram => 'https://www.instagram.com/p/'.rawurlencode($ref).'/',
            self::InstagramReel => 'https://www.instagram.com/reel/'.rawurlencode($ref).'/',
            // TikTok opens a video from its number whatever account name is in front, including none.
            self::TikTok => 'https://www.tiktok.com/@/video/'.rawurlencode($ref),
            self::X => 'https://x.com/'.implode('/status/', array_map('rawurlencode', explode('/', $ref, 2))),
        };
    }

    /** A still picture for the click-to-play poster, where the service publishes one at a fixed address (YouTube). */
    public function posterUrl(string $ref): ?string
    {
        return match ($this) {
            self::YouTube, self::YouTubeShort => 'https://i.ytimg.com/vi/'.rawurlencode($ref).'/hqdefault.jpg',
            default => null,
        };
    }

    /** The host the player iframe loads from (for the story page's Content-Security-Policy frame-src). */
    public function frameHost(): ?string
    {
        return match ($this) {
            self::YouTube, self::YouTubeShort => 'https://www.youtube-nocookie.com',
            self::Vimeo => 'https://player.vimeo.com',
            self::Facebook, self::FacebookReel => 'https://www.facebook.com',
            self::Instagram, self::InstagramReel => 'https://www.instagram.com',
            self::TikTok => 'https://www.tiktok.com',
            self::X => null,
        };
    }

    /** True for a reference this provider could have produced; used again on every read, never trusted from storage. */
    public function isValidRef(string $ref): bool
    {
        $pattern = match ($this) {
            self::YouTube, self::YouTubeShort => '/^'.self::YT_ID.'$/',
            self::Vimeo => '~^\d{6,12}(?:/[0-9a-f]{6,20})?$~',
            self::Facebook, self::FacebookReel => '/^\d{6,25}$/',
            self::Instagram, self::InstagramReel => '/^[A-Za-z0-9_-]{5,40}$/',
            self::TikTok => '/^\d{10,25}$/',
            self::X => '~^[A-Za-z0-9_]{1,15}/\d{5,25}$~',
        };

        return preg_match($pattern, $ref) === 1;
    }

    /**
     * Short links that only say where the video is after a redirect (fb.watch, facebook.com/share/..., vm.tiktok.com,
     * tiktok.com/t/...). They cannot be read offline; App\Support\Video\ShortLinks follows them when a link is inserted.
     */
    public static function isShortLink(string $input): bool
    {
        $parts = self::safeParts(trim($input));
        if ($parts === null) {
            return false;
        }
        [$host, $path] = $parts;

        return match ($host) {
            'fb.watch' => preg_match('~^/[A-Za-z0-9_-]{4,20}/?$~', $path) === 1,
            'facebook.com', 'm.facebook.com', 'web.facebook.com' => preg_match('~^/share/(?:v|r)/[A-Za-z0-9_-]{4,30}/?$~', $path) === 1,
            'vm.tiktok.com', 'vt.tiktok.com' => preg_match('~^/[A-Za-z0-9_-]{4,20}/?$~', $path) === 1,
            'tiktok.com', 'm.tiktok.com' => preg_match('~^/t/[A-Za-z0-9_-]{4,20}/?$~', $path) === 1,
            default => false,
        };
    }

    /**
     * Reads a pasted link (no network) and returns [provider, ref], or null when it is not a video link this site
     * can show. Tracking parameters (?si=, ?igsh=, ?t=...) are ignored; the stored link is rebuilt from the ref.
     *
     * @return array{0: self, 1: string}|null
     */
    public static function fromUrl(string $input): ?array
    {
        $parts = self::safeParts(trim($input));
        if ($parts === null) {
            return null;
        }
        [$host, $path, $query] = $parts;

        $found = match (true) {
            in_array($host, ['youtube.com', 'm.youtube.com', 'youtube-nocookie.com', 'music.youtube.com'], true) => self::youtube($path, $query),
            $host === 'youtu.be' => preg_match('~^/('.self::YT_ID.')/?$~', $path, $m) === 1 ? [self::YouTube, $m[1]] : null,
            in_array($host, ['vimeo.com', 'player.vimeo.com'], true) => self::vimeo($host, $path, $query),
            in_array($host, ['facebook.com', 'm.facebook.com', 'web.facebook.com', 'mbasic.facebook.com', 'fb.com'], true) => self::facebook($path, $query),
            $host === 'instagram.com' => self::instagram($path),
            in_array($host, ['tiktok.com', 'm.tiktok.com'], true) => self::tiktok($path),
            in_array($host, ['x.com', 'twitter.com', 'mobile.twitter.com', 'mobile.x.com'], true) => self::x($path),
            default => null,
        };

        return $found !== null && $found[0]->isValidRef($found[1]) ? $found : null;
    }

    /**
     * Same input hygiene as LiveProvider::fromInput(): short https links only, no credentials or ports, and the
     * query is matched with patterns, never parse_str (thousands of parameters cannot trip max_input_vars).
     *
     * @return array{0: string, 1: string, 2: string}|null host without "www.", path, query
     */
    private static function safeParts(string $input): ?array
    {
        if ($input === '' || strlen($input) > 2048 || preg_match('/[\s\\\\\x00-\x1F\x7F]/', $input) === 1) {
            return null;
        }

        $parts = parse_url($input);
        if (! is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' || ! isset($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return null;
        }

        return [
            strtolower((string) preg_replace('/^www\./i', '', $parts['host'])),
            $parts['path'] ?? '',
            $parts['query'] ?? '',
        ];
    }

    /** @return array{0: self, 1: string}|null */
    private static function youtube(string $path, string $query): ?array
    {
        if ($path === '/watch' && preg_match('/(?:^|&)v=('.self::YT_ID.')(?:&|$)/', $query, $v) === 1) {
            return [self::YouTube, $v[1]];
        }
        if (preg_match('~^/shorts/('.self::YT_ID.')/?$~', $path, $m) === 1) {
            return [self::YouTubeShort, $m[1]];
        }
        if (preg_match('~^/(?:live|embed|v)/('.self::YT_ID.')/?$~', $path, $m) === 1) {
            return [self::YouTube, $m[1]];
        }

        return null;
    }

    /** @return array{0: self, 1: string}|null an unlisted video keeps its privacy hash as "id/hash" */
    private static function vimeo(string $host, string $path, string $query): ?array
    {
        if ($host === 'player.vimeo.com') {
            if (preg_match('~^/video/(\d{6,12})/?$~', $path, $m) !== 1) {
                return null;
            }
            $hash = preg_match('/(?:^|&)h=([0-9a-f]{6,20})(?:&|$)/', $query, $h) === 1 ? '/'.$h[1] : '';

            return [self::Vimeo, $m[1].$hash];
        }

        // vimeo.com/123, vimeo.com/123/abcdef (unlisted), vimeo.com/channels/x/123, vimeo.com/groups/x/videos/123,
        // vimeo.com/showcase/x/video/123. Live events (vimeo.com/event/...) are not videos and are refused.
        if (preg_match('~^/(?:channels/[\w-]+/|groups/[\w-]+/videos/|showcase/\d+/video/|album/\d+/video/)?(\d{6,12})(?:/([0-9a-f]{6,20}))?/?$~', $path, $m) === 1) {
            return [self::Vimeo, $m[1].(isset($m[2]) && $m[2] !== '' ? '/'.$m[2] : '')];
        }

        return null;
    }

    /** @return array{0: self, 1: string}|null */
    private static function facebook(string $path, string $query): ?array
    {
        if (preg_match('~^/(?:reel|reels)/(\d{6,25})/?$~', $path, $m) === 1) {
            return [self::FacebookReel, $m[1]];
        }
        if (in_array(rtrim($path, '/'), ['/watch', '/video.php', '/watch/live'], true)
            && preg_match('/(?:^|&)v=(\d{6,25})(?:&|$)/', $query, $v) === 1) {
            return [self::Facebook, $v[1]];
        }
        // /{page}/videos/{id}, /{page}/videos/{title-slug}/{id}, /watch/live/?v=... handled above
        if (preg_match('~^/[\w.-]+/videos/(?:[^/]+/)?(\d{6,25})/?$~', $path, $m) === 1) {
            return [self::Facebook, $m[1]];
        }

        return null;
    }

    /** @return array{0: self, 1: string}|null instagram.com/p|reel|reels|tv/{code}, also with the account name in front */
    private static function instagram(string $path): ?array
    {
        if (preg_match('~^/(?:[A-Za-z0-9_.]{1,30}/)?(p|reel|reels|tv)/([A-Za-z0-9_-]{5,40})/?(?:embed/?)?$~', $path, $m) !== 1) {
            return null;
        }

        return [$m[1] === 'p' ? self::Instagram : self::InstagramReel, $m[2]];
    }

    /** @return array{0: self, 1: string}|null */
    private static function tiktok(string $path): ?array
    {
        $patterns = [
            '~^/@[\w.-]{0,40}/video/(\d{10,25})/?$~',
            '~^/v/(\d{10,25})(?:\.html)?/?$~',
            '~^/embed/(?:v2/)?(\d{10,25})/?$~',
            '~^/player/v1/(\d{10,25})/?$~',
            '~^/video/(\d{10,25})/?$~',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $path, $m) === 1) {
                return [self::TikTok, $m[1]];
            }
        }

        return null;
    }

    /** @return array{0: self, 1: string}|null kept as "account/id" so the card can link to the post */
    private static function x(string $path): ?array
    {
        if (preg_match('~^/([A-Za-z0-9_]{1,15})/status(?:es)?/(\d{5,25})(?:/(?:video|photo)/\d)?/?$~', $path, $m) !== 1) {
            return null;
        }

        return [self::X, $m[1].'/'.$m[2]];
    }

    private static function vimeoQuery(string $ref, string $params): string
    {
        [$id, $hash] = array_pad(explode('/', $ref, 2), 2, null);

        return rawurlencode($id).'?'.($hash !== null ? 'h='.rawurlencode($hash).'&' : '').$params;
    }
}
