<?php

declare(strict_types=1);

namespace MinPin\Core\Contracts;

/** A gateway whose button in the booking form needs data before the payment starts. */
interface GivesFormData
{
    /** @return array<string, string|bool> printed on a public page: no secrets */
    public function formData(): array;
}
