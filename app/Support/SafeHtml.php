<?php

namespace App\Support;

use Dom\Element;
use Dom\HTMLDocument;

/**
 * Removes active content from rich text (ticket #282, info cards) with PHP's own HTML5 parser, no extra dependency:
 * scripting and embedding elements, event handler attributes (onerror, onclick, …) and javascript:/vbscript:/data:
 * links. Ordinary markup (headings, lists, tables, bold, links, images) stays.
 */
final class SafeHtml
{
    /** Elements removed together with their content. */
    private const REMOVED_ELEMENTS = [
        'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'link', 'meta', 'base',
        'form', 'input', 'button', 'textarea', 'select', 'option', 'template', 'noscript', 'svg', 'math',
    ];

    /** Attributes holding a URL. */
    private const URL_ATTRIBUTES = ['href', 'src', 'action', 'formaction', 'xlink:href', 'background', 'poster', 'srcset'];

    public static function clean(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        $document = HTMLDocument::createFromString(
            '<!DOCTYPE html><html><body>'.$html.'</body></html>',
            LIBXML_NOERROR | LIBXML_COMPACT
        );

        $body = $document->body;

        if ($body === null) {
            return '';
        }

        foreach ($body->querySelectorAll(implode(',', self::REMOVED_ELEMENTS)) as $element) {
            $element->remove();
        }

        foreach ($body->querySelectorAll('*') as $element) {
            self::cleanAttributes($element);
        }

        return $body->innerHTML;
    }

    /**
     * True when the text has no visible content (only tags and whitespace) and no image.
     */
    public static function isEmpty(?string $html): bool
    {
        $clean = self::clean($html);

        if (str_contains(strtolower($clean), '<img')) {
            return false;
        }

        return trim(html_entity_decode(strip_tags($clean), ENT_QUOTES | ENT_HTML5, 'UTF-8'), " \t\n\r\0\x0B\u{00A0}") === '';
    }

    private static function cleanAttributes(Element $element): void
    {
        foreach (iterator_to_array($element->attributes) as $attribute) {
            $name = strtolower($attribute->name);

            if (str_starts_with($name, 'on')) {
                $element->removeAttribute($attribute->name);

                continue;
            }

            if (in_array($name, self::URL_ATTRIBUTES, true) && self::isDangerousUrl($attribute->value, $name, $element)) {
                $element->removeAttribute($attribute->name);

                continue;
            }

            if ($name === 'style' && preg_match('/expression\s*\(|javascript:|url\s*\(/i', $attribute->value)) {
                $element->removeAttribute($attribute->name);
            }
        }
    }

    private static function isDangerousUrl(string $value, string $attribute, Element $element): bool
    {
        // Browsers ignore control characters and whitespace inside the scheme ("java\tscript:").
        $normalised = strtolower(preg_replace('/[\x00-\x20]+/', '', html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');

        if (str_starts_with($normalised, 'javascript:') || str_starts_with($normalised, 'vbscript:')) {
            return true;
        }

        if (str_starts_with($normalised, 'data:')) {
            // Embedded raster images are content; any other data URL (html, svg) can run script.
            return ! ($attribute === 'src' && strtolower($element->localName) === 'img'
                && preg_match('#^data:image/(png|jpe?g|gif|webp);#', $normalised) === 1);
        }

        return false;
    }
}
