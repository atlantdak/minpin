<?php

declare(strict_types=1);

namespace MinPin\WordPress\Reference;

/**
 * Names of countries (ISO 3166-1) and currencies (ISO 4217) in the languages of the world.
 *
 * The data is copied unchanged from https://github.com/umpirsky/country-list and
 * https://github.com/umpirsky/currency-list (MIT, see LICENSE next to each list). Languages whose
 * list equals the English one are left out: English is what a missing language gets anyway.
 */
final class LocalizedNames
{
    /** WordPress locale => name of the list, where they differ. */
    private const COUNTRY_LOCALES = [
        'bel'    => 'be',
        'rup'    => 'ro',
        'rup_MK' => 'ro',
        'szl'    => 'pl',
        'szl_PL' => 'pl',
        'fur'    => 'it',
        'pt_BR'  => 'pt',
        'kir'    => 'ky',
    ];

    private const CURRENCY_LOCALES = [
        'bel'    => 'be',
        'szl'    => 'pl',
        'szl_PL' => 'pl',
        'rup'    => 'ro',
        'rup_MK' => 'ro',
        'fur'    => 'it',
        'pt_BR'  => 'pt',
        'kir'    => 'ky',
        'zh_TW'  => 'zh_Hant_TW',
        'zh_MO'  => 'zh_Hant_MO',
    ];

    /** @return array<string, string> country code => name */
    public static function countries(?string $locale = null): array
    {
        return self::load('country', self::COUNTRY_LOCALES, $locale);
    }

    /** @return array<string, string> currency code => name, historical currencies included */
    public static function currencies(?string $locale = null): array
    {
        return self::load('currency', self::CURRENCY_LOCALES, $locale);
    }

    /**
     * @param 'country'|'currency'  $list
     * @param array<string, string> $replacements
     * @return array<string, string>
     */
    private static function load(string $list, array $replacements, ?string $locale): array
    {
        $locale = $locale ?: determine_locale();
        $locale = apply_filters("minpin_wp2umpirsky_{$list}_locale_replacements", $replacements)[$locale] ?? $locale;

        // "uk_UA" → "uk"; English if the language is unknown.
        foreach ([$locale, preg_split('/[_\-]/', $locale)[0], 'en'] as $name) {
            $file = __DIR__ . "/{$list}-list/data/{$name}.php";
            if (file_exists($file)) {
                return require $file;
            }
        }

        return [];
    }
}
