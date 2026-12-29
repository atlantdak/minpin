<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Import;

final class SourceCustomer
{
    public function __construct(
        public readonly int $id,
        public readonly string $firstName,
        public readonly string $lastName,
        public readonly string $email,
        public readonly string $phone,
        public readonly string $notes = '',
        /** UTC */
        public readonly ?string $created = null,
    ) {
    }
}
