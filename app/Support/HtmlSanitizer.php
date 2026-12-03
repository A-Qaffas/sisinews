<?php

namespace App\Support;

use App\Support\Video\VideoBlocks;
use Stevebauman\Purify\Facades\Purify;

/**
 * Article bodies are rich-text HTML from staff accounts and are rendered
 * unescaped on the public site, so they are sanitized on write (see the
 * ArticleTranslation::body mutator). The allow-list lives in config/purify.php.
 *
 * The one thing outside that list is a video placeholder from the story editor's "Insert video" button: it is
 * set aside before the allow-list runs and put back afterwards only as VideoBlocks::placeholder(), rebuilt from a
 * link VideoProvider recognises. Raw iframes and unrecognised placeholders are removed like any other unknown tag.
 */
final class HtmlSanitizer
{
    /** Null and blank input yield an empty string; the result is stable under a second pass. */
    public static function clean(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        [$html, $videos] = VideoBlocks::protect($html);

        return trim(VideoBlocks::restore((string) Purify::config('article')->clean($html), $videos));
    }
}
