<?php

declare(strict_types=1);

namespace MinPin\Core\Customers;

use MinPin\Core\ActivityLog\ActivityLogger;
use MinPin\Core\Contracts\DataStoreInterface;

final class CustomerHardDeleteService implements CustomerHardDeleteServiceInterface
{
    private const PAYMENTS_TABLE = 'minpin_payments';
    private const BOOKINGS_TABLE = 'minpin_bookings';
    private const PLACEHOLDER_CUSTOMER_ID = 0;

    private const RETAINED_PAYMENT_STATUSES = ['authorized', 'captured', 'completed'];
    private const ACTIVE_BOOKING_STATUSES   = ['pending', 'confirmed'];

    public function __construct(
        private readonly CustomerRepository $repo,
        private readonly DataStoreInterface $store,
        private readonly ActivityLogger $logger,
        private readonly CustomerDataParticipants $participants = new CustomerDataParticipants(),
    ) {
    }

    public function precheck(int $customerId): HardDeleteDecision
    {
        $activePayments = $this->store->count(self::PAYMENTS_TABLE, [
            'customer_id' => $customerId,
            'status__in'  => self::RETAINED_PAYMENT_STATUSES,
        ]);
        if ($activePayments === 0) {
            // A payment added by hand may have no customer of its own, only the booking.
            $bookings = array_column($this->store->query(self::BOOKINGS_TABLE, ['customer_id' => $customerId]), 'id');
            $activePayments = $bookings === [] ? 0 : $this->store->count(self::PAYMENTS_TABLE, [
                'module_type'       => 'appointment',
                'module_booking_id' => $bookings,
                'status__in'        => self::RETAINED_PAYMENT_STATUSES,
            ]);
        }
        if ($activePayments > 0) {
            return HardDeleteDecision::deny(
                'minpin_retention_required',
                __('Customer has payments subject to retention; hard delete blocked.', 'minpin'),
                409,
            );
        }

        $activeBookings = $this->store->count(self::BOOKINGS_TABLE, [
            'customer_id' => $customerId,
            'status__in'  => self::ACTIVE_BOOKING_STATUSES,
        ]);
        if ($activeBookings > 0) {
            return HardDeleteDecision::deny(
                'minpin_customer_has_bookings',
                __('Customer has active bookings; cancel or complete them before force deleting.', 'minpin'),
                409,
            );
        }

        return HardDeleteDecision::allow();
    }

    public function execute(Customer $customer, int $actorId): array
    {
        // Without the customer nobody could ask the add-on again.
        $failedAddons = $this->participants->erase($customer);
        if ($failedAddons !== []) {
            return $failedAddons;
        }

        CustomerEraseService::eraseStaffNotes($this->store, $customer->getId());
        // The bookings stay for the reports: without the customer and the contacts, as after an erase.
        $this->store->update(
            self::BOOKINGS_TABLE,
            ['customer_id' => self::PLACEHOLDER_CUSTOMER_ID] + CustomerEraseService::ERASED_BOOKING_CONTACTS,
            ['customer_id' => $customer->getId()],
        );

        $this->repo->delete($customer);

        $this->logger->log(
            entityType: 'customer',
            entityId: $customer->getId(),
            action: 'force_deleted',
            moduleType: 'appointment',
            actorType: 'user',
            actorId: $actorId,
            diff: ['hard_delete' => true],
        );

        return [];
    }
}
