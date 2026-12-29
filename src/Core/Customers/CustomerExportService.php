<?php

declare(strict_types=1);

namespace MinPin\Core\Customers;

use MinPin\Core\ActivityLog\AuditFields;
use MinPin\Core\Contracts\DataStoreInterface;

final class CustomerExportService implements CustomerExportServiceInterface
{
    // Whitelist of safe payment fields in the GDPR export. Uses the REAL column
    // names from PaymentsTableSchema (module_booking_id, paid_at) — NOT the
    // spec's aspirational booking_id/date_paid_gmt.
    private const PAYMENT_SAFE_FIELDS = ['status', 'amount', 'paid_at', 'id', 'module_booking_id'];

    public function __construct(
        private readonly DataStoreInterface $store,
        private readonly CustomerDataParticipants $participants = new CustomerDataParticipants(),
    ) {
    }

    /** @return array<string, mixed> */
    public function export(Customer $customer): array
    {
        $customerId = $customer->getId();

        $bookings = $this->store->query('minpin_bookings', [
            'customer_id' => $customerId,
            'orderby' => 'id desc',
            'limit' => 10000,
        ]);

        // A copy of the first visit's time, kept for sorting.
        $bookings = array_map(static fn (array $row): array => array_diff_key($row, ['first_visit_gmt' => true]), $bookings);

        $bookingIds = array_column($bookings, 'id');
        // What staff wrote for itself is not for the customer.
        $bookings = array_map(static fn (array $row): array => array_diff_key(
            $row,
            ['internal_notes' => true] + (($row['cancelled_by'] ?? '') === 'staff' && empty($row['cancel_customer_shown'])
                ? ['cancel_reason' => true, 'cancel_note' => true]
                : []),
        ), $bookings);

        // Use plain array-IN (existing WpDataStore behavior — `col => [ids...]` → IN(...)).
        $reservations = $bookingIds
            ? $this->store->query('minpin_reservations', [
                'booking_id' => $bookingIds,
                'orderby' => 'id desc',
                'limit' => 10000,
            ])
            : [];

        // Payments are linked to bookings via the generic module dispatch
        // columns (module_type='appointment' + module_booking_id=bookingId),
        // NOT a direct booking_id column.
        $rawPayments = $bookingIds
            ? $this->store->query('minpin_payments', [
                'module_type'       => 'appointment',
                'module_booking_id' => $bookingIds,
                'orderby' => 'id desc',
                'limit' => 10000,
            ])
            : [];

        $payments = array_map(
            function (array $p): array {
                // Build in whitelist order, skipping missing keys.
                $out = [];
                foreach (self::PAYMENT_SAFE_FIELDS as $field) {
                    if (array_key_exists($field, $p)) {
                        $out[$field] = $p[$field];
                    }
                }
                return $out;
            },
            $rawPayments,
        );

        $activity = $this->store->query('minpin_activity_log', [
            'entity_type' => 'customer',
            'entity_id' => $customerId,
            // Staff edits recorded for the site administrator are not the customer's data.
            'module_type__not_in' => [AuditFields::MODULE],
            'orderby' => 'id desc',
            'limit' => 10000,
        ]);

        // Spec §3.3 coupons_used — derived from booking coupon_code field.
        $couponsUsed = array_values(array_unique(array_filter(array_map(
            static fn(array $b) => $b['coupon_code'] ?? null,
            $bookings,
        ))));

        return [
            'customer'     => [
                'id'         => $customer->getId(),
                'first_name' => $customer->getFirstName(),
                'last_name'  => $customer->getLastName(),
                'email'      => $customer->getEmail(),
                'phone'      => $customer->getPhone(),
                'phone_e164' => $customer->getPhoneE164(),
                'notes'      => $customer->getNotes(),
                'wp_user_id' => $customer->getWpUserId(),
                'is_erased'  => $customer->isErased(),
                'date_created_gmt'  => $customer->getDateCreatedGmt(),
                'date_modified_gmt' => $customer->getDateModifiedGmt(),
            ],
            'bookings'     => $bookings,
            'reservations' => $reservations,
            'payments'     => $payments,
            'coupons_used' => $couponsUsed,
            'activity_log' => $activity,
            // An object even without add-ons: json_encode() writes [] for an empty array.
            'addons'       => (object) $this->participants->export($customer),
            'exported_at_gmt' => gmdate('c'),
        ];
    }
}
