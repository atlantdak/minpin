<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Settings\Fields;

use MinPin\Modules\Appointment\Rest\Settings\OptionStoreInterface;
use MinPin\WordPress\Emails\Design\EmailDesignOption;

/** A color of emails: an option of its own, but part of the email design, which is saved together with it. */
final class EmailLookStorage implements FieldStorage
{
    private readonly OptionFieldStorage $storage;

    public function __construct(string $option)
    {
        $this->storage = new OptionFieldStorage($option);
    }

    public function read(OptionStoreInterface $store, SettingField $field): mixed
    {
        return $this->storage->read($store, $field);
    }

    public function write(OptionStoreInterface $store, SettingField $field, mixed $value): void
    {
        (new EmailDesignOption($store->get(...), $store->set(...)))->keep();

        $this->storage->write($store, $field, $value);
    }
}
