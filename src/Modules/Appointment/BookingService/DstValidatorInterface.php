<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\BookingService;

use WP_Error;

/**
 * Contract for DST validation of booking start times.
 *
 * Implementations check whether a client-supplied UTC timestamp corresponds
 * to a DST-ambiguous or DST-non-existent local time in a given timezone.
 *
 * @see DstValidator — production implementation
 */
interface DstValidatorInterface
{
    /**
     * @param string $startGmt  UTC datetime string (ISO-8601).
     * @param string $timezone  IANA timezone identifier.
     * @return WP_Error|null    null on valid; WP_Error (400) on DST issue or parse failure.
     */
    public function validate(string $startGmt, string $timezone): ?WP_Error;
}
