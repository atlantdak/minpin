<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest;

use MinPin\WordPress\Rest\EmbedProvider;
use WP_REST_Request;

/**
 * Minimal stub for 5b-3a — resolves to empty lists. Full embed logic
 * (recent_bookings, payment_methods) lands in Plan B-2 once bookings
 * and payments are exposed via API.
 */
class CustomersEmbedProvider implements EmbedProvider
{
    public function relName(): string
    {
        return 'recent_bookings';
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
        // Stub — returns empty array for all ids. Full implementation in Plan B-2.
        return [];
    }
}
