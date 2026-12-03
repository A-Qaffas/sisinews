<?php

namespace App\Support\Html;

/**
 * Puts a piece of HTML (the in-story ad slot) after the Nth paragraph of a story body, counting only paragraphs that
 * stand on their own: a <p> inside a quote, list, table, figure or other block does not count, and the slot is never
 * put inside one. If the story has no paragraph after the Nth (too short), nothing is inserted, so the slot never
 * becomes the last thing in the text or appears in a story with almost no text.
 *
 * Runs on display, on HTML that HtmlSanitizer already cleaned on save.
 */
final class InlineSlot
{
    /** Tags that may hold paragraphs of their own; depth > 0 means "inside one". */
    private const CONTAINERS = 'blockquote|table|ul|ol|figure|div|section|aside|details|pre';

    public static function afterParagraph(string $html, int $n, string $insert): string
    {
        if ($n < 1 || trim($insert) === '' || ! preg_match_all('~<(/?)('.self::CONTAINERS.'|p)\b[^>]*>~i', $html, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return $html;
        }

        $depth = 0;
        $closed = 0;
        $insertAt = null;

        foreach ($tags as $tag) {
            $closing = $tag[1][0] === '/';
            $name = strtolower($tag[2][0]);

            if ($name !== 'p') {
                $depth = max(0, $depth + ($closing ? -1 : 1));

                continue;
            }

            if ($depth > 0) {
                continue;
            }

            if ($closing) {
                $closed++;
                if ($closed === $n) {
                    $insertAt = $tag[0][1] + strlen($tag[0][0]);
                }
            } elseif ($insertAt !== null) {
                // A further top-level paragraph exists, so the slot sits between text, not at its end.
                return substr($html, 0, $insertAt)."\n".$insert."\n".substr($html, $insertAt);
            }
        }

        return $html;
    }
}
