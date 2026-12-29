<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Settings\Fields;

use MinPin\Modules\Appointment\Rest\Settings\OptionStoreInterface;
use MinPin\WordPress\Payments\StripeOptions;

/**
 * A payment key, encrypted in its option. A secret one is write-only: reading answers MASK
 * when a key is saved and '' when not. Sending the mask back changes nothing, '' deletes the key.
 */
final class EncryptedKeyStorage implements FieldStorage
{
    public const MASK = '••••••••';

    public function __construct(
        public readonly string $option,
        public readonly bool $secret,
    ) {
    }

    public function read(OptionStoreInterface $store, SettingField $field): mixed
    {
        $value = StripeOptions::decrypt($store->get($this->option, ''));

        return $this->secret && $value !== '' ? self::MASK : $value;
    }

    public function write(OptionStoreInterface $store, SettingField $field, #[\SensitiveParameter] mixed $value): void
    {
        $store->set($this->option, StripeOptions::encrypt((string) $value));
    }

    public function holds(OptionStoreInterface $store, #[\SensitiveParameter] string $value): bool
    {
        return hash_equals($value, StripeOptions::decrypt($store->get($this->option, '')));
    }
}
