<?php

declare(strict_types=1);

namespace MinPin\WordPress\Rest;

use WP_REST_Request;

class EmbedResolver
{
    /**
     * @param array<int, array<string, mixed>> $items
     * @param EmbedProvider[]                  $providers
     * @return array<int, array<string, mixed>>
     */
    public function resolve(array $items, WP_REST_Request $request, array $providers): array
    {
        if ($items === [] || $providers === []) {
            return $items;
        }

        foreach ($providers as $provider) {
            $ids = [];
            foreach ($items as $item) {
                $id = $provider->idExtractor($item);
                if ($id !== null) {
                    $ids[$id] = true;
                }
            }
            if ($ids === []) {
                continue;
            }
            $fetched = $provider->fetchBatch(array_keys($ids), $request);

            foreach ($items as $i => $item) {
                $id = $provider->idExtractor($item);
                if ($id === null || !isset($fetched[$id])) {
                    continue;
                }
                $items[$i]['_embedded'][$provider->relName()] = [$fetched[$id]];
            }
        }

        return $items;
    }
}
