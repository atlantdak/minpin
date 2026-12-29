<?php

declare(strict_types=1);

namespace MinPin\WordPress\Rest;

use DateTimeImmutable;

final class CollectionQuery
{
    public function __construct(
        public readonly int $page,
        public readonly int $perPage,
        /** @var int[] */
        public readonly array $include,
        /** @var int[] */
        public readonly array $exclude,
        public readonly string $orderby,
        public readonly string $order,
        public readonly ?string $search,
        public readonly ?DateTimeImmutable $after,
        public readonly ?DateTimeImmutable $before,
        /** @var array<string, mixed> */
        public readonly array $filters,
    ) {
    }
}
