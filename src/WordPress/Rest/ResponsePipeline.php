<?php

declare(strict_types=1);

namespace MinPin\WordPress\Rest;

use MinPin\Core\Security\FieldGateFilter;
use WP_REST_Request;

class ResponsePipeline
{
    public function __construct(
        private readonly FieldGateFilter $fieldGate,
        private readonly EmbedResolver $embedResolver,
        private readonly FieldsTrimmer $fieldsTrimmer,
    ) {
    }

    /**
     * @param array<int, array<string, mixed>> $items
     * @param array<string, mixed>             $schema   JSON-Schema fragment.
     * @return array<int, array<string, mixed>>
     */
    public function apply(array $items, array $schema, WP_REST_Request $request, PipelineContext $ctx): array
    {
        // 1. FieldGate
        foreach ($items as $i => $item) {
            $items[$i] = $this->fieldGate->filter($item, $schema, $ctx->capChecker);
        }

        // 2. Embed (only if requested AND per_page within cap)
        $embedRaw = $request->get_param('_embed');
        $embedRequested = $embedRaw !== null
            && $embedRaw !== false
            && $embedRaw !== '0'
            && strcasecmp((string) $embedRaw, 'false') !== 0;
        $perPage = (int) ($request->get_param('per_page') ?? 10);
        if ($embedRequested && $perPage <= 100 && $ctx->providers !== []) {
            $items = $this->embedResolver->resolve($items, $request, $ctx->providers);

            // Build rel → schema map from providers
            $embedSchemas = [];
            foreach ($ctx->providers as $provider) {
                $embedSchemas[$provider->relName()] = $provider->schema();
            }

            // Gate-filter each embedded object using its own provider's schema
            foreach ($items as $i => $item) {
                if (!isset($item['_embedded']) || !is_array($item['_embedded'])) {
                    continue;
                }
                foreach ($item['_embedded'] as $rel => $embeddedList) {
                    if (!isset($embedSchemas[$rel]) || !is_array($embeddedList)) {
                        continue;
                    }
                    foreach ($embeddedList as $j => $embedded) {
                        if (is_array($embedded)) {
                            $items[$i]['_embedded'][$rel][$j] = $this->fieldGate->filter(
                                $embedded,
                                $embedSchemas[$rel],
                                $ctx->capChecker
                            );
                        }
                    }
                }
            }
        }

        // 3. FieldsTrim
        $fieldsParam = $request->get_param('_fields');
        if (is_string($fieldsParam) && $fieldsParam !== '') {
            $paths = array_values(array_filter(array_map('trim', explode(',', $fieldsParam)), static fn($p) => $p !== ''));
            foreach ($items as $i => $item) {
                $items[$i] = $this->fieldsTrimmer->trim($item, $paths);
            }
        }

        return $items;
    }
}
