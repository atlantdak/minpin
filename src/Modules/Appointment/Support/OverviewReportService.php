<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Support;

use MinPin\Core\ActivityLog\ActivityNote;
use MinPin\Core\ActivityLog\AuditFields;
use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Core\Payments\PaymentAggregationService;
use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Entities\Reservation;
use MinPin\Modules\Appointment\Repositories\BookingRepository;
use MinPin\Modules\Appointment\Repositories\ReservationRepository;
use MinPin\Modules\Appointment\Scope\BookingScope;
use MinPin\Modules\Appointment\Scope\BookingScopeSource;

/**
 * The Overview dashboard payload. Under a staff scope (capability spec D5) the injected
 * repositories are scoped views, so every KPI and list covers the viewer's bookings only;
 * "Bookings today" and its delta read the same scoped view on both days.
 */
class OverviewReportService
{
    use OverviewRowText;

    /** Rows of the activity widget; AuditLogCleanup never deletes the newest ones. */
    public const ACTIVITIES = 6;

    /** Same statuses as the "Today's schedule" view in features/bookings/filters/bookingPresets.ts. */
    /** Bookings that wait for the staff: a request, and one to be paid without the site. */
    public const TO_CONFIRM = ['pending', 'on-hold'];

    private const SCHEDULED_STATUSES = ['confirmed', 'pending', 'on-hold'];

    public function __construct(
        private readonly DataStoreInterface $dataStore,
        private readonly BookingRepository $bookings,
        private readonly ReservationRepository $reservations,
        private readonly PaymentAggregationService $payments,
        private readonly MoneyFormatter $money,
        private readonly EntityLabelResolver $labels,
        private readonly \DateTimeZone $siteTimezone,
        private readonly ?BookingScopeSource $scope = null,
    ) {
    }

    /**
     * The two flags are the viewer's rights, passed by ReportsController; both default to "no".
     * Without minpin_read_payments there is no revenue tile and `revenue7d` is null; without
     * minpin_view_activity_log `activities` is null (null = not theirs to see, [] = nothing there).
     *
     * @return array{
     *   kpis: list<array<string, mixed>>,
     *   revenue7d: list<array{date: string, revenue: float}>|null,
     *   capacity: null,
     *   recentBookings: list<array<string, mixed>>,
     *   schedule: list<array<string, mixed>>,
     *   activities: list<array<string, mixed>>|null
     * }
     */
    public function build(
        \DateTimeImmutable $now,
        bool $canReadPayments = false,
        bool $canReadActivityLog = false,
    ): array
    {
        $siteNow = $now->setTimezone($this->siteTimezone);
        [$todayStartGmt, $todayEndGmt]       = $this->dayRangeGmt($siteNow);
        [$yesterdayStartGmt, $yesterdayEndGmt] = $this->dayRangeGmt($siteNow->modify('-1 day'));

        $todayBookings     = $this->countScheduledBookings($todayStartGmt, $todayEndGmt);
        $yesterdayBookings = $this->countScheduledBookings($yesterdayStartGmt, $yesterdayEndGmt);

        [$revenue7d, $revenueTotal] = $canReadPayments ? $this->buildRevenue($siteNow, 7) : [null, 0.0];

        return [
            'kpis' => array_values(array_filter([
                [
                    'id' => 'bookings-today',
                    'label' => __('Scheduled today', 'minpin'),
                    'value' => (string) $todayBookings,
                    'delta' => $this->delta($todayBookings - $yesterdayBookings),
                ],
                $revenue7d === null ? null : [
                    'id' => 'revenue-7d',
                    'label' => __('Revenue (7d)', 'minpin'),
                    'value' => $this->money->format($revenueTotal),
                ],
                [
                    'id' => 'pending',
                    'label' => __('Pending', 'minpin'),
                    'value' => (string) $this->bookings->count(['status' => self::TO_CONFIRM]),
                ],
            ])),
            'revenue7d' => $revenue7d,
            'capacity' => null,
            'recentBookings' => $this->buildRecentBookings(),
            'schedule' => $this->buildSchedule($todayStartGmt, $todayEndGmt),
            'activities' => $canReadActivityLog ? $this->buildActivities($siteNow) : null,
        ];
    }

    /**
     * Net paid per site day, for the bookings made in the last $days days. The caller checks
     * minpin_read_payments (ReportsController).
     *
     * @return list<array{date: string, revenue: float}>
     */
    public function revenue(\DateTimeImmutable $now, int $days): array
    {
        return $this->buildRevenue($now->setTimezone($this->siteTimezone), $days)[0];
    }

    /** @return array{string, string} */
    private function dayRangeGmt(\DateTimeImmutable $siteDay): array
    {
        $start = $siteDay->setTime(0, 0, 0)->setTimezone(new \DateTimeZone('UTC'));
        $end   = $siteDay->setTime(23, 59, 59)->setTimezone(new \DateTimeZone('UTC'));

        return [$start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s')];
    }

    /**
     * Bookings with a visit starting in the window whose status is still on the schedule.
     *
     * Counted exactly like the Bookings list view "Today's schedule" (slot start inside the
     * site day, statuses below), because the KPI tile links there: the tile's number and the
     * rows it opens must match. Cancelled and completed visits are not on the schedule.
     */
    private function countScheduledBookings(string $startGmt, string $endGmt): int
    {
        $ids = [];
        foreach ($this->reservations->findAll([
            'start_gmt__gte' => $startGmt,
            'start_gmt__lte' => $endGmt,
        ]) as $reservation) {
            if ($reservation instanceof Reservation && $reservation->getBookingId() > 0) {
                $ids[$reservation->getBookingId()] = true;
            }
        }
        if ($ids === []) {
            return 0;
        }

        $count = 0;
        foreach ($this->bookings->findByIds(array_keys($ids)) as $booking) {
            if ($booking instanceof Booking && in_array($booking->getStatus()->value, self::SCHEDULED_STATUSES, true)) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * @return array{list<array{date: string, revenue: float}>, float}
     */
    private function buildRevenue(\DateTimeImmutable $siteNow, int $dayCount): array
    {
        $startLocal = $siteNow->modify('-' . ($dayCount - 1) . ' days')->setTime(0, 0, 0);
        $endLocal   = $siteNow->setTime(23, 59, 59);
        $startGmt   = $startLocal->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $endGmt     = $endLocal->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');

        $bookings = $this->bookings->findAll([
            'date_created_gmt__gte' => $startGmt,
            'date_created_gmt__lte' => $endGmt,
        ]);

        $days = [];
        for ($i = 0; $i < $dayCount; $i++) {
            $days[$startLocal->modify("+{$i} days")->format('Y-m-d')] = 0.0;
        }

        $ids = $this->bookingIds($bookings);
        $aggregates = $ids === [] ? [] : $this->payments->aggregateMany($ids);

        foreach ($bookings as $booking) {
            if (!$booking instanceof Booking || $booking->getId() === null) {
                continue;
            }
            $created = $this->gmtToSite($booking->getDateCreatedGmt());
            if ($created === null) {
                continue;
            }

            $date = $created->format('Y-m-d');
            if (!array_key_exists($date, $days)) {
                continue;
            }

            $days[$date] += (float) ($aggregates[$booking->getId()]->netPaid ?? '0');
        }

        $points = [];
        $total  = 0.0;
        foreach ($days as $date => $revenue) {
            $value = (float) $revenue;
            $points[] = ['date' => $date, 'revenue' => $value];
            $total += $value;
        }

        return [$points, $total];
    }

    /** @return list<array<string, mixed>> */
    private function buildRecentBookings(): array
    {
        $bookings = $this->bookings->findAll([
            'orderby' => 'date_created_gmt',
            'order' => 'desc',
            'per_page' => 7,
        ]);

        // Batch-load reservations for all recent bookings in one query (avoids the
        // per-booking lazy-load N+1).
        $bookingIds = $this->bookingIds($bookings);
        $reservationsByBooking = $bookingIds === []
            ? []
            : $this->reservations->findAllByBookingIds($bookingIds);

        $serviceIds = [];
        $employeeIds = [];
        foreach ($bookings as $booking) {
            if (!$booking instanceof Booking || $booking->getId() === null) {
                continue;
            }
            $reservation = $this->firstReservationFrom($reservationsByBooking[$booking->getId()] ?? []);
            if ($reservation !== null && $reservation->getServiceId() > 0) {
                $serviceIds[] = $reservation->getServiceId();
            }
            if ($reservation !== null && $reservation->getEmployeeId() > 0) {
                $employeeIds[] = $reservation->getEmployeeId();
            }
        }
        $serviceLabels = $this->labels->serviceLabels(array_values(array_unique($serviceIds)));
        $employeeLabels = $this->labels->employeeLabels(array_values(array_unique($employeeIds)));
        $customerLabels = $this->customerFallbackLabels($bookings);

        $out = [];
        foreach ($bookings as $booking) {
            if (!$booking instanceof Booking || $booking->getId() === null) {
                continue;
            }
            $name = $this->customerName($booking, $customerLabels);
            $reservation = $this->firstReservationFrom($reservationsByBooking[$booking->getId()] ?? []);
            // Prefer the appointment time; fall back to the booking's GMT creation
            // stamp, then to created_at (always set) so `at` is never empty.
            $start = $reservation?->getStartGmt()
                ?: ($booking->getDateCreatedGmt() ?: $booking->getCreatedAt());

            $out[] = [
                'id' => 'BK-' . $booking->getId(),
                'booking_id' => $booking->getId(),
                'customer' => ['name' => $name, 'initials' => $this->initials($name)],
                'service' => $reservation !== null ? ($serviceLabels[$reservation->getServiceId()] ?? "\u{2014}") : "\u{2014}",
                'employee' => $reservation !== null ? ($employeeLabels[$reservation->getEmployeeId()] ?? '') : '',
                'at' => $this->isoUtc($start),
                'price' => $this->money->format($booking->getTotal()->getAmount()),
                'status' => $booking->getStatus()->value,
            ];
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function buildSchedule(string $todayStartGmt, string $todayEndGmt): array
    {
        $reservations = $this->reservations->findAll([
            'start_gmt__gte' => $todayStartGmt,
            'start_gmt__lte' => $todayEndGmt,
            'orderby' => 'start_gmt',
            'order' => 'asc',
        ]);

        $bookingIds = [];
        $serviceIds = [];
        $employeeIds = [];
        foreach ($reservations as $reservation) {
            if (!$reservation instanceof Reservation) {
                continue;
            }
            if ($reservation->getBookingId() > 0) {
                $bookingIds[] = $reservation->getBookingId();
            }
            if ($reservation->getServiceId() > 0) {
                $serviceIds[] = $reservation->getServiceId();
            }
            if ($reservation->getEmployeeId() > 0) {
                $employeeIds[] = $reservation->getEmployeeId();
            }
        }

        $bookingIds = array_values(array_unique($bookingIds));
        $bookingMap = $bookingIds === [] ? [] : $this->bookings->findByIds($bookingIds);
        $serviceLabels = $this->labels->serviceLabels(array_values(array_unique($serviceIds)));
        $employeeLabels = $this->labels->employeeLabels(array_values(array_unique($employeeIds)));
        $customerLabels = $this->customerFallbackLabels(array_values($bookingMap));

        $out = [];
        foreach ($reservations as $reservation) {
            if (!$reservation instanceof Reservation || $reservation->getId() === null) {
                continue;
            }
            $booking = $bookingMap[$reservation->getBookingId()] ?? null;
            // Skip orphan reservations (parent booking missing/deleted): we cannot
            // emit a valid FSM status for them and showing a status-less appointment
            // would be misleading. Status must always be a real enum value.
            if (!$booking instanceof Booking) {
                continue;
            }
            $employeeName = $employeeLabels[$reservation->getEmployeeId()] ?? '';

            $out[] = [
                'id' => 'r' . $reservation->getId(),
                'booking_id' => $reservation->getBookingId(),
                'time' => $this->timeInSiteTimezone($reservation->getStartGmt()),
                'customer' => $this->customerName($booking, $customerLabels),
                'service' => $serviceLabels[$reservation->getServiceId()] ?? "\u{2014}",
                'duration' => $this->durationMinutes($reservation->getStartGmt(), $reservation->getEndGmt()),
                'employeeInitials' => $this->initials($employeeName),
                'status' => $booking->getStatus()->value,
            ];
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function buildActivities(\DateTimeImmutable $siteNow): array
    {
        // minpin_activity_log has no employee or location column, so a scoped viewer cannot be
        // shown "their" rows yet — show none (decision 9 of the M4–M5 plan; M6 scopes the log).
        // No scope source is deny-all, never the whole log.
        $scope = $this->scope?->current() ?? BookingScope::denyAll();
        if (!$scope->isUnrestricted()) {
            return [];
        }

        $rows = $this->dataStore->query('minpin_activity_log', [
            // Catalogue, settings and access changes are for the audit log alone (minpin_view_audit_log).
            'module_type__not_in' => [AuditFields::MODULE],
            'orderby' => 'created_at DESC',
            'limit' => self::ACTIVITIES,
        ]);

        $out = [];
        foreach ($rows as $row) {
            $actor = $this->displayName((string) ($row['user_name'] ?? ''), __('System', 'minpin'));
            $action = trim(ActivityNote::textOf($row));
            if ($action === '') {
                $action = (string) ($row['action'] ?? '');
            }
            // Activity descriptions may contain HTML entities (e.g. &quot;) from the
            // source event text — decode for clean display in the SPA.
            $action = \html_entity_decode($action, \ENT_QUOTES | \ENT_HTML5, 'UTF-8');

            $out[] = [
                'id' => 'a' . (string) ($row['id'] ?? ''),
                'actor' => ['name' => $actor, 'initials' => $this->initials($actor)],
                'action' => $action,
                // What it is about ("booking.cancelled"), so the list can show the matching icon.
                'kind' => trim((string) ($row['entity_type'] ?? '') . '.' . (string) ($row['action'] ?? ''), '.'),
                'at' => $this->relativeTime((string) ($row['created_at'] ?? ''), $siteNow),
            ];
        }

        return $out;
    }

    private function delta(int $difference): array
    {
        return [
            'text' => sprintf('%+d vs yesterday', $difference),
            'kind' => $difference > 0 ? 'up' : ($difference < 0 ? 'down' : 'flat'),
        ];
    }

    private function timeInSiteTimezone(?string $value): string
    {
        return $this->gmtToSite($value)?->format('H:i') ?? '';
    }

    private function durationMinutes(?string $startGmt, ?string $endGmt): int
    {
        if ($startGmt === null || $endGmt === null || trim($startGmt) === '' || trim($endGmt) === '') {
            return 0;
        }

        $start = new \DateTimeImmutable($startGmt, new \DateTimeZone('UTC'));
        $end   = new \DateTimeImmutable($endGmt, new \DateTimeZone('UTC'));

        return max(0, (int) (($end->getTimestamp() - $start->getTimestamp()) / 60));
    }

    private function relativeTime(string $createdAt, \DateTimeImmutable $siteNow): string
    {
        if (trim($createdAt) === '') {
            return __('just now', 'minpin');
        }

        $created = (new \DateTimeImmutable($createdAt, new \DateTimeZone('UTC')))->setTimezone($this->siteTimezone);
        $seconds = max(0, $siteNow->getTimestamp() - $created->getTimestamp());

        if ($seconds < 60) {
            return __('just now', 'minpin');
        }
        if ($seconds < 3600) {
            /* translators: %d: a number of minutes, shortened. */
            return sprintf(__('%dm ago', 'minpin'), (int) floor($seconds / 60));
        }
        if ($seconds < 86400) {
            /* translators: %d: a number of hours, shortened. */
            return sprintf(__('%dh ago', 'minpin'), (int) floor($seconds / 3600));
        }

        /* translators: %d: a number of days, shortened. */
        return sprintf(__('%dd ago', 'minpin'), (int) floor($seconds / 86400));
    }
}
