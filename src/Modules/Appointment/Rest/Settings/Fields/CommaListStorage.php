<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Settings\Fields;

use MinPin\Modules\Appointment\Rest\Settings\OptionStoreInterface;

/**
 * A list kept in one option as "a, b, c", e.g. email recipients.
 */
final class CommaListStorage implements FieldStorage
{
    public function __construct(public readonly string $option)
    {
    }

    public function read(OptionStoreInterface $store, SettingField $field): mixed
    {
        $raw = $store->get($this->option, '');
        if (!is_string($raw)) {
            return [];
        }

        return array_values(array_filter(
            array_map('trim', explode(',', $raw)),
            static fn (string $item): bool => $item !== '',
        ));
    }

    public function write(OptionStoreInterface $store, SettingField $field, mixed $value): void
    {
        $value = implode(', ', (array) $value);
        $store->set($this->option, $value);
    }
}
