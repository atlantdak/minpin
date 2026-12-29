<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Exceptions;

use MinPin\Modules\Appointment\Enums\BookingStatus;

/**
 * Thrown by {@see BookingCouponLocker::ensureCouponMutable()} when a coupon
 * change is attempted on a booking whose status no longer permits it.
 *
 * Carries the current booking status for REST 409 conversion via
 * ErrorFactory::couponLocked().
 *
 * @see /wp-content/plugins/minpin/src/WordPress/Rest/ErrorFactory.php
 */
final class CouponLockedException extends \RuntimeException
{
    public function __construct(
        private readonly string $bookingStatus,
        string $message = '',
        ?\Throwable $previous = null,
    ) {
        parent::__construct(
            $message !== '' ? $message
                : sprintf('Coupon cannot be changed once booking is in "%s" status.', $bookingStatus),
            0,
            $previous,
        );
    }

    public function getBookingStatus(): string
    {
        return $this->bookingStatus;
    }

    public static function forStatus(BookingStatus $status): self
    {
        return new self($status->value);
    }
}
