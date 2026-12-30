<?php

namespace App\Support;

/**
 * The link to the general terms on the website (ticket #282, decision 29-12-2026): one config key, used by info cards,
 * the order confirmation mail and the mail layout. Herniapoli orders get the same terms.
 */
final class GeneralTermsLink
{
    public const LABEL = 'Algemene voorwaarden';

    public static function url(): string
    {
        return (string) config('info_cards.terms_url');
    }

    public static function anchor(): string
    {
        return '<a href="'.e(self::url()).'" target="_blank">'.self::LABEL.'</a>';
    }

    /**
     * Makes sure an order confirmation mail body has exactly one link to the terms: added when the template has none,
     * extra copies become plain text.
     */
    public static function ensureExactlyOnce(string $html): string
    {
        $url = preg_quote(rtrim(self::url(), '/'), '#');
        $pattern = '#<a\b[^>]*\bhref\s*=\s*(["\'])'.$url.'/?\1[^>]*>(.*?)</a>#is';
        $seen = 0;

        $html = preg_replace_callback($pattern, function (array $match) use (&$seen): string {
            $seen++;

            if ($seen > 1) {
                return $match[2];
            }

            // Keep the first link, with exactly the configured href.
            return (string) preg_replace('#\bhref\s*=\s*(["\']).*?\1#is', 'href="'.e(self::url()).'"', $match[0], 1);
        }, $html) ?? $html;

        if ($seen > 0) {
            return $html;
        }

        $paragraph = '<p>Op uw onderzoek zijn onze '.self::anchor().' van toepassing.</p>';

        return str_contains(strtolower($html), '</body>')
            ? (string) preg_replace('#</body>#i', $paragraph.'</body>', $html, 1)
            : $html.$paragraph;
    }
}
