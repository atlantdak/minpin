<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails;

use MinPin\Core\Payments\Payment;

/** What emails tell about a booking and the booking itself does not hold. */
final class BookingLookups
{
    /**
     * @param \Closure(int): float $netPaid booking id → paid minus refunded
     * @param \Closure(int): list<Payment> $payments booking id → its payments
     * @param \Closure(string): string $paymentMethod gateway id → name people know
     * @param \Closure(int): string $couponCode coupon id → code, '' when it is gone
     * @param (\Closure(string): string)|null $instructions gateway id → what the site owner wrote for its customers
     */
    public function __construct(
        private readonly \Closure $netPaid,
        private readonly \Closure $payments,
        private readonly \Closure $paymentMethod,
        private readonly \Closure $couponCode,
        private readonly ?\Closure $instructions = null,
    ) {
    }

    public function netPaid(int $bookingId): float
    {
        return ($this->netPaid)($bookingId);
    }

    /** @return list<Payment> */
    public function payments(int $bookingId): array
    {
        return ($this->payments)($bookingId);
    }

    public function paymentMethod(string $gateway): string
    {
        return ($this->paymentMethod)($gateway);
    }

    public function instructions(string $gateway): string
    {
        return $this->instructions !== null ? ($this->instructions)($gateway) : '';
    }

    public function couponCode(int $couponId): string
    {
        return ($this->couponCode)($couponId);
    }
}
