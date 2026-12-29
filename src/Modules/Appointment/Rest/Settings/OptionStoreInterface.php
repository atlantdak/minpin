<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Settings;

interface OptionStoreInterface
{
    public function get(string $key, mixed $default = null): mixed;
    public function set(string $key, mixed $value): void;
    public function delete(string $key): void;
}
