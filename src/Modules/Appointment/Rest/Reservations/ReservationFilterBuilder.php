<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Reservations;

use WP_REST_Request;

/**
 * Translates WP_REST_Request query params into WpDataStore/ReservationRepository
 * criteria arrays for the top-level API /reservations endpoint.
 *
 * This is a **pure translation layer** — no DB access, no business logic.
 *
 * ## booking_status subquery
 * booking_status cannot be applied to minpin_reservations directly. It is
 * emitted as '__booking_subquery' which the controller translates into:
 *   WHERE booking_id IN (SELECT id FROM minpin_bookings WHERE status = ...)
 *
 * ## timezone
 * The 'timezone' param is a response-time hint, not a DB filter. It is emitted
 * as '__output_timezone' so the controller can optionally convert local-time
 * fields to the requested IANA timezone in the response.
 *
 * @see /wp-content/plugins/minpin/docs/superpowers/plans/2026-04-18-phase-5b3a-3-booking-core.md §Task 23
 * @see /wp-content/plugins/minpin/docs/superpowers/specs/2026-04-16-phase-5b3a-wc-style-api-design.md §3.2
 */
final class ReservationFilterBuilder
{
    /**
     * Build criteria array from a REST request.
     *
     * @return array<string, mixed>
     */
    public function fromRequest(WP_REST_Request $request): array
    {
        $criteria = [];

        // Pagination — always included with defaults
        $pageRaw    = $request->get_param('page');
        $perPageRaw = $request->get_param('per_page');
        $criteria['page']     = max(1, (int) ($pageRaw ?? 1));
        $criteria['per_page'] = max(1, min(100, (int) ($perPageRaw ?? 10)));

        // from / to — range on start_gmt / end_gmt
        $from = $request->get_param('from');
        if (is_string($from) && $from !== '') {
            $dt = $this->parseIso($from);
            if ($dt !== null) {
                $criteria['start_gmt__gte'] = $dt->format('Y-m-d H:i:s');
            }
        }

        $to = $request->get_param('to');
        if (is_string($to) && $to !== '') {
            $dt = $this->parseIso($to);
            if ($dt !== null) {
                $criteria['end_gmt__lte'] = $dt->format('Y-m-d H:i:s');
            }
        }

        // date — local day filter (matches `bdate` generated column in schema)
        $date = $request->get_param('date');
        if (is_string($date) && $date !== '') {
            $criteria['bdate'] = $date;
        }

        // Direct ID filters
        $employeeId = $request->get_param('employee_id');
        if ($employeeId !== null && $employeeId !== '') {
            $criteria['employee_id'] = (int) $employeeId;
        }

        $serviceId = $request->get_param('service_id');
        if ($serviceId !== null && $serviceId !== '') {
            $criteria['service_id'] = (int) $serviceId;
        }

        $locationId = $request->get_param('location_id');
        if ($locationId !== null && $locationId !== '') {
            $criteria['location_id'] = (int) $locationId;
        }

        $bookingId = $request->get_param('booking_id');
        if ($bookingId !== null && $bookingId !== '') {
            $criteria['booking_id'] = (int) $bookingId;
        }

        // booking_status — subquery on minpin_bookings
        $bookingStatusRaw = $request->get_param('booking_status');
        if ($bookingStatusRaw !== null && $bookingStatusRaw !== '') {
            $statuses = is_array($bookingStatusRaw)
                ? array_values(array_filter($bookingStatusRaw, 'strlen'))
                : array_values(array_filter(array_map('trim', explode(',', (string) $bookingStatusRaw)), 'strlen'));

            if (!empty($statuses)) {
                if (count($statuses) === 1) {
                    $criteria['__booking_subquery'] = ['status' => $statuses[0]];
                } else {
                    $criteria['__booking_subquery'] = ['status__in' => $statuses];
                }
            }
        }

        // timezone — output hint, not DB filter
        $timezone = $request->get_param('timezone');
        if (is_string($timezone) && $timezone !== '') {
            $criteria['__output_timezone'] = $timezone;
        }

        return $criteria;
    }

    private function parseIso(string $raw): ?\DateTimeImmutable
    {
        try {
            return (new \DateTimeImmutable($raw))->setTimezone(new \DateTimeZone('UTC'));
        } catch (\Throwable) {
            return null;
        }
    }
}
