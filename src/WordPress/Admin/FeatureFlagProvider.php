<?php
// src/WordPress/Admin/FeatureFlagProvider.php
declare(strict_types=1);

namespace MinPin\WordPress\Admin;

final class FeatureFlagProvider
{
    /** @var array<string, bool> */
    private readonly array $resolved;

    /**
     * @param array<string, bool> $defaults
     * @param callable(array<string,bool>):array<string,bool>|null $filter
     */
    public function __construct(array $defaults, ?callable $filter = null)
    {
        $filter ??= static fn(array $f): array => \apply_filters('minpin/admin/feature_flags', $f);
        $this->resolved = $filter($defaults);
    }

    /** @return array<string, bool> */
    public function all(): array
    {
        return $this->resolved;
    }

    public function isEnabled(string $flag): bool
    {
        return $this->resolved[$flag] ?? false;
    }
}
