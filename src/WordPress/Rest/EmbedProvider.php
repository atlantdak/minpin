<?php

declare(strict_types=1);

namespace MinPin\WordPress\Rest;

use WP_REST_Request;

interface EmbedProvider
{
    public function relName(): string;

    /**
     * @param array<string, mixed> $item
     */
    public function idExtractor(array $item): ?int;

    /**
     * @param int[] $ids
     * @return array<int, array<string, mixed>>  Keyed by id.
     */
    public function fetchBatch(array $ids, WP_REST_Request $request): array;

    /**
     * JSON-schema fragment describing the shape of fetched items. Used by
     * ResponsePipeline to gate PII fields on embedded objects.
     *
     * @return array<string, mixed>
     */
    public function schema(): array;
}
