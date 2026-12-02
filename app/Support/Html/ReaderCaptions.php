<?php

namespace App\Support\Html;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * A picture in a story keeps its caption as alt text (the editor has no caption element, and a figure would not
 * survive a round trip through it). For readers, a picture that stands on its own line and has a caption is shown
 * as <figure><img><figcaption>caption</figcaption></figure>, like the hero picture.
 *
 * Runs on display, on HTML that HtmlSanitizer already cleaned on save; the caption is re-escaped by DOMDocument.
 * A picture inside a link, a table cell or a sentence is left as it is.
 */
final class ReaderCaptions
{
    public static function apply(?string $html): string
    {
        $html = (string) $html;
        if (! str_contains($html, '<img') || ! str_contains($html, 'alt="')) {
            return $html;
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?><div>'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $document->getElementsByTagName('div')->item(0);
        if ($root === null) {
            return $html;
        }

        $changed = false;
        foreach (iterator_to_array($document->getElementsByTagName('img')) as $image) {
            $changed = self::wrap($document, $root, $image) || $changed;
        }

        if (! $changed) {
            return $html;
        }

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $document->saveHTML($child);
        }

        return $out;
    }

    private static function wrap(DOMDocument $document, DOMNode $root, DOMElement $image): bool
    {
        $caption = trim($image->getAttribute('alt'));
        if ($caption === '') {
            return false;
        }

        $parent = $image->parentNode;
        // On its own line: directly in the body, or alone in a paragraph (pasted content).
        $slot = match (true) {
            $parent === $root => $image,
            $parent instanceof DOMElement && $parent->tagName === 'p' && $parent->parentNode === $root && self::onlyChild($parent, $image) => $parent,
            default => null,
        };
        if ($slot === null) {
            return false;
        }

        $figure = $document->createElement('figure');
        $figcaption = $document->createElement('figcaption');
        $figcaption->setAttribute('dir', 'auto');
        $figcaption->appendChild($document->createTextNode($caption));

        $root->replaceChild($figure, $slot);
        $figure->appendChild($image);
        $figure->appendChild($figcaption);

        return true;
    }

    private static function onlyChild(DOMElement $paragraph, DOMElement $image): bool
    {
        foreach ($paragraph->childNodes as $child) {
            if ($child !== $image && trim($child->textContent) !== '') {
                return false;
            }
            if ($child instanceof DOMElement && $child !== $image && $child->tagName !== 'br') {
                return false;
            }
        }

        return true;
    }
}
