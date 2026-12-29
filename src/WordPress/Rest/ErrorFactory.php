<?php

declare(strict_types=1);

namespace MinPin\WordPress\Rest;

use MinPin\Core\Log;
use WP_Error;

/**
 * Central factory for minpin_* REST errors. Each method maps to one entry in
 * spec §7 Error Taxonomy and locks the HTTP status so controllers don't guess.
 *
 * Standard WP errors (rest_invalid_param, etc.) remain prefixed rest_*; this
 * factory handles only minpin_* codes.
 */
final class ErrorFactory
{
    public static function bookingNotFound(): WP_Error
    {
        return new WP_Error('minpin_booking_not_found', __('Booking not found.', 'minpin'), ['status' => 404]);
    }

    /** @param string[] $allowed */
    public static function invalidStatusTransition(string $from, string $to, array $allowed): WP_Error
    {
        return new WP_Error(
            'minpin_invalid_status_transition',
            /* translators: %1$s: old status, %2$s: new status */
            sprintf(__('Cannot transition from "%1$s" to "%2$s".', 'minpin'), $from, $to),
            ['status' => 400, 'from' => $from, 'to' => $to, 'allowed' => $allowed]
        );
    }

    /** @param array<int, array{reservation_id?: ?int, start_gmt: string, end_gmt: string}> $conflicts */
    public static function slotUnavailable(array $conflicts): WP_Error
    {
        return new WP_Error(
            'minpin_slot_unavailable',
            __('One or more requested slots are unavailable.', 'minpin'),
            ['status' => 409, 'conflicts' => $conflicts]
        );
    }

    public static function couponInvalid(string $reason = ''): WP_Error
    {
        return new WP_Error('minpin_coupon_invalid', $reason ?: __('Coupon is invalid.', 'minpin'), ['status' => 400]);
    }

    public static function couponExpired(): WP_Error
    {
        return new WP_Error('minpin_coupon_expired', __('Coupon has expired.', 'minpin'), ['status' => 400]);
    }

    public static function couponMaxUses(): WP_Error
    {
        return new WP_Error('minpin_coupon_max_uses', __('Coupon has reached its usage limit.', 'minpin'), ['status' => 409]);
    }

    public static function couponLocked(string $currentStatus): WP_Error
    {
        return new WP_Error(
            'minpin_coupon_locked',
            __('Coupon cannot be changed after booking is confirmed.', 'minpin'),
            ['status' => 409, 'current_status' => $currentStatus]
        );
    }

    /** What went wrong is for the log of the server: it may name tables, files and addresses. */
    public static function internal(string $code, \Throwable $e): WP_Error
    {
        Log::error(sprintf('MinPin: %s: %s in %s:%d', $code, $e->getMessage(), $e->getFile(), $e->getLine()));

        return new WP_Error($code, __('Something went wrong on our side. Please try again.', 'minpin'), ['status' => 500]);
    }

    public static function rateLimited(string $bucket, int $retryAfter): WP_Error
    {
        return new WP_Error(
            'minpin_rate_limited',
            __('Too many requests.', 'minpin'),
            ['status' => 429, 'retry_after' => $retryAfter, 'bucket' => $bucket]
        );
    }

    public static function slotBusy(): WP_Error
    {
        return new WP_Error(
            'minpin_slot_busy',
            __('The selected time is being booked right now. Please try again.', 'minpin'),
            ['status' => 409, 'retry_after' => 2]
        );
    }

    public static function forbidden(string $message = 'Forbidden.'): WP_Error
    {
        return new WP_Error('minpin_forbidden', $message, ['status' => 403]);
    }

    public static function insufficientCapability(string $requiredCap): WP_Error
    {
        return new WP_Error(
            'minpin_insufficient_capability',
            __('Insufficient capability.', 'minpin'),
            ['status' => 403, 'required_cap' => $requiredCap]
        );
    }

    public static function retentionRequired(string $retainedResource): WP_Error
    {
        return new WP_Error(
            'minpin_retention_required',
            __('Cannot delete; related records are subject to retention policy.', 'minpin'),
            ['status' => 409, 'retained_resource' => $retainedResource]
        );
    }

    /** @param int[] $blockingBookingIds */
    public static function customerHasBookings(array $blockingBookingIds): WP_Error
    {
        return new WP_Error(
            'minpin_customer_has_bookings',
            __('Customer has active bookings.', 'minpin'),
            ['status' => 409, 'blocking_booking_ids' => $blockingBookingIds]
        );
    }

    public static function idempotencyConflict(): WP_Error
    {
        return new WP_Error(
            'minpin_idempotency_conflict',
            'Idempotency-Key reused with a different request body.',
            ['status' => 422]
        );
    }

    public static function idempotencyInProgress(): WP_Error
    {
        return new WP_Error(
            'minpin_idempotency_in_progress',
            'A request with this Idempotency-Key is already being processed.',
            ['status' => 409]
        );
    }

    public static function invalidTimezone(string $provided): WP_Error
    {
        return new WP_Error(
            'minpin_invalid_timezone',
            sprintf('Invalid IANA timezone: %s', $provided),
            ['status' => 400, 'provided' => $provided]
        );
    }

    /** @param string[] $occurrences */
    public static function dstAmbiguous(array $occurrences): WP_Error
    {
        return new WP_Error(
            'minpin_dst_ambiguous',
            'Requested local time is ambiguous due to DST; pass disambiguation=earlier|later.',
            ['status' => 400, 'occurrences' => $occurrences]
        );
    }

    public static function dstNonExistent(): WP_Error
    {
        return new WP_Error(
            'minpin_dst_nonexistent',
            'Requested local time does not exist due to DST spring-forward.',
            ['status' => 400]
        );
    }

    public static function tokenInvalid(): WP_Error
    {
        return new WP_Error('minpin_token_invalid', __('Token is invalid.', 'minpin'), ['status' => 401]);
    }

    public static function tokenExpired(): WP_Error
    {
        return new WP_Error('minpin_token_expired', __('Token has expired.', 'minpin'), ['status' => 401]);
    }

    public static function tokenUsed(): WP_Error
    {
        return new WP_Error('minpin_token_used', __('Token has already been used.', 'minpin'), ['status' => 409]);
    }

    /** @param array<string, mixed> $data */
    public static function custom(string $code, string $message, int $status, array $data = []): \WP_Error
    {
        return new \WP_Error($code, $message, array_merge(['status' => $status], $data));
    }
}
