<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Settings\Fields;

use MinPin\Modules\Appointment\Rest\Settings\OptionStoreInterface;
use MinPin\WordPress\Emails\Design\EmailDesignOption;

/**
 * One design_* key inside the minpin_email_design option. The first write saves
 * the whole design as emails have it, with this key changed.
 */
final class DesignKeyStorage implements FieldStorage
{
    public function read(OptionStoreInterface $store, SettingField $field): mixed
    {
        $value = $this->option($store)->get()[$field->key];

        // '' is "the standard words": they are not saved, so emails keep translating them.
        return $value === '' ? $field->default : $value;
    }

    public function write(OptionStoreInterface $store, SettingField $field, mixed $value): void
    {
        $option = $this->option($store);
        $option->set(array_merge(
            $option->get(),
            [$field->key => $field->type === 'text' && $value === $field->default ? '' : $value],
        ));
    }

    private function option(OptionStoreInterface $store): EmailDesignOption
    {
        return new EmailDesignOption($store->get(...), $store->set(...));
    }
}
