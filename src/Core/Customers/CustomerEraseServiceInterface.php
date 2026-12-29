<?php

declare(strict_types=1);

namespace MinPin\Core\Customers;

interface CustomerEraseServiceInterface
{
    public function erase(Customer $customer, int $actorId): CustomerEraseResult;

    /** @return list<string> add-ons that kept their data when the customer was erased last */
    public function failedAddons(int $customerId): array;
}
