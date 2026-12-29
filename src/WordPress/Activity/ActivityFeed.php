<?php
// src/WordPress/Activity/ActivityFeed.php
declare(strict_types=1);

namespace MinPin\WordPress\Activity;

use MinPin\Core\Customers\CustomerEraseService;

/**
 * Pure computation for the admin activity bell (Task 4, admin-stage2
 * owner fixes). No DB/WP calls in this class — everything here is testable
 * with plain arrays, mirroring the "thin reader / pure feed" split used
 * elsewhere in the plugin.
 *
 * Event shape (as produced by ActivityEventsQuery and consumed here):
 *   array{
 *     key: string,              // "{type}:{booking_id}"
 *     type: string,             // one of self::TYPES
 *     booking_id: int,
 *     occurred_at_gmt: string,  // ISO-8601 with Z, e.g. "2026-09-13T19:10:00Z"
 *     customer_name: ?string,
 *     service_name: ?string,
 *     start_gmt: ?string,
 *   }
 *
 * Read-state shape (as produced by ActivityStateRepository):
 *   array{ read_before_gmt: ?string, read_keys: string[] }
 */
final class ActivityFeed
{
    /** @var string[] */
    public const TYPES = ['booking_new', 'booking_cancelled', 'booking_paid'];

    /** Types that tell about money: only a holder of minpin_read_payments gets them. */
    public const PAYMENT_TYPES = ['booking_paid'];

    /**
     * How far back "unread" is tracked. The bell only ever looks this far, so
     * the history page has to agree: an event older than the horizon reads as
     * handled, however the viewer left it. Without one shared horizon the bell
     * said "2 unread" while the page showed thirty blue dots for events the
     * bell had never been able to show.
     */
    public const UNREAD_HORIZON_DAYS = 30;

    private const MAX_ITEMS = 20;
    private const MAX_READ_KEYS = 500;

    /** Request-body bounds for POST /admin/activity/read (fix round 1). */
    public const MAX_KEYS_PER_REQUEST = 500;
    public const MAX_BOOKING_IDS_PER_REQUEST = 200;
    private const KEY_PATTERN = '/^(booking_new|booking_cancelled|booking_paid):[1-9][0-9]*$/';

    /** Pagination bounds for GET /admin/activity/history. */
    public const DEFAULT_PER_PAGE = 25;
    public const MAX_PER_PAGE = 100;

    /**
     * Build the full GET/POST response payload. `items` holds only unread
     * events (newest first, capped at MAX_ITEMS); `unread_count` counts every
     * unread event, including those beyond the cap.
     *
     * @param array<int, array{key:string,type:string,booking_id:int,occurred_at_gmt:string,customer_name:?string,service_name:?string,start_gmt:?string}> $events
     * @param array<string, bool> $subscribedTypes
     * @param array{read_before_gmt: ?string, read_keys: string[]} $state
     * @return array{unread_count:int, types: array<string,bool>, items: array}
     */
    public static function buildPayload(array $events, array $subscribedTypes, array $state): array
    {
        $readBeforeGmt = $state['read_before_gmt'] ?? null;
        $readKeySet = array_flip($state['read_keys'] ?? []);

        $filtered = array_values(array_filter(
            $events,
            static fn (array $event): bool => !empty($subscribedTypes[$event['type']] ?? false)
        ));

        usort(
            $filtered,
            static fn (array $a, array $b): int => strcmp((string) $b['occurred_at_gmt'], (string) $a['occurred_at_gmt'])
        );

        $annotated = array_map(
            static function (array $event) use ($readBeforeGmt, $readKeySet): array {
                $event['read'] = self::isRead($event['key'], (string) $event['occurred_at_gmt'], $readBeforeGmt, $readKeySet);
                return $event;
            },
            $filtered
        );

        // The bell is a list of things still waiting for attention: an event
        // that has been read — by key, or by the "mark all" watermark — leaves
        // the list instead of lingering as a grey row. Filtering before the cap
        // keeps MAX_ITEMS meaningful: the newest 20 *unread* events, rather
        // than 20 rows most of which are already dealt with.
        $unread = array_values(array_filter(
            $annotated,
            static fn (array $event): bool => $event['read'] === false
        ));

        return [
            'unread_count' => count($unread),
            'types' => $subscribedTypes,
            'items' => array_slice($unread, 0, self::MAX_ITEMS),
        ];
    }

    /**
     * An event is read when it occurred at or before the watermark, or its
     * key was explicitly marked read.
     *
     * @param array<string, int> $readKeySet key => index, from array_flip(read_keys)
     */
    public static function isRead(string $key, string $occurredAtGmt, ?string $readBeforeGmt, array $readKeySet): bool
    {
        if ($readBeforeGmt !== null && strcmp($occurredAtGmt, $readBeforeGmt) <= 0) {
            return true;
        }

        return isset($readKeySet[$key]);
    }

    /** The moment before which events no longer count as unread. */
    public static function horizonCutoffGmt(?int $nowTs = null): string
    {
        $nowTs ??= time();
        return gmdate('Y-m-d\\TH:i:s\\Z', $nowTs - self::UNREAD_HORIZON_DAYS * 86400);
    }

    /** True when the event is older than the horizon, i.e. no longer tracked as unread. */
    public static function isBeyondHorizon(string $occurredAtGmt, ?string $horizonCutoffGmt): bool
    {
        if ($horizonCutoffGmt === null) {
            return false;
        }

        return strcmp($occurredAtGmt, $horizonCutoffGmt) < 0;
    }

    /**
     * Resolve the display name for a activity event event: the live customer
     * record wins when it has a name, otherwise fall back to the booking-time
     * snapshot (minpin_bookings.customer_name — set for every booking,
     * including guest bookings with no customer_id).
     */
    public static function resolveCustomerName(?string $fromCustomerRecord, ?string $fromBookingSnapshot): ?string
    {
        $name = self::nullIfBlank($fromCustomerRecord) ?? self::nullIfBlank($fromBookingSnapshot);

        return $name === null ? null : CustomerEraseService::shownName($name);
    }

    private static function nullIfBlank(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim($value);
        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * Bound and validate the `keys` array from a POST /admin/activity/read
     * body before it reaches read-state storage: at most
     * MAX_KEYS_PER_REQUEST entries (truncated silently, not rejected), and
     * only well-formed "{type}:{positive booking id}" keys survive.
     *
     * @param mixed[] $keys
     * @return string[]
     */
    public static function sanitizeRequestedKeys(array $keys): array
    {
        $strings = array_values(array_filter($keys, 'is_string'));
        $bounded = array_slice($strings, 0, self::MAX_KEYS_PER_REQUEST);

        return array_values(array_filter(
            $bounded,
            static fn (string $key): bool => (bool) preg_match(self::KEY_PATTERN, $key)
        ));
    }

    /**
     * Bound and validate the `booking_ids` array from a POST
     * /admin/activity/read body: at most MAX_BOOKING_IDS_PER_REQUEST
     * entries (truncated silently), keeping only positive integers.
     *
     * @param mixed[] $bookingIds
     * @return int[]
     */
    public static function sanitizeRequestedBookingIds(array $bookingIds): array
    {
        $bounded = array_slice(array_values($bookingIds), 0, self::MAX_BOOKING_IDS_PER_REQUEST);
        $ints = array_map('intval', $bounded);

        return array_values(array_filter($ints, static fn (int $id): bool => $id > 0));
    }

    /**
     * `{ "booking_ids": [16] }` marks all three event types of those bookings
     * as read, regardless of the caller's type subscriptions.
     *
     * @param int[] $bookingIds
     * @return string[]
     */
    public static function expandBookingIdsToKeys(array $bookingIds): array
    {
        $keys = [];
        foreach ($bookingIds as $bookingId) {
            foreach (self::TYPES as $type) {
                $keys[] = $type . ':' . (int) $bookingId;
            }
        }

        return $keys;
    }

    /**
     * Clamp `page`/`per_page` query params for GET /admin/activity/history:
     * page defaults to 1 (minimum 1); per_page defaults to DEFAULT_PER_PAGE
     * (minimum 1, maximum MAX_PER_PAGE). Anything that isn't a plain int or a
     * numeric string — missing, non-numeric, an array, a bool — falls back to
     * the default rather than being rejected; the route never 400s on bad
     * pagination, it just clamps.
     *
     * @return array{0:int,1:int} [page, per_page]
     */
    public static function sanitizePagination(mixed $page, mixed $perPage): array
    {
        $pageInt = max(1, self::toIntOrDefault($page, 1));
        $perPageInt = max(1, min(self::MAX_PER_PAGE, self::toIntOrDefault($perPage, self::DEFAULT_PER_PAGE)));

        return [$pageInt, $perPageInt];
    }

    private static function toIntOrDefault(mixed $value, int $default): int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && $value !== '' && is_numeric($value)) {
            return (int) $value;
        }

        return $default;
    }

    /**
     * Build the GET /admin/activity/history response payload: the
     * caller has already fetched exactly one SQL-paginated page of events
     * (read AND unread, newest first) and the matching full-history `total`
     * — this only annotates each event's `read` flag (same rule as
     * buildPayload()'s watermark+key check) and shapes the envelope.
     *
     * @param array<int, array{key:string,type:string,booking_id:int,occurred_at_gmt:string,customer_name:?string,service_name:?string,start_gmt:?string}> $events
     * @param array{read_before_gmt: ?string, read_keys: string[]} $state
     * @return array{items:array, page:int, per_page:int, total:int, total_pages:int}
     */
    public static function buildHistoryPayload(
        array $events,
        array $state,
        int $page,
        int $perPage,
        int $total,
        ?string $horizonCutoffGmt = null,
    ): array {
        $readBeforeGmt = $state['read_before_gmt'] ?? null;
        $readKeySet = array_flip($state['read_keys'] ?? []);

        $items = array_map(
            static function (array $event) use ($readBeforeGmt, $readKeySet, $horizonCutoffGmt): array {
                $occurredAtGmt = (string) $event['occurred_at_gmt'];
                $event['read'] = self::isRead($event['key'], $occurredAtGmt, $readBeforeGmt, $readKeySet)
                    || self::isBeyondHorizon($occurredAtGmt, $horizonCutoffGmt);
                return $event;
            },
            $events
        );

        return [
            'items' => $items,
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'total_pages' => max(1, (int) ceil($total / max(1, $perPage))),
        ];
    }

    /**
     * Append new keys to the existing read_keys list, de-duplicated, capped
     * to the newest 500 (a re-added key moves to the end, i.e. becomes the
     * newest, rather than being counted twice).
     *
     * @param string[] $existing
     * @param string[] $new
     * @return string[]
     */
    public static function appendReadKeys(array $existing, array $new): array
    {
        $merged = $existing;

        foreach ($new as $key) {
            $index = array_search($key, $merged, true);
            if ($index !== false) {
                unset($merged[$index]);
            }
            $merged[] = $key;
        }

        $merged = array_values($merged);

        if (count($merged) > self::MAX_READ_KEYS) {
            $merged = array_slice($merged, -self::MAX_READ_KEYS);
        }

        return $merged;
    }
}
