<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Settings\Fields;

use MinPin\Modules\Appointment\Rest\Settings\OptionStoreInterface;

/**
 * A field stored in one WordPress option under its real name.
 */
final class OptionFieldStorage implements FieldStorage
{
    public function __construct(public readonly string $option)
    {
    }

    public function read(OptionStoreInterface $store, SettingField $field): mixed
    {
        $raw = $store->get($this->option, $field->default);

        switch ($field->type) {
            case 'toggle':
                // Checkboxes are stored as int 0/1; '0' is false too.
                return (bool) $raw;

            case 'number':
            case 'image':
                return is_scalar($raw) ? (int) $raw : (int) $field->default;

            case 'items':
                return is_array($raw) ? array_values(array_filter($raw, 'is_array')) : [];

            case 'list':
            case 'checklist':
                if (!is_array($raw)) {
                    return [];
                }
                return array_values(array_map(
                    'strval',
                    array_filter($raw, 'is_scalar'),
                ));
        }

        $value = is_scalar($raw) ? (string) $raw : (string) $field->default;

        // Read what the runtime actually applies: it turns an unknown value
        // into the default (SettingsAdapter maps a bad confirmation_mode to auto).
        if (
            in_array($field->type, ['radio', 'select'], true)
            && !$field->allowCustom
            && !in_array($value, $field->optionValues(), true)
        ) {
            return $field->default;
        }

        return $value;
    }

    public function write(OptionStoreInterface $store, SettingField $field, mixed $value): void
    {
        if ($field->type === 'toggle') {
            $value = $value ? 1 : 0;
        }

        $store->set($this->option, $value);
    }
}
