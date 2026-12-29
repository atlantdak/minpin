<?php

declare(strict_types=1);

namespace MinPin\Core\Contracts;

use MinPin\Core\Payments\Payment;
use MinPin\Core\Payments\PaymentEvent;

/**
 * A gateway where the customer only approves the payment and the money moves when our server asks
 * for it. Until then a pending payment of such a gateway holds no money.
 */
interface CapturesOnServer
{
    /**
     * Reads the payment at the gateway and compares it with ours. Moves nothing.
     *
     * @return ?PaymentEvent what has already happened to the money; null when it can be captured now
     *
     * @throws \MinPin\Core\Payments\PaymentNotApprovedException the customer has not approved it yet
     * @throws \MinPin\Core\Payments\GatewayRejectedException it can never be captured, or is not what we asked for.
     *         Any other exception means the gateway could not be asked.
     */
    public function checkApproved(Payment $payment, string $bookingUid): ?PaymentEvent;

    /**
     * Takes the money. A repeated call returns the first result and never takes it twice.
     *
     * @throws \MinPin\Core\Payments\GatewayRejectedException the gateway answered: no money moved.
     *         Any other exception means the outcome is unknown.
     */
    public function capture(Payment $payment, string $bookingUid): PaymentEvent;
}
