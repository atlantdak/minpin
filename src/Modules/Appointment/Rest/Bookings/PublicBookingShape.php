<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Bookings;

use MinPin\Modules\Appointment\CustomerPages\DirectLink;
use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Entities\Reservation;
use MinPin\Modules\Appointment\Payments\BookingPayability;
use MinPin\WordPress\Emails\BookingEmails;

/**
 * The one public booking response shape. No booking id, no
 * reservation id, no customer_id, no customer contacts — only what an anonymous
 * caller who already knows the uid is entitled to see. Used by PublicBookingsController
 * on create; PublicUidController's own toPublicShape() is a separate, pre-existing
 * implementation for GET and is not touched by this class (tracked as a
 * follow-up to unify them — see plan §Out of scope).
 *
 * `payment.amount_due` is the sum to pay online of a booking just made: the
 * deposits, or the total when there are none.
 *
 * `received_url` is the "page after booking" of the settings, null without one. That page shows
 * the contacts of the customer and the number of the booking, so only whoever has just made the
 * booking gets the signed link: knowing the uid (PublicUidController) is not enough.
 */
final class PublicBookingShape
{
    /**
     * @return array<string, mixed>
     */
    public static function toArray(Booking $booking, string $currency): array
    {
        $reservations = array_map(
            static fn (Reservation $reservation): array => [
                'service_id'  => $reservation->getServiceId(),
                'employee_id' => $reservation->getEmployeeId(),
                'location_id' => $reservation->getLocationId(),
                'start_gmt'   => self::toGmtString($reservation->getStartGmt()),
                'end_gmt'     => self::toGmtString($reservation->getEndGmt()),
            ],
            $booking->getReservations(),
        );

        return [
            'uid'          => $booking->getUid(),
            'operation'    => self::operation($booking->getUid()),
            'status'       => $booking->getStatus()->value,
            'reservations' => array_values($reservations),
            'totals'       => [
                'subtotal' => $booking->getSubtotal()->getAmount(),
                'discount' => $booking->getDiscount()->getAmount(),
                'tax'      => $booking->getTax()->getAmount(),
                'total'    => $booking->getTotal()->getAmount(),
            ],
            'currency'     => $currency,
            'payment'      => [
                // Only a booking waiting for its online payment has a deadline.
                'required'   => $booking->isPending() && $booking->getPaymentDueGmt() !== null,
                'amount_due' => BookingPayability::required($booking)->getAmount(),
                'due_gmt'    => self::toGmtString($booking->getPaymentDueGmt()),
            ],
            'received_url' => self::receivedUrl($booking),
            'sends_email'  => BookingEmails::reachCustomer($booking),
        ];
    }

    /** The number of the booking for analytics: always the same, and it leads back to nothing. */
    public static function operation(string $uid): string
    {
        return substr(hash('sha256', 'minpin-operation|' . $uid), 0, 32);
    }

    private static function receivedUrl(Booking $booking): ?string
    {
        return (int) get_option('minpin_payment_success_page', 0) > 0
            ? DirectLink::url(DirectLink::RECEIVED_PAGE, (int) $booking->getId(), $booking->getUid())
            : null;
    }

    /**
     * Convert a stored datetime string to ISO-8601 with Z suffix.
     *
     * Input:  '2026-05-01 08:00:00' or null
     * Output: '2026-05-01T08:00:00Z' or null
     */
    private static function toGmtString(?string $gmtDatetime): ?string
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
}
