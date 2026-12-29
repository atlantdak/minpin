<?php
// src/WordPress/Admin/RouteRegistry.php
declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.

namespace MinPin\WordPress\Admin;

use MinPin\Core\Contracts\AdminContributorInterface;

final class RouteRegistry
{
    /** @param array<string, array<string, mixed>> $entries */
    private function __construct(private readonly array $entries) {}

    /**
     * Aggregate all routes from a list of contributors.
     * Throws on duplicate module ids.
     */
    public static function fromContributors(array $contributors): self
    {
        $entries = [];
        foreach ($contributors as $contributor) {
            if (!$contributor instanceof AdminContributorInterface) {
                continue;
            }
            foreach ($contributor->contributeRoutes() as $moduleId => $entry) {
                if (isset($entries[$moduleId])) {
                    throw new \LogicException(
                        "Duplicate module id '{$moduleId}' from " . get_class($contributor)
                    );
                }
                $entries[$moduleId] = $entry;
            }
        }
        return new self($entries);
    }

    /** @return array<string, array<string, mixed>> */
    public function all(): array
    {
        return $this->entries;
    }

    public function get(string $moduleId): ?array
    {
        return $this->entries[$moduleId] ?? null;
    }

    /**
     * Resolve alias or canonical slug to a module id.
     * Returns null if the slug matches neither.
     */
    public function resolveAlias(string $slug): ?string
    {
        if (isset($this->entries[$slug])) {
            return $slug;
        }
        foreach ($this->entries as $moduleId => $entry) {
            if (in_array($slug, $entry['route']['aliases'] ?? [], true)) {
                return $moduleId;
            }
        }
        return null;
    }

    /** @return array<string, array<string, mixed>> Public-safe snapshot for boot payload */
    public function toArray(): array
    {
        return $this->entries;
    }
}
