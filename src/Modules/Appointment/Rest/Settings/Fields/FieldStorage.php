<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Settings\Fields;

use MinPin\Modules\Appointment\Rest\Settings\OptionStoreInterface;

/**
 * Where a setting field's value lives and how it is converted on the way in and out.
 */
interface FieldStorage
{
    /** Reads the value already converted to the field's REST type. */
    public function read(OptionStoreInterface $store, SettingField $field): mixed;

    /** Writes an already validated value. */
    public function write(OptionStoreInterface $store, SettingField $field, mixed $value): void;
}
