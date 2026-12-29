<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Shared;

abstract class AbstractResourceSerializer
{
    /**
     * JSON-Schema fragment describing the resource.
     * Each property MAY declare `context: [view, edit, embed]`.
     *
     * @return array<string, mixed>
     */
    abstract public function schema(): array;

    /**
     * Serialize a single entity instance into an associative array ready for
     * the REST response. Implementations should call {@see stripByContext()}
     * as the last step to enforce per-context visibility.
     *
     * @return array<string, mixed>
     */
    abstract public function toArray(object $entity, string $context): array;

    /**
     * Remove properties whose schema `context` array does not include the
     * requested context. Properties missing from the schema are preserved.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function stripByContext(array $data, string $context): array
    {
        $props = $this->schema()['properties'] ?? [];
        foreach ($data as $key => $_) {
            $ctxList = $props[$key]['context'] ?? null;
            if (is_array($ctxList) && !in_array($context, $ctxList, true)) {
                unset($data[$key]);
            }
        }
        return $data;
    }
}
