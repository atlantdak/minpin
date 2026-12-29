<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails;

/**
 * Cleaning of plain email texts and placeholder values.
 *
 * sanitize_textarea_field() does not fit: it turns "a < b" into "a &lt; b",
 * drops "<soon>" and percent codes in links. Nothing here replaces escaping:
 * the renderer escapes every plain text on output.
 */
final class PlainText
{
    /** Formatting only: rare tags such as <time> are more likely the author's own words. */
    private const TAGS = 'a|b|blockquote|br|del|div|em|font|h[1-6]|hr|i|img|ins|li|ol|p|pre|s|small|span|strike|strong'
        . '|sub|sup|table|tbody|td|tfoot|th|thead|tr|u|ul|script|style';

    /** Removes formatting tags only: other text in angle brackets stays. */
    public static function stripTags(string $text): string
    {
        // A removed tag may put the parts of another one together.
        for ($pass = 0; $pass < 10; $pass++) {
            $before = $text;
            $text   = preg_replace('@<(script|style)\b[^>]*>.*?</\1\s*>|<!--.*?-->@si', '', $text) ?? $text;
            $text   = preg_replace('@</?(?:' . self::TAGS . ')(?=[\s/>])[^<>]*>@i', '', $text) ?? $text;
            if ($text === $before) {
                break;
            }
        }

        return $text;
    }

    public static function normalizeLineEnds(string $text): string
    {
        return str_replace(["\r\n", "\r"], "\n", $text);
    }

    /** Text of a one-line field: no tags, no control characters, no line ends. */
    public static function sanitizeLine(string $text): string
    {
        return self::oneLine(self::sanitizeMultiline($text));
    }

    /** Every run of whitespace, line and paragraph separators included, becomes one space. */
    public static function oneLine(string $text): string
    {
        return trim(preg_replace('/[\s\x{85}\x{2028}\x{2029}]+/u', ' ', $text) ?? str_replace(["\r", "\n"], ' ', $text));
    }

    /** Paragraphs and lines stay, a link becomes its address. */
    public static function fromHtml(string $html): string
    {
        $html = preg_replace('~<a\b[^>]*\bhref="([^"]*)"[^>]*>.*?</a>~is', '$1', $html) ?? $html;
        $html = preg_replace(['~\s*\n\s*~', '~</p>~i', '~<(?:br|/li|/div|/h[1-6]|/tr)\b[^>]*>~i'], [' ', "\n\n", "\n"], $html) ?? $html;
        $text = html_entity_decode(wp_strip_all_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace(['/[ \t]*\n[ \t]*/', '/\n{3,}/'], ["\n", "\n\n"], $text) ?? $text);
    }

    /** Text of a multi-line field: no tags, no control characters, "\n" line ends. */
    public static function sanitizeMultiline(string $text): string
    {
        $text = self::normalizeLineEnds($text);
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text) ?? $text;

        return trim(self::stripTags($text));
    }
}
