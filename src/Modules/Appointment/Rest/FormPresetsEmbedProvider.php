<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest;

use MinPin\WordPress\Rest\EmbedProvider;
use WP_REST_Request;

/**
 * Placeholder embed provider for form_presets.
 * Form presets have no relational embeds at this time.
 */
class FormPresetsEmbedProvider implements EmbedProvider
{
    public function relName(): string
    {
        return '';
    }

    public function idExtractor(array $item): ?int
    {
        return null;
    }

    public function fetchBatch(array $ids, WP_REST_Request $request): array
    {
        return [];
    }

    public function schema(): array
    {
        return [];
    }
}
