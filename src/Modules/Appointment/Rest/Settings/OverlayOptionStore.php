<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Settings;

/**
 * Unsaved changes over another store: writes and deletes stay in memory.
 */
final class OverlayOptionStore implements OptionStoreInterface
{
    /** @var array<string, mixed> null → deleted */
    private array $changes = [];

    public function __construct(private readonly OptionStoreInterface $base)
    {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->changes)
            ? $this->changes[$key] ?? $default
            : $this->base->get($key, $default);
    }

    public function set(string $key, mixed $value): void
    {
        $this->changes[$key] = $value;
    }

    public function delete(string $key): void
    {
        $this->changes[$key] = null;
    }

    /** @return array<string, mixed> option name => new value, null for a deleted option */
    public function changes(): array
    {
        return $this->changes;
    }
}
