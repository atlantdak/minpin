<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Bookings;

use MinPin\Modules\Appointment\Enums\BookingOrigin;
use MinPin\Modules\Appointment\Repositories\BookingRepository;
use MinPin\Modules\Appointment\Scope\UnscopedSurfaceGate;
use MinPin\WordPress\Rest\CapChecker;
use Closure;
use WP_REST_Request;

/**
 * Translates WP_REST_Request query params into WpDataStore/BookingRepository
 * criteria arrays for the /bookings collection endpoint.
 *
 * This is a **pure translation layer** — no DB access, no business logic.
 *
 * ## Subquery pattern
 * Reservation-level filters (employee_id, service_id, location_id, slot_from,
 * slot_to) cannot be applied directly to minpin_bookings. They are emitted as a
 * '__reservation_subquery' key which the controller translates into:
 *   WHERE id IN (SELECT DISTINCT booking_id FROM minpin_reservations WHERE ...)
 *
 * ## payment_status
 * payment_status is computed by PaymentAggregationService after the DB query
 * (no column on bookings table). It accepts a string, comma-separated string,
 * or array of values, and is emitted as '__post_filter_payment_status' — a list
 * of unique known values — so the controller can apply it as an in-memory
 * post-filter (a booking is kept when its computed status is in that list).
 * A given value naming no known status emits an empty list (no bookings match).
 *
 * ## Pagination
 * page and per_page are included only when explicitly provided by the caller.
 * The controller applies defaults (page=1, per_page=10) when absent.
 *
 * @see /wp-content/plugins/minpin/docs/superpowers/plans/2026-04-18-phase-5b3a-3-booking-core.md §Task 23
 * @see /wp-content/plugins/minpin/docs/superpowers/specs/2026-04-16-phase-5b3a-wc-style-api-design.md §5
 */
final class BookingFilterBuilder
{
    /** Sortable columns, matching the `orderby` enum of the /bookings route args. */
    private const ORDERBY_COLUMNS = ['id', 'date_created_gmt', 'status', 'total', BookingRepository::ORDER_BY_VISIT];

    /** Known payment_status values, matching the /bookings route args enum. */
    private const PAYMENT_STATUSES = ['unpaid', 'partial', 'paid', 'partially_refunded', 'refunded'];

    /** Response field gate on customer email/phone (BookingsSerializer); search honours it too. */
    private const PII_CAP = 'minpin_read_customers_pii';

    /** @var Closure(): bool */
    private readonly Closure $canReadPii;

    private readonly UnscopedSurfaceGate $surfaceGate;

    /**
     * @param (Closure(): bool)|null $canReadPii defaults to current_user_can('minpin_read_customers_pii')
     * @param UnscopedSurfaceGate|null $surfaceGate defaults to the current user's capabilities, so no
     *        wiring can switch the scoped-viewer rule off
     */
    public function __construct(?Closure $canReadPii = null, ?UnscopedSurfaceGate $surfaceGate = null)
    {
        $this->canReadPii = $canReadPii
            ?? static fn (): bool => function_exists('current_user_can') && current_user_can(self::PII_CAP);
        $this->surfaceGate = $surfaceGate ?? new UnscopedSurfaceGate(new CapChecker());
    }

    /**
     * Build criteria array from a REST request.
     *
     * @return array<string, mixed>
     */
    public function fromRequest(WP_REST_Request $request): array
    {
        $criteria = [];

        // Pagination — only included when explicitly provided
        $pageRaw    = $request->get_param('page');
        $perPageRaw = $request->get_param('per_page');
        if ($pageRaw !== null && $pageRaw !== '') {
            $criteria['page'] = max(1, (int) $pageRaw);
        }
        if ($perPageRaw !== null && $perPageRaw !== '') {
            $criteria['per_page'] = max(1, min(100, (int) $perPageRaw));
        }

        // Sorting — the documented orderby columns only (route args enum); order asc|desc.
        // BookingRepository applies them on both query paths (buildRestQuery and
        // CollectionCriteria::normalize). Anything else is dropped, never passed to SQL.
        $orderby = $request->get_param('orderby');
        if (is_string($orderby) && in_array($orderby, self::ORDERBY_COLUMNS, true)) {
            $criteria['orderby'] = $orderby;
        }
        $order = $request->get_param('order');
        if (is_string($order) && in_array(strtolower($order), ['asc', 'desc'], true)) {
            $criteria['order'] = strtolower($order);
        }

        // status[] — booking FSM status filter
        $statusRaw = $request->get_param('status');
        if ($statusRaw !== null && $statusRaw !== '') {
            $statuses = is_array($statusRaw)
                ? array_values(array_filter($statusRaw, 'strlen'))
                : array_values(array_filter(array_map('trim', explode(',', (string) $statusRaw)), 'strlen'));
            if (!empty($statuses)) {
                $criteria['status__in'] = $statuses;
            }
        }

        // customer_id
        // A scoped viewer never sees profile ids, and a filter by one
        // would reveal which visible bookings share a site-wide profile: it matches nothing. Except
        // for a branch manager, whose customer card shows that grouping for the visible bookings.
        $customerId = $request->get_param('customer_id');
        if ($customerId !== null && $customerId !== '') {
            if ($this->surfaceGate->isScopedUser() && !$this->surfaceGate->mayReadCustomersInScope()) {
                $criteria['id'] = 0;
            } else {
                $criteria['customer_id'] = (int) $customerId;
            }
        }

        // origin — a list or a comma-separated string; an unknown code matches nothing
        $origin = $request->get_param('origin');
        $origin = array_filter(is_array($origin) ? $origin : explode(',', (string) $origin), static fn (mixed $v): bool => is_string($v) && $v !== '');
        if ($origin !== []) {
            // The column is empty when the origin was not recorded.
            $criteria['origin__in'] = array_values(array_map(static fn (string $v): string => $v === BookingOrigin::UNKNOWN ? '' : $v, $origin));
        }

        // after / before — on date_created_gmt
        $after = $request->get_param('after');
        if (is_string($after) && $after !== '') {
            $dt = $this->parseIso($after);
            if ($dt !== null) {
                $criteria['date_created_gmt__gte'] = $dt->format('Y-m-d H:i:s');
            }
        }
        $before = $request->get_param('before');
        if (is_string($before) && $before !== '') {
            $dt = $this->parseIso($before);
            if ($dt !== null) {
                $criteria['date_created_gmt__lte'] = $dt->format('Y-m-d H:i:s');
            }
        }

        // coupon_code
        $couponCode = $request->get_param('coupon_code');
        if (is_string($couponCode) && $couponCode !== '') {
            $criteria['coupon_code'] = $couponCode;
        }

        // min_total / max_total — keep money values as decimal strings; no float cast.
        // WP_REST_Request validates the type; we only need to ensure the string is safe to
        // pass to the repo. Reject non-numeric input silently (no repo hit).
        $minTotal = $request->get_param('min_total');
        if ($minTotal !== null && $minTotal !== '') {
            $minStr = (string) $minTotal;
            if (preg_match('/^\d+(\.\d+)?$/', $minStr)) {
                $criteria['total__gte'] = $minStr;
            }
        }
        $maxTotal = $request->get_param('max_total');
        if ($maxTotal !== null && $maxTotal !== '') {
            $maxStr = (string) $maxTotal;
            if (preg_match('/^\d+(\.\d+)?$/', $maxStr)) {
                $criteria['total__lte'] = $maxStr;
            }
        }

        // search — OR over customer fields + id + uid.
        //
        // 'customer_name'/'customer_email'/'customer_phone' are the booking's own
        // booking-time snapshot columns, which are frequently empty (e.g. bookings
        // created against a linked customer record never populate them). '__customer_search'
        // is a sentinel key (not a real column — BookingRepository::buildRestQuery()
        // intercepts it before the generic column regex) that additionally matches the
        // *linked* customer record's first/last/full name and email, so search still
        // finds bookings whose snapshot is blank.
        //
        // Email and phone are matched only for a viewer holding minpin_read_customers_pii:
        // the response hides them from anyone else, and a match (or the total) would reveal
        // whether a contact value belongs to a visible booking. '__customer_name_search' is
        // the same linked-record subquery restricted to names.
        //
        // A scoped viewer (UnscopedSurfaceGate) never reaches the linked profile:
        // a scoped writer can link a profile by typing its contact, so a match on
        // the profile's name would confirm whose contact it was. They search the booking's own
        // snapshot: id, uid, name, and the contacts only with minpin_read_customers_pii.
        $search = $request->get_param('search');
        // "#180" is how the admin writes a booking number.
        if (is_string($search) && preg_match('/^\s*#\s*(\d+)\s*$/', $search, $number) === 1) {
            $search = $number[1];
        }
        if (is_string($search) && $search !== '' && $this->surfaceGate->isScopedUser()) {
            $criteria['__or'] = ['id__like' => $search, 'customer_name__like' => $search];
            if (($this->canReadPii)()) {
                $criteria['__or']['customer_email__like'] = $search;
                $criteria['__or']['customer_phone__like'] = $search;
            }
            $criteria['__or']['uid__like'] = $search;
        } elseif (is_string($search) && $search !== '') {
            $criteria['__or'] = ($this->canReadPii)()
                ? [
                    'id__like'             => $search,
                    'customer_name__like'  => $search,
                    'customer_email__like' => $search,
                    'customer_phone__like' => $search,
                    'uid__like'            => $search,
                    '__customer_search'    => $search,
                ]
                : [
                    'id__like'               => $search,
                    'customer_name__like'    => $search,
                    'uid__like'              => $search,
                    '__customer_name_search' => $search,
                ];
        }

        // payment_status — post-filter (computed, not a DB column). Accepts a single
        // string, a comma-separated string, or an array; normalises to a list of
        // unique known non-empty values (['paid'] for a single value). Unknown values
        // are dropped defensively — WP REST arg validation (route args enum) should
        // already reject them, but the builder does not rely on that alone. A value
        // that was asked for but names nothing known emits an EMPTY list, so the
        // controller answers "no bookings" — never the unfiltered list. Only a
        // missing or blank parameter omits the key.
        $paymentStatusRaw = $request->get_param('payment_status');
        if ($paymentStatusRaw !== null && $paymentStatusRaw !== '' && $paymentStatusRaw !== []) {
            $paymentValues = is_array($paymentStatusRaw)
                ? $paymentStatusRaw
                : explode(',', (string) $paymentStatusRaw);
            $paymentValues = array_map(static fn ($v) => is_string($v) ? trim($v) : '', $paymentValues);
            $askedFor      = array_filter($paymentValues, static fn (string $v): bool => $v !== '');
            if (!empty($askedFor)) {
                $criteria['__post_filter_payment_status'] = array_values(array_unique(array_filter(
                    $askedFor,
                    static fn (string $v): bool => in_array($v, self::PAYMENT_STATUSES, true),
                )));
            }
        }

        // --- Reservation-level filters (subquery pattern) ---
        $reservationSub = [];

        $employeeId = $request->get_param('employee_id');
        if ($employeeId !== null && $employeeId !== '') {
            $reservationSub['employee_id'] = (int) $employeeId;
        }

        $serviceId = $request->get_param('service_id');
        if ($serviceId !== null && $serviceId !== '') {
            $reservationSub['service_id'] = (int) $serviceId;
        }

        $locationId = $request->get_param('location_id');
        if ($locationId !== null && $locationId !== '') {
            $reservationSub['location_id'] = (int) $locationId;
        }

        $slotFrom = $request->get_param('slot_from');
        if (is_string($slotFrom) && $slotFrom !== '') {
            $dt = $this->parseIso($slotFrom);
            if ($dt !== null) {
                $reservationSub['start_gmt__gte'] = $dt->format('Y-m-d H:i:s');
            }
        }

        $slotTo = $request->get_param('slot_to');
        if (is_string($slotTo) && $slotTo !== '') {
            $dt = $this->parseIso($slotTo);
            if ($dt !== null) {
                // slot_to is the upper bound on the slot START — spec §5.4.
                // Both slot_from and slot_to filter on start_gmt so the slot window
                // is defined by "all reservations whose start falls within [from, to]".
                $reservationSub['start_gmt__lte'] = $dt->format('Y-m-d H:i:s');
            }
        }

        if (!empty($reservationSub)) {
            $criteria['__reservation_subquery'] = $reservationSub;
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
