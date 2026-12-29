<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Import;

/** One customer's visit in another plugin. */
final class SourceBooking
{
    public function __construct(
        public readonly int $id,
        /** confirmed, pending, completed, no-show or cancelled; null: there is no visit to move. */
        public readonly ?string $status,
        public readonly int $customer = 0,
        public readonly int $service = 0,
        public readonly int $employee = 0,
        public readonly int $location = 0,
        /** UTC */
        public readonly string $start = '',
        /** UTC */
        public readonly string $end = '',
        public readonly int $people = 1,
        public readonly string $total = '0.00',
        /** What was received, refunds included. */
        public readonly string $paid = '0.00',
        public readonly string $refunded = '0.00',
        /** How it was paid, as the other plugin calls it. */
        public readonly string $paidWith = '',
        public readonly string $customerNotes = '',
        public readonly string $staffNotes = '',
        /** UTC */
        public readonly ?string $created = null,
    ) {
    }
}
