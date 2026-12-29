<?php

declare(strict_types=1);

namespace MinPin\Core\Customers;

interface CustomerHardDeleteServiceInterface
{
    public function precheck(int $customerId): HardDeleteDecision;

    /** @return list<string> add-ons that did not erase their data: with any of them nothing is deleted */
    public function execute(Customer $customer, int $actorId): array;
}
