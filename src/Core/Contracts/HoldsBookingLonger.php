<?php

declare(strict_types=1);

namespace MinPin\Core\Contracts;

use MinPin\Core\Payments\Payment;

/**
 * A gateway whose money may take longer than the deadline of the settings, for example a bank
 * transfer. An unpaid booking is not cancelled while such a payment is open and its time has not
 * passed. Optional: other gateways keep the deadline of the settings.
 */
interface HoldsBookingLonger
{
    /**
     * Seconds since the start of the payment. 0 = no more than usual, for example a card payment of
     * the same gateway. Asked again about every half an hour, only about pending and processing payments.
     */
    public function holdSeconds(Payment $payment): int;
}
