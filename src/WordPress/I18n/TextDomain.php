<?php

declare(strict_types=1);

namespace MinPin\WordPress\I18n;

/** The translations shipped in languages/. */
final class TextDomain
{
    public static function register(): void
    {
        // Before post types, roles and settings, which put translated names into their labels.
        add_action('init', static function (): void {
            load_plugin_textdomain('minpin', false, self::relativeDir());
        }, -1);
    }

    /** The language files for a script that uses wp.i18n: minpin-{locale}-{handle}.json. */
    public static function forScript(string $handle): void
    {
        wp_set_script_translations($handle, 'minpin', self::absoluteDir());
    }

    /**
     * The same file as an array, for a script module, which WordPress cannot translate itself.
     * Language packs of the site come second, like they do for the .mo files.
     *
     * @return array<string, list<string>> translations by the English text
     */
    public static function forModule(string $handle): array
    {
        $name = sprintf('minpin-%s-%s.json', determine_locale(), $handle);
        foreach ([self::absoluteDir(), WP_LANG_DIR . '/plugins/'] as $dir) {
            if (is_readable($dir . $name)) {
                $texts = json_decode((string) file_get_contents($dir . $name), true)['locale_data']['messages'] ?? [];
                unset($texts['']);

                return $texts;
            }
        }

        return [];
    }

    /** From the plugins directory, as load_plugin_textdomain() wants it: "minpin/languages/". */
    public static function relativeDir(): string
    {
        return trailingslashit(plugin_basename(dirname(\MinPin\PLUGIN_FILE))) . 'languages/';
    }

    public static function absoluteDir(): string
    {
        return trailingslashit(dirname(\MinPin\PLUGIN_FILE)) . 'languages/';
    }
}
