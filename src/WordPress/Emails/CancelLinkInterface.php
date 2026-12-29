<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails;

use MinPin\Modules\Appointment\Entities\Booking;

/** The link in emails that lets a customer cancel a booking. */
interface CancelLinkInterface
{
    /** Whether customers of this site may cancel online at all. */
    public function isOn(): bool;

    /** Whether the cancel page would let this booking be cancelled now: no visit has started. */
    public function worksFor(Booking $booking): bool;

    public function url(Booking $booking): string;
}
