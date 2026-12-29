<?php

declare(strict_types=1);

namespace MinPin\Core\Contracts;

use MinPin\Core\Payments\Payment;

/**
 * A gateway whose payments differ from each other, for example a shop with several ways to pay.
 * Optional: what it says is shown with the payment on the page of the booking.
 */
interface DescribesPayment
{
    /** Where staff sees this payment; null when there is no such page or the current user may not open it. */
    public function paymentUrl(Payment $payment): ?string;

    /**
     * Whether a refund from MinPin sends the money back. False: refund() only records it, and the
     * person who makes the refund is told to return the money by hand.
     */
    public function returnsMoney(Payment $payment): bool;
}
