<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\FormFields;

use MinPin\Core\Addons\AddonHook;

/**
 * The customer's own details in the booking form. An add-on may rename, order, hide and require them
 * with the filter minpin_contact_fields, described in docs/addons/extension-points.md.
 */
final class ContactFields
{
    public const FILTER = 'minpin_contact_fields';

    private const NAMES = ['name', 'last_name', 'email', 'phone', 'notes'];

    /** Without these there is no booking: they are always asked. */
    private const NEEDED = ['name', 'email'];

    /** Whether the phone is required is a setting of MinPin itself, "Booking form". */
    private const PHONE_REQUIRED = 'minpin_phone_required';

    private const MAX_TEXT = 200;

    /** @return list<array{name: string, label: string, placeholder: string, required: bool}> what the form shows, in order; '' = its own text */
    public static function toArray(): array
    {
        $given = AddonHook::read(self::FILTER) ?? [];
        $names = array_values(array_unique([...array_intersect(array_keys($given), self::NAMES), ...self::NAMES]));

        $fields = [];
        foreach ($names as $name) {
            $entry    = is_array($given[$name] ?? null) ? $given[$name] : ['hidden' => $name === 'last_name'];
            $required = match (true) {
                in_array($name, self::NEEDED, true) => true,
                $name === 'phone'                   => (bool) get_option(self::PHONE_REQUIRED, false),
                default                             => (bool) ($entry['required'] ?? false),
            };
            if (!empty($entry['hidden']) && !in_array($name, self::NEEDED, true) && !($name === 'phone' && $required)) {
                continue;
            }
            $fields[] = [
                'name'        => $name,
                'label'       => self::text($entry['label'] ?? ''),
                'placeholder' => self::text($entry['placeholder'] ?? ''),
                'required'    => $required,
            ];
        }

        return $fields;
    }

    /**
     * Name, email and phone have checks of their own.
     *
     * @param array<string, mixed> $customer as sent
     * @return list<string> required fields without an answer
     */
    public static function missing(array $customer, ?string $notes): array
    {
        $answers = ['last_name' => $customer['last_name'] ?? '', 'notes' => $notes ?? ''];
        $missing = [];
        foreach (self::toArray() as $field) {
            $answer = $answers[$field['name']] ?? null;
            if ($field['required'] && $answer !== null && (!is_string($answer) || trim($answer) === '')) {
                $missing[] = $field['name'];
            }
        }

        return $missing;
    }

    public static function isAsked(string $name): bool
    {
        return in_array($name, array_column(self::toArray(), 'name'), true);
    }

    private static function text(mixed $text): string
    {
        return is_string($text) ? mb_substr(trim(wp_strip_all_tags($text)), 0, self::MAX_TEXT) : '';
    }
}
