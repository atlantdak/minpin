<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Settings\Fields;

use MinPin\Modules\Appointment\Rest\Settings\OptionStoreInterface;

/**
 * Subject, heading or text of an email, saved as plain text. An empty value means "the standard":
 * the option is deleted.
 */
final class EmailTextStorage implements FieldStorage
{
    public function __construct(private readonly string $option)
    {
    }

    public function read(OptionStoreInterface $store, SettingField $field): mixed
    {
        $text = $store->get($this->option);

        return is_string($text) ? $text : '';
    }

    public function write(OptionStoreInterface $store, SettingField $field, mixed $value): void
    {
        if ($value === '') {
            $store->delete($this->option);
        } else {
            $store->set($this->option, (string) $value);
        }
    }

    /**
     * The standard sent back word for word is no text of its own: it stays the standard, also when
     * the language of the site changes.
     */
    public static function normalize(SettingField $field, string $value): string
    {
        return $value === $field->fallback ? '' : $value;
    }
}
