<?php

declare(strict_types=1);

namespace MinPin\WordPress\I18n;

/**
 * Translations of the plugin. WordPress loads the texts of PHP by itself: from the language packs of
 * translate.wordpress.org, and in the repository from languages/, which the archive does not have.
 */
final class TextDomain
{
    /** For a script that uses wp.i18n. Without a file in languages/ WordPress takes the language pack. */
    public static function forScript(string $handle): void
    {
        wp_set_script_translations($handle, 'minpin', dirname(\MinPin\PLUGIN_FILE) . '/languages/');
    }

    /**
     * For a script module, which WordPress cannot translate itself: only the texts that have a translation.
     *
     * @param array<string, string> $texts translations by the English text
     *
     * @return array<string, list<string>>
     */
    public static function forModule(array $texts): array
    {
        $translated = array_filter($texts, static fn (string $text, string $english): bool => $text !== $english, ARRAY_FILTER_USE_BOTH);

        return array_map(static fn (string $text): array => [$text], $translated);
    }
}
