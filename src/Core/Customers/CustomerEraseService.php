<?php

declare(strict_types=1);

namespace MinPin\Core\Customers;

use MinPin\Core\ActivityLog\ActivityLogger;
use MinPin\Core\Contracts\DataStoreInterface;

final class CustomerEraseService implements CustomerEraseServiceInterface
{
    /** What a booking keeps instead of the contacts of a customer who is gone. The columns are NOT NULL. */
    public const ERASED_BOOKING_CONTACTS = [
        'customer_name'  => 'Erased Customer',
        'customer_email' => '',
        'customer_phone' => '',
        'customer_notes' => '',
        'internal_notes' => '',
        'cancel_note'    => '',
    ];

    private const BOOKINGS_TABLE = 'minpin_bookings';

    public function __construct(
        private readonly CustomerRepository $repo,
        private readonly DataStoreInterface $store,
        private readonly ActivityLogger $logger,
        private readonly CustomerDataParticipants $participants = new CustomerDataParticipants(),
    ) {
    }

    /** The erased name is saved in English whatever the language is; this is how people see it. */
    public static function shownName(string $name): string
    {
        return $name === self::ERASED_BOOKING_CONTACTS['customer_name'] ? __('Erased customer', 'minpin') : $name;
    }

    public function erase(Customer $customer, int $actorId): CustomerEraseResult
    {
        // First, while the contacts are there. Also for an erased customer: an add-on may have failed then.
        $failedAddons = $this->participants->erase($customer);

        self::eraseStaffNotes($this->store, $customer->getId());
        // Before the profile, and every time: a repeat after a failure half-way has to finish the job.
        $this->store->update(
            self::BOOKINGS_TABLE,
            self::ERASED_BOOKING_CONTACTS,
            ['customer_id' => $customer->getId()],
        );

        if ($customer->isErased()) {
            // The latest record says what is still not erased: see failedAddons().
            $this->log($customer, $actorId, $failedAddons);

            return new CustomerEraseResult($customer->getId(), true, null, gmdate('c'), $failedAddons);
        }

        $previous = [
            'first_name'    => $customer->getFirstName(),
            'last_name'     => $customer->getLastName(),
            'email'         => $customer->getEmail(),
            'phone'         => $customer->getPhone(),
            'phone_e164'    => $customer->getPhoneE164(),
            'identity_hash' => $customer->getIdentityHash(),
            'notes'         => $customer->getNotes(),
            'wp_user_id'    => $customer->getWpUserId(),
        ];

        $customer->setFirstName('Erased');
        $customer->setLastName('Customer');
        $customer->setEmail(null);
        $customer->setPhone(null);
        $customer->setPhoneE164(null);
        $customer->setIdentityHash(null); // spec §3.3: identity_hash must be cleared on erase
        $customer->setNotes(null);
        $customer->setWpUserId(null); // the account would still name the person
        $customer->setIsErased(true);
        $this->repo->save($customer);

        // Payment rows NOT touched (tax retention, spec §11).

        $this->log(
            $customer,
            $actorId,
            $failedAddons,
            array_keys(array_filter($previous, static fn (mixed $v): bool => $v !== null && $v !== '')),
        );

        return new CustomerEraseResult($customer->getId(), true, $previous, gmdate('c'), $failedAddons);
    }

    /** Notes in the history of the customer's bookings may name the person: the rows stay, without the text. */
    public static function eraseStaffNotes(DataStoreInterface $store, int $customerId): void
    {
        $bookingIds = array_column($store->query(self::BOOKINGS_TABLE, ['customer_id' => $customerId, 'limit' => 10000]), 'id');
        foreach ($bookingIds as $bookingId) {
            $store->update('minpin_activity_log', ['description' => ''], [
                'entity_type' => 'booking',
                'entity_id'   => $bookingId,
                'action'      => ActivityLogger::STAFF_NOTE,
            ]);
        }
    }

    public function failedAddons(int $customerId): array
    {
        $rows   = $this->store->query('minpin_activity_log', [
            'entity_type' => 'customer',
            'entity_id'   => $customerId,
            'action'      => 'erased',
            'orderby'     => 'id desc',
            'limit'       => 1,
        ]);
        $values = json_decode((string) ($rows[0]['new_values'] ?? ''), true);

        return array_values(array_map('strval', (array) ($values['failed_addons'] ?? [])));
    }

    /**
     * @param list<string> $failedAddons
     * @param list<string> $erasedFields only their names: the log must not keep what was erased
     */
    private function log(Customer $customer, int $actorId, array $failedAddons, array $erasedFields = []): void
    {
        $this->logger->log(
            entityType: 'customer',
            entityId: $customer->getId(),
            action: 'erased',
            newValues: ['pseudonymized' => true] + ($failedAddons === [] ? [] : ['failed_addons' => $failedAddons]),
            moduleType: 'appointment',
            actorType: 'user',
            actorId: $actorId,
            diff: array_fill_keys($erasedFields, []),
        );
    }
}
