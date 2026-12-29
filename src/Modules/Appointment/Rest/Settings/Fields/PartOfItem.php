<?php

declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.

namespace MinPin\Modules\Appointment\Rest\Settings\Fields;

use MinPin\Modules\Appointment\Rest\Settings\OptionStoreInterface;

/** The storage of a field inside an entry of a list: it is kept with the whole list. */
final class PartOfItem implements FieldStorage
{
    public function read(OptionStoreInterface $store, SettingField $field): mixed
    {
        return $field->default;
    }

    public function write(OptionStoreInterface $store, SettingField $field, mixed $value): void
    {
        throw new \LogicException("\"{$field->key}\" is saved with its list.");
    }
}
