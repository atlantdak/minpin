<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Availability;

use MinPin\Modules\Appointment\Entities\Service;
use MinPin\Modules\Appointment\Entities\SlotOption;

/**
 * Serializes the nested getAvailableSlots() output into the flat API shape
 * defined in spec §6.
 *
 * Input (from AvailabilityCalculator::getAvailableSlots):
 *   array<date, array<time, SlotOption[]>>  (date = Y-m-d, time = H:i)
 *
 * Output envelope:
 * {
 *   service_id:      int,
 *   employee_id?:    int   (only when filterEmployeeId passed),
 *   location_id?:    int   (only when filterLocationId passed),
 *   timezone:        string,
 *   timezone_source: string,
 *   slots: [
 *     {
 *       start_gmt:       string  (ISO-8601 UTC, e.g. "2026-06-10T07:00:00Z"),
 *       end_gmt:         string  (start + effective duration for employee),
 *       employee_id:     int,
 *       location_id:     int|null,
 *       seats_available: int,
 *       price:           string  (one seat with this employee, before discounts),
 *     },
 *     ...
 *   ]
 * }
 *
 * Duration note: end_gmt uses Service::getEffectiveDuration($employeeId) per
 * slot — employees may have per-employee duration overrides (e.g. 60 min base
 * but 90 min for employee X). AvailabilityCalculator already uses the same
 * method when building slots; the serializer must match.
 *
 * DST note: non-existent local times are silently skipped by the calculator
 * (they were never offered in the nested output). The serializer just converts
 * what it receives — no DST check here.
 *
 */
final class AvailabilitySerializer
{
    /**
     * Flatten the nested slot result into the response envelope.
     *
     * @param int                                         $serviceId        Service being queried.
     * @param array<string, array<string, SlotOption[]>> $nested           Raw calculator output.
     * @param Service                                     $service          Service entity (for getEffectiveDuration).
     * @param string                                      $timezone         IANA timezone identifier.
     * @param string                                      $timezoneSource   location|service|employee|override.
     * @param int|null                                    $filterEmployeeId Optional filter — included in envelope.
     * @param int|null                                    $filterLocationId Optional filter — included in envelope.
     * @return array<string, mixed>
     */
    public function serialize(
        int $serviceId,
        array $nested,
        Service $service,
        string $timezone,
        string $timezoneSource,
        ?int $filterEmployeeId = null,
        ?int $filterLocationId = null,
    ): array {
        $tz    = new \DateTimeZone($timezone);
        $utc   = new \DateTimeZone('UTC');
        $slots = [];

        foreach ($nested as $dateStr => $timeMap) {
            foreach ($timeMap as $timeStr => $options) {
                foreach ($options as $option) {
                    // Build local DateTime from date + time string in the service timezone.
                    $localDt = new \DateTimeImmutable($dateStr . 'T' . $timeStr . ':00', $tz);

                    // Convert to UTC for start_gmt.
                    $startUtc = $localDt->setTimezone($utc);

                    // Use per-employee effective duration (respects duration_override).
                    $durationMinutes = $service->getEffectiveDuration($option->employeeId);
                    $endUtc          = $startUtc->modify('+' . $durationMinutes . ' minutes');

                    $slots[] = [
                        'start_gmt'       => $startUtc->format('Y-m-d\TH:i:s\Z'),
                        'end_gmt'         => $endUtc->format('Y-m-d\TH:i:s\Z'),
                        'employee_id'     => $option->employeeId,
                        'location_id'     => $option->locationId,
                        'seats_available' => $option->freeCapacity,
                        'price'           => $service->getEffectivePrice($option->employeeId, 1)->getAmount(),
                    ];
                }
            }
        }

        $envelope = [
            'service_id'      => $serviceId,
            'timezone'        => $timezone,
            'timezone_source' => $timezoneSource,
            'slots'           => $slots,
        ];

        // Optional filter fields: included only when caller passed a filter value
        // (not null). Spec §6: "If no employee_id / location_id filter passed, omit
        // them from top-level response (not null)."
        if ($filterEmployeeId !== null) {
            $envelope['employee_id'] = $filterEmployeeId;
        }
        if ($filterLocationId !== null) {
            $envelope['location_id'] = $filterLocationId;
        }

        return $envelope;
    }
}
