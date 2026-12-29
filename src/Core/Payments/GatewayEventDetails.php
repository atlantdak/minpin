<?php

declare(strict_types=1);

namespace MinPin\Core\Payments;

use MinPin\Core\ValueObjects\Money;

/**
 * What a verified gateway event says about the object behind it. PaymentService compares it with
 * our payment before it believes the event. Not stored as such.
 */
final class GatewayEventDetails
{
    /**
     * @param string  $gateway          gateway id
     * @param string  $gatewayPaymentId the gateway's id of the payment ("pi_…")
     * @param string  $mode             ReportsGatewayMode::LIVE | TEST
     * @param ?Money  $amount           captured or refunded sum
     * @param ?string $bookingUid       from the metadata we sent; null when the object carries none
     * @param string  $gatewayRefundId  refund events: the gateway's id of the refund
     * @param ?int    $refundId         refund events: our refund row, when the refund is ours
     * @param ?string $payee            the account that got the money, when the gateway names it; it must be
     *                                  the one noted on our payment (Payment::getGatewayNote('payee'))
     * @param string  $captureId        the gateway's id of the money movement, when it is not the payment id
     * @param ?int    $heldUntil        payment_authorized: when the hold ends by itself, a Unix time
     */
    public function __construct(
        public readonly string $gateway,
        public readonly string $gatewayPaymentId,
        public readonly string $mode,
        public readonly ?Money $amount = null,
        public readonly ?string $bookingUid = null,
        public readonly string $gatewayRefundId = '',
        public readonly ?int $refundId = null,
        public readonly ?string $payee = null,
        public readonly string $captureId = '',
        public readonly ?int $heldUntil = null,
    ) {
    }
}
