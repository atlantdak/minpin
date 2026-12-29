<?php

declare(strict_types=1);

namespace MinPin\Core\Customers;

interface CustomerExportServiceInterface
{
    /** @return array<string, mixed> */
    public function export(Customer $customer): array;
}
