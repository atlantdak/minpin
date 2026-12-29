<?php

declare(strict_types=1);

namespace MinPin\Core\Security;

class FieldGateFilter
{
    /**
     * @param array<string, mixed>               $response
     * @param array{properties?: array<string, array<string, mixed>>} $schema   JSON-Schema fragment.
     * @param callable(string):bool              $capChecker
     * @return array<string, mixed>
     */
    public function filter(array $response, array $schema, callable $capChecker): array
    {
        $props = $schema['properties'] ?? [];
        if (!is_array($props)) {
            return $response;
        }

        foreach ($props as $propName => $propSchema) {
            if (!array_key_exists($propName, $response)) {
                continue;
            }
            if (isset($propSchema['required_cap']) && !$capChecker((string) $propSchema['required_cap'])) {
                unset($response[$propName]);
                continue;
            }

            $type = $propSchema['type'] ?? null;
            if ($type === 'object' && is_array($response[$propName])) {
                $response[$propName] = $this->filter($response[$propName], $propSchema, $capChecker);
            } elseif ($type === 'array' && isset($propSchema['items']) && is_array($response[$propName])) {
                $itemSchema = $propSchema['items'];
                $response[$propName] = array_map(
                    fn($item) => is_array($item) ? $this->filter($item, $itemSchema, $capChecker) : $item,
                    $response[$propName]
                );
            }
        }

        return $response;
    }
}
