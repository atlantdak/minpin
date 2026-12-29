<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\BookingService;

use WP_Error;

/**
 * Checks that start_gmt can be read and the site timezone is known.
 *
 * start_gmt is an instant in UTC, so it is never ambiguous or missing on the local clock: only a
 * local time can be. AvailabilityCalculator does not offer local times skipped in spring, and of an
 * hour repeated in autumn SlotMatcher lets a visitor take the first occurrence.
 */
class DstValidator implements DstValidatorInterface
{
    /** @return WP_Error|null null when both are readable, otherwise a 400 */
    public function validate(string $startGmt, string $timezone): ?WP_Error
    {
        try {
            new \DateTimeZone($timezone);
        } catch (\Throwable) {
            return new WP_Error(
                'minpin_invalid_timezone',
                /* translators: %s: time zone */
                sprintf(__('Unknown timezone: "%s".', 'minpin'), $timezone),
                ['status' => 400, 'timezone' => $timezone],
            );
        }

        try {
            new \DateTimeImmutable($startGmt, new \DateTimeZone('UTC'));
        } catch (\Throwable) {
            return new WP_Error(
                'minpin_invalid_datetime',
                sprintf('Cannot parse start_gmt: "%s".', $startGmt),
                ['status' => 400, 'start_gmt' => $startGmt],
            );
        }

        return null;
    }
}
