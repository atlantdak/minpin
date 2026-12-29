<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails;

use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Entities\Reservation;

/** The link in emails that lets a customer cancel a booking. */
interface CancelLinkInterface
{
    /** Whether customers of this site may cancel online at all. */
    public function isOn(): bool;

    /** Whether the cancel page would let this booking be cancelled now: its deadline has not passed. */
    public function worksFor(Booking $booking): bool;

    /**
     * When cancelling online ends, on the clock of the visit.
     *
     * @param Reservation[] $visits
     */
    public function until(array $visits): ?\DateTimeImmutable;

    public function url(Booking $booking): string;
}
