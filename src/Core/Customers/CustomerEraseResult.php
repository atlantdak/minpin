<?php

declare(strict_types=1);

namespace MinPin\Core\Customers;

final class CustomerEraseResult
{
    /**
     * @param array<string, mixed>|null $previous
     * @param list<string> $failedAddons add-ons whose data of the customer is still there
     */
    public function __construct(
        public readonly int $id,
        public readonly bool $isErased,
        public readonly ?array $previous,
        public readonly string $erasedAtGmt,
        public readonly array $failedAddons = [],
    ) {
    }
}
