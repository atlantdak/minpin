<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails;

use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Entities\Employee;
use MinPin\Modules\Appointment\Entities\Location;
use MinPin\Modules\Appointment\Entities\Reservation;
use MinPin\Modules\Appointment\Entities\Service;
use MinPin\Modules\Appointment\Enums\BookingStatus;

/**
 * An unsaved booking for email previews and test emails. Only the service,
 * employee and location are real: whoever edits emails may not be allowed to
 * see real bookings.
 */
final class SampleBooking
{
    private const ID = 1001;

    /** Minutes, on a site without services. */
    private const DURATION = 60;

    /** @var \Closure(): \DateTimeImmutable */
    private readonly \Closure $now;

    /**
     * @param \Closure(): ?Service  $firstService
     * @param \Closure(): ?Employee $firstEmployee
     * @param \Closure(): ?Location $firstLocation
     * @param \Closure(): string    $currency
     * @param (\Closure(): \DateTimeImmutable)|null $now in the time zone of the site; null → current_datetime()
     */
    public function __construct(
        private readonly \Closure $firstService,
        private readonly \Closure $firstEmployee,
        private readonly \Closure $firstLocation,
        private readonly \Closure $currency,
        ?\Closure $now = null,
    ) {
        $this->now = $now ?? static fn (): \DateTimeImmutable => current_datetime();
    }

    /** Names are looked up later, by the tags of the email. */
    public function build(): Booking
    {
        $service  = ($this->firstService)();
        $currency = ($this->currency)();
        $price    = (string) ($service?->getPrice()->getAmount() ?? '0');
        $now      = ($this->now)();
        $start    = $this->nextWorkingDay($now)->setTime(10, 0);
        $end      = $start->modify('+' . ($service?->getDuration() ?: self::DURATION) . ' minutes');

        $booking = Booking::fromRow([
            'id'               => self::ID,
            // No uid: a cancel link needs one, so none can be made for this booking.
            'uid'              => '',
            'status'           => BookingStatus::Confirmed->value,
            'customer_name'    => 'Alex Sample',
            'customer_email'   => 'alex.sample@example.com',
            'customer_phone'   => '+1 202 555 0147',
            'customer_notes'   => __('First visit.', 'minpin'),
            'subtotal'         => $price,
            'total'            => $price,
            'date_created_gmt' => self::utc($now),
        ], $currency);

        $times = [];
        foreach (['start' => $start, 'end' => $end, 'buffer_start' => $start, 'buffer_end' => $end] as $key => $time) {
            $times[$key . '_utc']   = self::utc($time);
            $times[$key . '_local'] = $time->format('Y-m-d H:i:s');
        }
        $reservation = Reservation::fromRow($times + [
            'booking_id'  => self::ID,
            'service_id'  => $service?->getId() ?? 0,
            'employee_id' => ($this->firstEmployee)()?->getId() ?? 0,
            'location_id' => ($this->firstLocation)()?->getId(),
            'timezone'    => $start->getTimezone()->getName(),
            'price'       => $price,
            'total_price' => $price,
        ], $currency);

        $booking->setReservationsLoader(static fn (): array => [$reservation]);

        return $booking;
    }

    /** After today, so the visit has not started and can still be cancelled. */
    private function nextWorkingDay(\DateTimeImmutable $now): \DateTimeImmutable
    {
        do {
            $now = $now->modify('+1 day');
        } while ((int) $now->format('N') > 5);

        return $now;
    }

    private static function utc(\DateTimeImmutable $time): string
    {
        return $time->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
