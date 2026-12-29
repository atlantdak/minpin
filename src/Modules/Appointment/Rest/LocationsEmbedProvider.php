<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest;

use MinPin\WordPress\Rest\EmbedProvider;
use WP_REST_Request;

/**
 * Minimal stub for 5b-3a — resolves to empty lists. Full embed logic
 * (linked services, employees) lands in a later plan once those resources
 * are fully wired.
 */
class LocationsEmbedProvider implements EmbedProvider
{
    public function __construct(
        private readonly string $rel,
    ) {
    }

    public function relName(): string
    {
        return $this->rel;
    }

    public function schema(): array
    {
        return ['type' => 'array', 'items' => ['type' => 'object']];
    }

    public function idExtractor(array $item): ?int
    {
        return isset($item['id']) ? (int) $item['id'] : null;
    }

    public function fetchBatch(array $ids, WP_REST_Request $request): array
    {
        // Stub — returns empty array for all ids. Full implementation in a later plan.
        return [];
    }
}
