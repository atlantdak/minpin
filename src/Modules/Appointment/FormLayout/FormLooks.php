<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\FormLayout;

use MinPin\Core\Addons\AddonHook;
use MinPin\Core\Log;

/**
 * The ready looks of the booking form: those of the plugin and those other plugins add with the
 * filter minpin_form_looks (docs/booking-form.md).
 *
 * A released look never changes: forms on the sites of customers use it. A better one is a new entry
 * under a new name, and the old one gets 'retired' => true: it leaves the list and keeps working
 * where it is chosen. tests/fixtures/form-looks.json holds what each of them gives.
 */
final class FormLooks
{
    /** Of a form that has not chosen any: never another one, for the same reason. */
    public const DEFAULT = 'clean';

    private const OWN = [
        'clean'  => ['values' => []],
        'ticket' => ['values' => ['color' => '#1d5c4a', 'background_color' => '#ffffff', 'text_color' => '#16241f', 'corners' => 'square', 'button_shape' => 'square']],
        'soft'   => ['values' => ['color' => '#8a2f62', 'background_color' => '#f8f1f5', 'text_color' => '#38202f', 'corners' => 'round', 'button_shape' => 'pill']],
        'night'  => ['values' => ['color' => '#e0b354', 'background_color' => '#1a2436', 'text_color' => '#eaeef5']],
        'line'   => ['values' => ['font' => 'site', 'corners' => 'square', 'button_shape' => 'square']],
    ];

    /** What a look may set: its name, texts and hidden fields belong to the owner of the site. */
    private const NOT_OF_A_LOOK = ['look', 'hide', 'title', 'label_service', 'label_category', 'label_employee', 'label_location', 'label_date', 'button_text'];

    /** A name that could be of a look, also of a plugin that is switched off now. */
    public static function isName(string $name): bool
    {
        return strlen($name) <= 60 && AddonHook::isName($name);
    }

    /** @return array<string, array{label: string, values: array<string, mixed>, style: string, version: string, retired: bool}> */
    public static function all(): array
    {
        $labels = [
            'clean'  => __('Clean', 'minpin'),
            'ticket' => __('Ticket', 'minpin'),
            'soft'   => __('Soft', 'minpin'),
            'night'  => __('Night', 'minpin'),
            'line'   => __('Lines, like the website', 'minpin'),
        ];
        $looks = [];
        foreach (self::OWN as $name => $look) {
            $looks[$name] = self::entry($labels[$name], $look);
        }
        foreach (AddonHook::read('minpin_form_looks') ?? [] as $name => $look) {
            $label = is_array($look) && is_string($look['label'] ?? null) ? trim(wp_strip_all_tags($look['label'])) : '';
            // The looks of the plugin cannot be replaced: sites rely on them.
            if ($label === '' || !self::isName((string) $name) || isset($looks[$name])) {
                Log::error("MinPin: minpin_form_looks has an entry that cannot be used: '{$name}'.");
                continue;
            }
            $looks[(string) $name] = self::entry($label, $look);
        }

        return $looks;
    }

    /** @return array<string, mixed> settings the look starts from; none for a look that is not here now */
    public static function values(string $name): array
    {
        return self::find($name)['values'] ?? [];
    }

    /** @return array{label: string, values: array<string, mixed>, style: string, version: string, retired: bool}|null */
    public static function find(string $name): ?array
    {
        // Most forms have one of ours: the filter need not run for them.
        return $name === '' ? null : (isset(self::OWN[$name]) ? self::entry('', self::OWN[$name]) : self::all()[$name] ?? null);
    }

    /**
     * The style sheets of looks from other plugins, by the name of the look. They come after that of the form.
     *
     * @return list<string> handles
     */
    public static function registerStyles(): array
    {
        $handles = [];
        foreach (self::all() as $name => $look) {
            if ($look['style'] !== '') {
                $handles[] = $handle = self::handle($name);
                wp_register_style($handle, $look['style'], ['minpin-appointment-form'], $look['version'] !== '' ? $look['version'] : null);
            }
        }

        return $handles;
    }

    public static function handle(string $name): string
    {
        return 'minpin-form-look-' . $name;
    }

    /**
     * @param array<string, mixed> $look
     * @return array{label: string, values: array<string, mixed>, style: string, version: string, retired: bool}
     */
    private static function entry(string $label, array $look): array
    {
        $text = static fn (string $key): string => is_scalar($look[$key] ?? null) ? (string) $look[$key] : '';

        return [
            'label'   => $label,
            'values'  => array_diff_key(is_array($look['values'] ?? null) ? $look['values'] : [], array_flip(self::NOT_OF_A_LOOK)),
            'style'   => $text('style'),
            'version' => $text('version'),
            'retired' => ($look['retired'] ?? false) === true,
        ];
    }
}
