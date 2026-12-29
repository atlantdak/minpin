<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Bookings;

use MinPin\Core\Customers\CustomerEraseService;
use MinPin\Core\Payments\PaymentAggregationService;
use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Entities\Reservation;
use MinPin\Modules\Appointment\Rest\Reservations\ReservationSerializer;
use MinPin\Modules\Appointment\Rest\Shared\AbstractResourceSerializer;
use MinPin\Modules\Appointment\Scope\UnscopedSurfaceGate;
use MinPin\Modules\Appointment\Support\ReservationLabelSet;
use MinPin\WordPress\Rest\CapChecker;

/**
 * Serializer for the Booking aggregate resource — API shape (master spec §3.1).
 *
 * Constructor dependencies:
 *   - ReservationSerializer  — shared serializer; reservations[] are byte-identical
 *     to the output of a standalone GET /reservations/{id} response (parity test
 *     in ReservationSerializerParityTest verifies this contract).
 *   - PaymentAggregationService — batch-friendly service for payment_status computation.
 *     For single-booking serialization, aggregate($id) is called directly.
 *     For list serialization, the controller pre-batches via aggregateMany().
 *
 * ## Context visibility
 *   view  — all standard fields; customer.email/phone present (gated via FieldGateFilter
 *           in the response pipeline — not stripped here)
 *   edit  — view + customer_notes + internal_notes
 *   embed — minimal: id, uid, status, customer_id (reserved; not used as embed target yet)
 *
 * ## Money fields
 *   All monetary amounts are decimal strings (e.g. "110.00"), never floats.
 *   Source: entity M2 new-shape getters (getSubtotal/getDiscount/getTax/getTotal).
 *
 * ## Dates
 *   date_created / date_modified — site-timezone with explicit UTC offset.
 *   date_created_gmt / date_modified_gmt — ISO-8601 with Z suffix.
 *   Both are derived from entity stored strings via toLocalDateString() /
 *   toGmtString() helpers (no live timezone database lookup required for read).
 *
 * @see /wp-content/plugins/minpin/docs/superpowers/plans/2026-04-18-phase-5b3a-3-booking-core.md §Task 22
 * @see /wp-content/plugins/minpin/docs/superpowers/specs/2026-04-16-phase-5b3a-wc-style-api-design.md §3.1
 * @see /wp-content/plugins/minpin/docs/superpowers/specs/2026-04-18-m3-implementation-notes.md §3.5
 */
class BookingsSerializer extends AbstractResourceSerializer
{
    private readonly UnscopedSurfaceGate $surfaceGate;

    /**
     * @param UnscopedSurfaceGate|null $surfaceGate defaults to the current user's capabilities, so
     *        no wiring can switch the scoped-viewer rule off
     */
    public function __construct(
        private readonly ReservationSerializer $reservationSerializer,
        private readonly PaymentAggregationService $agg,
        ?UnscopedSurfaceGate $surfaceGate = null,
    ) {
        $this->surfaceGate = $surfaceGate ?? new UnscopedSurfaceGate(new CapChecker());
    }

    public function schema(): array
    {
        return [
            '$schema' => 'http://json-schema.org/draft-04/schema#',
            'title'   => 'booking',
            'type'    => 'object',
            'properties' => [
                'id'               => ['type' => 'integer', 'context' => ['view', 'edit', 'embed']],
                'uid'              => ['type' => 'string', 'context' => ['view', 'edit', 'embed']],
                'status'           => ['type' => 'string', 'context' => ['view', 'edit', 'embed']],
                'customer_id'      => ['type' => ['integer', 'null'], 'context' => ['view', 'edit', 'embed']],
                'customer'         => [
                    'type'    => 'object',
                    'context' => ['view', 'edit'],
                    'properties' => [
                        'id'    => ['type' => ['integer', 'null']],
                        'name'  => ['type' => 'string'],
                        'email' => ['type' => ['string', 'null'], 'required_cap' => 'minpin_read_customers_pii'],
                        'phone' => ['type' => ['string', 'null'], 'required_cap' => 'minpin_read_customers_pii'],
                    ],
                ],
                'reservations'     => ['type' => 'array', 'context' => ['view', 'edit']],
                'totals'           => ['type' => 'object', 'context' => ['view', 'edit']],
                'currency'         => ['type' => 'string', 'context' => ['view', 'edit']],
                'coupon_id'        => ['type' => ['integer', 'null'], 'context' => ['view', 'edit']],
                'coupon_code'      => ['type' => ['string', 'null'], 'context' => ['view', 'edit']],
                'payment_status'   => ['type' => 'string', 'context' => ['view', 'edit']],
                'date_created'     => ['type' => ['string', 'null'], 'format' => 'date-time', 'context' => ['view', 'edit']],
                'date_created_gmt' => ['type' => ['string', 'null'], 'format' => 'date-time', 'context' => ['view', 'edit']],
                'date_modified'    => ['type' => ['string', 'null'], 'format' => 'date-time', 'context' => ['view', 'edit']],
                'date_modified_gmt'=> ['type' => ['string', 'null'], 'format' => 'date-time', 'context' => ['view', 'edit']],
                // When the customer accepted the terms page; null when they were not asked.
                'terms_accepted_gmt'=> ['type' => ['string', 'null'], 'format' => 'date-time', 'context' => ['view', 'edit']],
                // null: unknown, the booking was made before this was recorded.
                'origin'           => ['type' => ['string', 'null'], 'context' => ['view', 'edit']],
                // From add-ons, may be answers of the customer. Only GET /bookings/{id} has them.
                'addon_details'    => ['type' => 'array', 'context' => ['view', 'edit'], 'required_cap' => 'minpin_read_customers_pii'],
                // What add-ons can do with the booking. Only GET /bookings/{id} has them.
                'addon_actions'    => ['type' => 'array', 'context' => ['view', 'edit']],
                // edit-only fields
                'created_by'       => ['type' => ['string', 'null'], 'context' => ['edit'], 'description' => 'Name of the user who added the booking.'],
                'date_cancelled_gmt' => ['type' => ['string', 'null'], 'format' => 'date-time', 'context' => ['edit']],
                // Who and why; null when the booking is not cancelled or this was not recorded.
                'cancellation'     => ['type' => ['object', 'null'], 'context' => ['edit']],
                'customer_notes'   => ['type' => ['string', 'null'], 'context' => ['edit']],
                'internal_notes'   => ['type' => ['string', 'null'], 'context' => ['edit'], 'description' => 'For staff only, never shown to the customer.'],
            ],
        ];
    }

    /**
     * Serialize a single Booking into an associative array.
     *
     * When serializing a list of bookings, prefer pre-fetching payment aggregates
     * via aggregateMany() and passing individual aggregates via the $paymentStatus
     * override parameter (used by BookingsController to avoid N+1).
     *
     * @param object $entity                A Booking instance.
     * @param string $context               'view' | 'edit' | 'embed'
     * @param string|null $paymentStatusOverride  Pre-computed payment status string (for list paths).
     * @param ReservationLabelSet|null $labels  Optional resolved id→label maps,
     *                                          threaded into each nested reservation so they
     *                                          carry service_name/employee_name/location_name.
     */
    public function toArray(
        object $entity,
        string $context,
        ?string $paymentStatusOverride = null,
        ?ReservationLabelSet $labels = null,
    ): array {
        /** @var Booking $entity */

        // Payment status — use override if provided (list N+1 avoidance path), else call agg.
        $paymentStatus = $paymentStatusOverride;
        if ($paymentStatus === null) {
            $id = $entity->getId();
            if ($id !== null) {
                $aggregate     = $this->agg->aggregate($id);
                $paymentStatus = $aggregate->status;
            } else {
                $paymentStatus = 'unpaid';
            }
        }

        // Reservations — serialized via shared ReservationSerializer.
        $reservations = array_map(
            fn (Reservation $r) => $this->reservationSerializer->toArray($r, $context, null, $labels, $entity->getCurrency()),
            $entity->getReservations(),
        );

        // The customer profile is a site-wide surface. A scoped writer
        // links a profile by typing its contact, so its id would let them test which contact
        // belongs to which named booking. A scoped viewer gets the booking's snapshot only.
        $profileId = $this->surfaceGate->isScopedUser() ? null : ($entity->getCustomerId() ?: null); // 0: deleted

        $data = [
            'id'               => $entity->getId(),
            'uid'              => $entity->getUid(),
            'status'           => $entity->getStatus()->value,
            'customer_id'      => $profileId,
            'customer'         => [
                'id'    => $profileId,
                'name'  => CustomerEraseService::shownName($entity->getCustomerName()),
                'email' => $entity->getCustomerEmail() !== '' ? $entity->getCustomerEmail() : null,
                'phone' => $entity->getCustomerPhone() !== '' ? $entity->getCustomerPhone() : null,
                // notes removed: not in spec §3.1 customer snapshot; customer_notes
                // is a booking-level field, not a nested customer field.
            ],
            'reservations'     => array_values($reservations),
            'totals'           => [
                'subtotal' => $entity->getSubtotal()->getAmount(),
                'discount' => $entity->getDiscount()->getAmount(),
                'tax'      => $entity->getTax()->getAmount(),
                'total'    => $entity->getTotal()->getAmount(),
            ],
            'currency'         => $entity->getCurrency(),
            'coupon_id'        => $entity->getCouponId(),
            'coupon_code'      => $entity->getCouponCode() !== '' ? $entity->getCouponCode() : null,
            'payment_status'   => $paymentStatus,
            'date_created'     => $this->toLocalDateString($entity->getCreatedAt()),
            'date_created_gmt' => $this->toGmtString($entity->getDateCreatedGmt()),
            'date_modified'    => $this->toLocalDateString($entity->getUpdatedAt()),
            'date_modified_gmt'=> $this->toGmtString($entity->getDateModifiedGmt()),
            'terms_accepted_gmt' => $this->toGmtString((string) $entity->getTermsAcceptedGmt()),
            'origin'           => $entity->getOrigin()?->value,
            // edit-only
            'customer_notes'   => $entity->getCustomerNotes() !== '' ? $entity->getCustomerNotes() : null,
            'internal_notes'   => $entity->getInternalNotes() !== '' ? $entity->getInternalNotes() : null,
        ];

        // The names are read only where they are shown: a list does not have them.
        if ($context === 'edit') {
            $cancellation = $entity->getCancellation();
            $data += [
                'created_by'         => self::userName($entity->getCreatedBy()),
                'date_cancelled_gmt' => $this->toGmtString($entity->getDateCancelledGmt()),
                'cancellation'       => $cancellation === null ? null : [
                    'by'               => $cancellation->by->value,
                    'user_name'        => self::userName($cancellation->userId),
                    'reason'           => (string) $cancellation->reason?->value,
                    'note'             => $cancellation->note,
                    'show_to_customer' => $cancellation->isCustomerShown,
                ],
            ];
        }

        return $this->stripByContext($data, $context);
    }

    /** null: nobody, or the account is deleted. */
    private static function userName(?int $userId): ?string
    {
        $user = $userId !== null ? get_userdata($userId) : false;

        return $user !== false ? (string) $user->display_name : null;
    }

    /**
     * Convert a stored datetime string to ISO-8601 with Z suffix.
     *
     * Input:  '2026-04-16 12:00:00' or null
     * Output: '2026-04-16T12:00:00Z' or null
     */
    private function toGmtString(?string $gmtDatetime): ?string
    {
        if ($gmtDatetime === null || $gmtDatetime === '') {
            return null;
        }
        try {
            $dt = new \DateTimeImmutable($gmtDatetime, new \DateTimeZone('UTC'));
            return $dt->format('Y-m-d\TH:i:s\Z');
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Convert a stored datetime string to ISO-8601 with UTC offset.
     *
     * For the read path, we treat stored values as UTC and format with Z.
     * Site-timezone conversion with explicit offset (e.g. +02:00) is a
     * TODO — requires WP get_option('timezone_string') lookup.
     *
     * Input:  '2026-04-16 12:00:00' or null
     * Output: '2026-04-16T12:00:00Z' or null (UTC stand-in for M4)
     */
    private function toLocalDateString(?string $datetime): ?string
    {
        return $this->toGmtString($datetime);
    }
}
