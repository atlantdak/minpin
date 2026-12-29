<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Shared;

trait SoftStatusTrait
{
    /** @var string[] */
    private static array $validStatuses = ['draft', 'published', 'trashed'];

    /**
     * Normalize a raw status filter value into a list of valid enum members.
     *
     * @return string[]
     */
    protected function parseStatusFilter(mixed $raw): array
    {
        if ($raw === null || $raw === '' || $raw === []) {
            return [];
        }
        $candidates = is_array($raw)
            ? $raw
            : array_map('trim', explode(',', (string) $raw));
        $filtered = array_values(array_filter(
            $candidates,
            static fn($v) => is_string($v) && in_array($v, self::$validStatuses, true)
        ));
        return $filtered;
    }

    /**
     * Ensure callers who may not read unpublished rows only ever see `status=published` results.
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    protected function forcePublicStatus(array $filters, bool $mayReadUnpublished): array
    {
        if ($mayReadUnpublished) {
            return $filters;
        }
        $filters['status'] = ['published'];
        return $filters;
    }
}
