<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\BookingService;

use MinPin\Core\ValueObjects\DateTimeUtc;
use MinPin\Modules\Appointment\Entities\Reservation;
use MinPin\Modules\Appointment\Entities\Service;

/**
 * The one computation of a reservation's time fields. The booking write
 * pipeline uses it for reservations it writes and for the pending reservations it hands
 * to the capacity check, so both block exactly the same window.
 *
 * - start: the start instant (start_gmt in UTC);
 * - end: $endUtc when it is after the start (admin payload end_gmt), otherwise
 *   start + the service's effective duration for the reservation's employee;
 * - buffers: start − buffer_time_before, end + buffer_time_after (0 without a service);
 * - local values and `timezone`: the site timezone, built from the instant (never from a
 *   local string, which would collapse the two occurrences of a repeated DST hour).
 */
final class ReservationTimes
{
    public function __construct(
        private readonly ?string $siteTimezone = null, // null → wp_timezone_string(); tests pass an explicit zone
    ) {
    }

    /**
     * Set start_gmt, end_gmt, start/end/buffer times and timezone on $reservation.
     * The reservation's employee must be set first (it selects the effective duration).
     */
    public function apply(Reservation $reservation, \DateTimeImmutable $startUtc, ?\DateTimeImmutable $endUtc, ?Service $service): void
    {
        $utc   = new \DateTimeZone('UTC');
        $start = $startUtc->setTimezone($utc);
        $end   = $endUtc?->setTimezone($utc);

        if ($end === null || $end <= $start) {
            $minutes = $service !== null ? $service->getEffectiveDuration($reservation->getEmployeeId()) : 0;
            $end     = $start->modify('+' . $minutes . ' minutes');
        }

        $bufferBefore = $service !== null ? $service->getBufferTimeBefore() : 0;
        $bufferAfter  = $service !== null ? $service->getBufferTimeAfter() : 0;
        $timezone     = $this->timezoneName();

        $reservation->setTimezone($timezone);
        $reservation->setStartGmt($start->format('Y-m-d H:i:s'));
        $reservation->setEndGmt($end->format('Y-m-d H:i:s'));
        $reservation->setStart(DateTimeUtc::fromInstant($start, $timezone));
        $reservation->setEnd(DateTimeUtc::fromInstant($end, $timezone));
        $reservation->setBufferStart(DateTimeUtc::fromInstant($start->modify('-' . $bufferBefore . ' minutes'), $timezone));
        $reservation->setBufferEnd(DateTimeUtc::fromInstant($end->modify('+' . $bufferAfter . ' minutes'), $timezone));
    }

    private function timezoneName(): string
    {
        $name = $this->siteTimezone
            ?? (function_exists('wp_timezone_string') ? wp_timezone_string() : 'UTC');

        return $name !== '' ? $name : 'UTC';
    }
}
