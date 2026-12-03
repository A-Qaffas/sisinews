<?php

namespace App\Support\Video;

use App\Enums\VideoProvider;
use DOMDocument;
use DOMElement;

/**
 * A video inside a story body is stored as the story editor's own "custom block" placeholder:
 *
 *     <div data-type="customBlock" data-config="{&quot;url&quot;:&quot;https://www.youtube.com/watch?v=…&quot;}" data-id="video"></div>
 *
 * - The editor (Filament RichEditor + App\Filament\Support\VideoBlock) reads it back as a video it can preview, edit
 *   and move, so no conversion happens between the database and the editor.
 * - HtmlSanitizer keeps a placeholder only when its link is a video VideoProvider recognises, and rewrites it into
 *   exactly the form above with the canonical link rebuilt from provider + ref. Anything else (an iframe, a block
 *   with an unknown link or extra attributes) is removed. No iframe ever comes from stored HTML.
 * - The story page swaps each placeholder for a click-to-play player built from fixed templates (render()).
 * - The automatic English edition hides placeholders from the translator behind tokens (protect()/restore()).
 */
final class VideoBlocks
{
    public const BLOCK_ID = 'video';

    /** An empty custom-block div. A '>' inside an attribute would end the match early, so such a tag fails closed. */
    private const PATTERN = '~<div\b[^>]*\bdata-type\s*=\s*(["\']?)customBlock\1[^>]*>\s*</div>~i';

    /** The stored form, rebuilt from provider + ref so the same video always serialises the same way. */
    public static function placeholder(VideoProvider $provider, string $ref): string
    {
        $config = json_encode(['url' => $provider->watchUrl($ref)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return '<div data-type="customBlock" data-config="'.htmlspecialchars((string) $config, ENT_QUOTES, 'UTF-8').'" data-id="'.self::BLOCK_ID.'"></div>';
    }

    /**
     * The video a block's config describes (offline: a short link is not followed here).
     *
     * @param  array<string, mixed>|null  $config
     * @return array{0: VideoProvider, 1: string}|null
     */
    public static function fromConfig(?array $config): ?array
    {
        $url = $config['url'] ?? null;

        return is_string($url) ? VideoProvider::fromUrl($url) : null;
    }

    /**
     * Calls $replace for every custom-block placeholder in $html with the video it holds (null when it is not a
     * recognised video block) and puts the returned string in its place.
     *
     * @param  callable(array{0: VideoProvider, 1: string}|null, string): string  $replace
     */
    public static function map(string $html, callable $replace): string
    {
        if (! str_contains($html, 'customBlock')) {
            return $html;
        }

        return (string) preg_replace_callback(self::PATTERN, fn (array $m) => $replace(self::read($m[0]), $m[0]), $html);
    }

    /**
     * Step one of HtmlSanitizer: each recognised video block becomes a random token the sanitizer leaves alone
     * (a text paragraph); anything else that claims to be a block is dropped.
     *
     * @return array{0: string, 1: array<string, string>} html with tokens, token => canonical placeholder
     */
    public static function protect(string $html): array
    {
        $blocks = [];
        $salt = bin2hex(random_bytes(6));

        $html = self::map($html, function (?array $video) use (&$blocks, $salt): string {
            if ($video === null) {
                return '';
            }
            $token = 'sisivideo'.$salt.'n'.count($blocks);
            $blocks[$token] = self::placeholder(...$video);

            return '<p>'.$token.'</p>';
        });

        return [$html, $blocks];
    }

    /**
     * Puts the placeholders back where their tokens are. A token the text lost (the translator dropped it) still
     * gets its video, at the end, so a video is never lost silently.
     *
     * @param  array<string, string>  $blocks
     */
    public static function restore(string $html, array $blocks): string
    {
        foreach ($blocks as $token => $placeholder) {
            $count = 0;
            $html = (string) preg_replace('~<p\b[^>]*>\s*'.preg_quote($token, '~').'\s*</p>~', str_replace(['\\', '$'], ['\\\\', '\\$'], $placeholder), $html, 1, $count);
            if ($count === 0) {
                $html = str_contains($html, $token)
                    ? str_replace($token, $placeholder, $html)
                    : rtrim($html)."\n".$placeholder;
            }
        }

        return $html;
    }

    /** @return list<VideoProvider> the providers of the videos in $html, each once, in order */
    public static function providers(string $html): array
    {
        $found = [];
        self::map($html, function (?array $video, string $original) use (&$found): string {
            if ($video !== null && ! in_array($video[0], $found, true)) {
                $found[] = $video[0];
            }

            return $original;
        });

        return $found;
    }

    /** @return array{0: VideoProvider, 1: string}|null */
    private static function read(string $tag): ?array
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?>'.$tag, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $div = $document->getElementsByTagName('div')->item(0);
        if (! $div instanceof DOMElement || $div->getAttribute('data-id') !== self::BLOCK_ID) {
            return null;
        }

        $config = json_decode($div->getAttribute('data-config'), true);

        return self::fromConfig(is_array($config) ? $config : null);
    }
}
