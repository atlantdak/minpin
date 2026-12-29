<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails;

/**
 * Turns a plain email text into HTML paragraphs, or a subject/heading into one
 * plain line. The text and every placeholder value are escaped, except block
 * placeholders (PlaceholderCatalog::BLOCKS), whose values are ready HTML.
 *
 * Tags outside PlaceholderCatalog::all() (the ones of a visit, an account or an
 * add-on) are HTML too: it goes through wp_kses_post().
 */
final class PlainTextRenderer
{
    private const DETAILS = 'reservations_details';

    /** The only plain value a customer writes in several lines. */
    private const NOTES = 'customer_notes';

    /** @var list<string>|null */
    private ?array $knownTags = null;

    public function __construct(private readonly PlaceholderCatalog $placeholders)
    {
    }

    /**
     * An empty line starts a new paragraph, a single line end is a <br>.
     *
     * @param \Closure(string $tag): string $tagValue value of one placeholder;
     *        "{tag}" itself when the email does not have it
     * @param (\Closure(): string)|null $detailsBlock HTML shown instead of the
     *        {reservations_details} list
     * @param string $pStyle inline style of every paragraph
     */
    public function paragraphs(
        string $text,
        \Closure $tagValue,
        ?\Closure $detailsBlock = null,
        string $pStyle = '',
    ): string {
        $open = $pStyle === '' ? '<p>' : '<p style="' . esc_attr($pStyle) . '">';
        $text = PlainText::normalizeLineEnds($text);
        $html = '';

        foreach (preg_split('/\n[ \t]*\n\s*/', trim($text)) ?: [] as $paragraph) {
            // The details are a list: HTML does not allow one inside <p>.
            foreach (preg_split('/(\{' . self::DETAILS . '\})/i', $paragraph, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $index => $part) {
                if ($index % 2 === 1) {
                    $html .= $detailsBlock !== null
                        ? $detailsBlock()
                        : '<ul>' . $tagValue(self::DETAILS) . '</ul>';
                    continue;
                }
                $part = trim($part);
                $line = $part === '' ? '' : $this->line($part, $tagValue);
                // Nothing but empty placeholders: no gap in the text.
                if (trim(strip_tags($line, '<img>')) !== '') {
                    $html .= $open . $line . '</p>';
                }
            }
        }

        return $html;
    }

    /**
     * Subject or heading: one line of plain text, NOT escaped. Block
     * placeholders have no place here and stay as they are written. Entities are
     * decoded, as readers see them in the body: esc_html() leaves them alone there.
     *
     * @param \Closure(string $tag): string $tagValue
     */
    public function inline(string $text, \Closure $tagValue): string
    {
        $out = '';
        foreach ($this->split($text) as [$chunk, $tag]) {
            $out .= $tag === null || $this->placeholders->isBlock($tag)
                ? html_entity_decode($chunk, ENT_QUOTES | ENT_HTML5, 'UTF-8')
                : $this->plainValue($this->resolve($chunk, $tag, $tagValue) ?? $chunk);
        }

        return PlainText::oneLine($out);
    }

    /** @param \Closure(string $tag): string $tagValue */
    private function line(string $text, \Closure $tagValue): string
    {
        $out = '';
        foreach ($this->split($text) as [$chunk, $tag]) {
            if ($tag === null) {
                $out .= str_replace("\n", '<br>', esc_html($chunk));
            } elseif ($this->placeholders->isBlock($tag)) {
                $out .= $tagValue($tag);
            } elseif (!in_array($tag, $this->knownTags ?? [], true)) {
                $value = $this->resolve($chunk, $tag, $tagValue);
                $out  .= $value === null ? esc_html($chunk) : wp_kses_post($value);
            } elseif ($tag === self::NOTES) {
                $notes = PlainText::normalizeLineEnds(trim($this->plainValue($tagValue($tag))));
                $out  .= str_replace("\n", '<br>', esc_html($notes));
            } else {
                $out .= esc_html($this->plainValue($tagValue($tag)));
            }
        }

        return $out;
    }

    /**
     * The value of a tag, null when the email does not have it.
     *
     * @param \Closure(string $tag): string $tagValue
     */
    private function resolve(string $source, string $tag, \Closure $tagValue): ?string
    {
        $value = $tagValue($tag);

        return strcasecmp($value, $source) === 0 ? null : $value;
    }

    /**
     * Pieces of the text in order. The tag is null for ordinary text, in lower
     * case for a catalog placeholder and as written for any other "{…}".
     *
     * @return list<array{string, ?string}> [source text, tag]
     */
    private function split(string $text): array
    {
        // Not in the constructor: the catalog has translated labels, and this
        // object is built before WordPress may load translations.
        $this->knownTags ??= array_column($this->placeholders->all(), 'tag');

        $pieces = [];
        foreach (preg_split('/(\{[\w-]+\})/', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $index => $piece) {
            $tag = null;
            if ($index % 2 === 1) {
                $tag   = trim($piece, '{}');
                $lower = strtolower($tag);
                $tag   = in_array($lower, $this->knownTags, true) ? $lower : $tag;
            }
            $pieces[] = [$piece, $tag];
        }

        return $pieces;
    }

    /** Values are HTML with entities. */
    private function plainValue(string $value): string
    {
        return PlainText::stripTags(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
