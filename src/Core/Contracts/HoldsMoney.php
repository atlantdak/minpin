<?php

declare(strict_types=1);

namespace MinPin\Core\Contracts;

use MinPin\Core\Payments\Payment;
use MinPin\Core\Payments\PaymentEvent;
use MinPin\Core\ValueObjects\Money;

/**
 * A gateway that can hold money on the card and take it later. It tells about a hold with the
 * event `payment_authorized` and GatewayEventDetails::$heldUntil. A hold confirms the booking, but
 * is not income until captureHeld().
 *
 * Both methods are called for a payment in the status Authorized, never under a database lock, and
 * may be repeated after a lost answer: look first at what has already happened.
 *
 * They return `payment_captured` or `payment_voided` with details, as from handleWebhook(); null when
 * the service has only accepted the request and the event comes later.
 *
 * @see \MinPin\Modules\Appointment\Payments\HeldPayments
 */
interface HoldsMoney
{
    /**
     * Takes the money; what is above $amount goes back to the customer.
     *
     * @throws \MinPin\Core\Payments\GatewayRejectedException the service refused: the hold is as it was
     */
    public function captureHeld(Payment $payment, Money $amount): ?PaymentEvent;

    /**
     * Gives the whole hold back.
     *
     * @throws \MinPin\Core\Payments\GatewayRejectedException the service refused: the hold is as it was
     */
    public function releaseHeld(Payment $payment): ?PaymentEvent;
}
