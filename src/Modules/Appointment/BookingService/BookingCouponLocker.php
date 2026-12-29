<?php

declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.

namespace MinPin\Modules\Appointment\BookingService;

use MinPin\Modules\Appointment\Enums\BookingStatus;
use MinPin\Modules\Appointment\Exceptions\CouponLockedException;

/**
 * Guards coupon changes on a booking based on the current booking status.
 *
 * Staff may add, change or remove a coupon until the visit is over; a finished or refunded booking
 * keeps its price. The write pipeline gives the old coupon its use back and counts the new one.
 *
 * Locking rule:
 *  - LOCKED when status ∈ {Completed, NoShow, Refunded}
 *  - MUTABLE when status ∈ {Draft, Pending, OnHold, Confirmed, Failed, Cancelled}
 *  - Noop (same coupon id) is always permitted regardless of status.
 *
 * Note: this class enforces the *business* rule — it does NOT hold transient
 * DB locks. Actual DB-level race protection is handled by the transaction +
 * coupon usage counter increment in the write pipeline.
 *
 */
final class BookingCouponLocker
{
    /**
     * Statuses in which the coupon field may be changed.
     * All other statuses are considered "committed" and lock the coupon.
     */
    private const MUTABLE_STATUSES = [
        BookingStatus::Draft,
        BookingStatus::Pending,
        BookingStatus::OnHold,
        BookingStatus::Confirmed,
        BookingStatus::Failed,
        BookingStatus::Cancelled,
    ];

    /**
     * Assert that the coupon field is mutable given the booking's current status.
     *
     * A change where old and new coupon ids are identical is a noop and is
     * always permitted regardless of status.
     *
     * @param BookingStatus $currentStatus Current booking status.
     * @param int|null      $oldCouponId   Coupon id currently on the booking (null = none).
     * @param int|null      $newCouponId   Coupon id from the incoming request (null = remove).
     *
     * @throws CouponLockedException when a real change is attempted on a locked booking.
     */
    public function ensureCouponMutable(
        BookingStatus $currentStatus,
        ?int $oldCouponId,
        ?int $newCouponId,
    ): void {
        // No actual change — always allowed.
        if ($oldCouponId === $newCouponId) {
            return;
        }

        if (!in_array($currentStatus, self::MUTABLE_STATUSES, strict: true)) {
            throw CouponLockedException::forStatus($currentStatus);
        }
    }
}
