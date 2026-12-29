<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Reservations;

use MinPin\Modules\Appointment\Entities\Reservation;
use MinPin\Modules\Appointment\Rest\Shared\AbstractResourceSerializer;
use MinPin\Modules\Appointment\Support\ReservationLabelSet;

/**
 * Serializer for the Reservation entity.
 *
 * Shell introduced in M3 Task 17. Production wiring into API controllers lands in
 * M4 Task 24 (API BookingsController GET/LIST). Not yet consumed by any live REST
 * endpoint — only exercised by unit tests and (temporarily) by embed helpers.
 *
 * @see /wp-content/plugins/minpin/docs/superpowers/specs/2026-04-18-m3-implementation-notes.md §3.5
 *
 * Canonical 15-field shape:
 *   id, booking_id, service_id, employee_id, location_id,
 *   date, start_time, end_time,
 *   timezone, timezone_source,
 *   start_gmt, end_gmt,
 *   capacity, price, currency
 *
 * Field formats:
 *   date       = Y-m-d   (local / reservation-timezone day)
 *   start_time = H:i     (local, no seconds)
 *   end_time   = H:i     (local, no seconds)
 *   start_gmt  = ISO-8601 with Z suffix (e.g. 2026-05-01T08:00:00Z)
 *   end_gmt    = ISO-8601 with Z suffix
 *   price      = decimal string (e.g. "75.00")
 *   currency   = ISO-4217 (e.g. "USD")
 *
 * Context visibility:
 *   view  — all 15 fields
 *   embed — minimal: id, booking_id, service_id, employee_id, date, start_time, end_time
 *   edit  — same as view (reserved for write endpoints)
 */
class ReservationSerializer extends AbstractResourceSerializer
{
    public function schema(): array
    {
        return [
            '$schema' => 'http://json-schema.org/draft-04/schema#',
            'title'   => 'reservation',
            'type'    => 'object',
            'properties' => [
                'id'              => ['type' => 'integer', 'context' => ['view', 'edit', 'embed']],
                'booking_id'      => ['type' => 'integer', 'context' => ['view', 'edit', 'embed']],
                'service_id'      => ['type' => 'integer', 'context' => ['view', 'edit', 'embed']],
                'employee_id'     => ['type' => 'integer', 'context' => ['view', 'edit', 'embed']],
                'location_id'     => ['type' => ['integer', 'null'], 'context' => ['view', 'edit']],
                // Resolved human-readable labels. Null when unresolved or no
                // label set supplied. view/edit only — embed stays minimal.
                'service_name'    => ['type' => ['string', 'null'], 'context' => ['view', 'edit']],
                'employee_name'   => ['type' => ['string', 'null'], 'context' => ['view', 'edit']],
                'location_name'   => ['type' => ['string', 'null'], 'context' => ['view', 'edit']],
                'date'            => ['type' => 'string', 'format' => 'date', 'context' => ['view', 'edit', 'embed']],
                'start_time'      => ['type' => 'string', 'context' => ['view', 'edit', 'embed']],
                'end_time'        => ['type' => 'string', 'context' => ['view', 'edit', 'embed']],
                'timezone'        => ['type' => 'string', 'context' => ['view', 'edit']],
                'timezone_source' => ['type' => 'string', 'enum' => ['service', 'employee', 'manual'], 'context' => ['view', 'edit']],
                'start_gmt'       => ['type' => ['string', 'null'], 'format' => 'date-time', 'context' => ['view', 'edit']],
                'end_gmt'         => ['type' => ['string', 'null'], 'format' => 'date-time', 'context' => ['view', 'edit']],
                'capacity'        => ['type' => 'integer', 'context' => ['view', 'edit']],
                'price'           => ['type' => 'string', 'context' => ['view', 'edit']],
                'currency'        => ['type' => 'string', 'context' => ['view', 'edit']],
            ],
        ];
    }

    /**
     * Serialize a Reservation to an array.
     *
     * @param object      $entity          A Reservation instance.
     * @param string      $context         'view' | 'edit' | 'embed'
     * @param string|null $outputTimezone  Optional IANA timezone for response conversion.
     *                                     When supplied, date/start_time/end_time are converted
     *                                     from start_gmt/end_gmt to this timezone, and the
     *                                     response `timezone` field echoes $outputTimezone.
     *                                     Does NOT change what is stored — only the wire format.
     *                                     Callers MUST validate the timezone before passing it;
     *                                     invalid strings are no longer silently swallowed here.
     * @param ReservationLabelSet|null $labels  Optional resolved id→label maps.
     *                                     When supplied, service_name/employee_name/location_name
     *                                     are populated from it (null for ids not in the maps).
     *                                     Controllers batch-resolve these to avoid N+1.
     * @param string|null $currency        Currency of the booking: a reservation row has none, and its
     *                                     money objects carry the one the site has now.
     */
    public function toArray(
        object $entity,
        string $context,
        ?string $outputTimezone = null,
        ?ReservationLabelSet $labels = null,
        ?string $currency = null,
    ): array {
        /** @var Reservation $entity */

        if ($outputTimezone !== null && $outputTimezone !== '') {
            // Convert start/end from GMT to the requested output timezone
            [$date, $startTime, $endTime] = $this->convertToTimezone(
                $entity->getStartGmt(),
                $entity->getEndGmt(),
                $outputTimezone,
            );
        } else {
            $local     = $entity->getStart()->getLocal();
            $date      = $local->format('Y-m-d');
            $startTime = $local->format('H:i');
            $endTime   = $entity->getEnd()->getLocal()->format('H:i');
        }

        // When an $outputTimezone is requested, the wire-format timezone field reflects
        // the requested output timezone (so the client can verify the conversion target).
        // timezone_source is NOT changed — it describes where the stored tz came from, which
        // is independent of what format the API outputs.
        $wireTimezone = ($outputTimezone !== null && $outputTimezone !== '')
            ? $outputTimezone
            : $entity->getTimezone();

        $data = [
            'id'              => $entity->getId(),
            'booking_id'      => $entity->getBookingId(),
            'service_id'      => $entity->getServiceId(),
            'employee_id'     => $entity->getEmployeeId(),
            'location_id'     => $entity->getLocationId(),
            'service_name'    => $labels?->serviceName($entity->getServiceId()),
            'employee_name'   => $labels?->employeeName($entity->getEmployeeId()),
            'location_name'   => $labels?->locationName($entity->getLocationId()),
            'date'            => $date,
            'start_time'      => $startTime,
            'end_time'        => $endTime,
            'timezone'        => $wireTimezone,
            'timezone_source' => $entity->getTimezoneSource(),
            'start_gmt'       => $this->toGmtString($entity->getStartGmt()),
            'end_gmt'         => $this->toGmtString($entity->getEndGmt()),
            'capacity'        => $entity->getCapacity(),
            'price'           => $entity->getPrice()->getAmount(),
            'currency'        => $currency ?? $entity->getPrice()->getCurrency(),
        ];

        return $this->stripByContext($data, $context);
    }

    /**
     * Convert start_gmt / end_gmt strings to date/start_time/end_time in the given timezone.
     *
     * Falls back to UTC on invalid timezone strings.
     *
     * @return array{string, string, string}  [date (Y-m-d), start_time (H:i), end_time (H:i)]
     */
    private function convertToTimezone(?string $startGmt, ?string $endGmt, string $timezone): array
    {
        try {
            $tz = new \DateTimeZone($timezone);
        } catch (\Throwable) {
            $tz = new \DateTimeZone('UTC');
        }

        try {
            $start = new \DateTimeImmutable($startGmt ?? 'now', new \DateTimeZone('UTC'));
            $start = $start->setTimezone($tz);
        } catch (\Throwable) {
            $start = new \DateTimeImmutable('now', $tz);
        }

        try {
            $end = new \DateTimeImmutable($endGmt ?? 'now', new \DateTimeZone('UTC'));
            $end = $end->setTimezone($tz);
        } catch (\Throwable) {
            $end = $start;
        }

        return [
            $start->format('Y-m-d'),
            $start->format('H:i'),
            $end->format('H:i'),
        ];
    }

    /**
     * Convert a raw GMT datetime string (Y-m-d H:i:s or null) to ISO-8601 with Z suffix.
     *
     * Input:  '2026-05-01 08:00:00' or null
     * Output: '2026-05-01T08:00:00Z' or null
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
}
