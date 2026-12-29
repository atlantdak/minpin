<?php

declare(strict_types=1);

namespace MinPin\Core\Contracts;

use MinPin\Core\Payments\IntentResult;
use MinPin\Core\Payments\PaymentEvent;
use MinPin\Core\Payments\Payment;
use MinPin\Core\Payments\RefundResult;
use MinPin\Core\ValueObjects\Money;

/**
 * Action contract for a payment gateway.
 *
 * Spec §4.4: Gateway actions (create_intent, handle_webhook, refund) are separated
 * from metadata (getId, getName, etc.) which lives on PaymentGatewayDescriptor.
 *
 * A concrete gateway typically implements BOTH interfaces:
 *   class StripeGateway implements PaymentGatewayInterface, PaymentGatewayDescriptor { ... }
 *
 * GatewayRegistry::register() enforces the intersection type.
 *
 * @see PaymentGatewayDescriptor
 */
interface PaymentGatewayInterface
{
    /**
     * Create a payment intent with the gateway for a pending payment row.
     *
     * Called after COMMIT, never under a row lock. The gateway must receive our payment id twice
     *: as the idempotency key, so a repeated call creates no second attempt, and in the
     * metadata, so the webhook finds the payment even when the gateway's id was never stored.
     *
     * @param Payment       $payment The pending payment entity (already persisted — has an id).
     * @param array{booking_uid?: string, items?: list<array{code: string, name: string, amount: string, deposit: bool}>, last_visit_end?: int, payment_code?: string, return_url?: string} $options
     *                               booking_uid: goes into the metadata as well. items: what is paid, for a receipt
     *                               (PaymentItems). last_visit_end: a Unix time. The others: AcceptsPaymentCode, PaysOnAnotherPage.
     *
     * @throws \MinPin\Core\Payments\GatewayRejectedException the gateway answered: nothing was created.
     *         Any other exception means the outcome is unknown and the payment stays pending.
     */
    public function createIntent(Payment $payment, array $options = []): IntentResult;

    /**
     * Parse and verify an incoming webhook payload from the gateway.
     *
     * The controller passes the RAW request body bytes and the gateway's signature header.
     * HMAC/signature verification MUST be performed against the raw bytes — NOT a re-encoded
     * JSON array — to prevent signature bypass via key-ordering or whitespace differences.
     * On verification failure the gateway MUST throw; the controller maps any exception to 400.
     *
     * The gateway is responsible for JSON-decoding $rawBody internally if needed.
     *
     * @param string $rawBody         Raw HTTP request body bytes (e.g. PHP's php://input content).
     * @param string $signatureHeader Raw value of the gateway's signature header (e.g. Stripe-Signature).
     *
     * @return ?PaymentEvent null for a genuine event that is not about our payments; it is
     *                       acknowledged and dropped. A gateway that sets PaymentEvent::setDetails()
     *                       has the amount, currency, booking and mode compared with our payment.
     */
    public function handleWebhook(string $rawBody, string $signatureHeader): ?PaymentEvent;

    /**
     * Issue a refund against a completed payment.
     *
     * @param Payment     $payment The completed payment to refund.
     * @param Money       $amount  Partial or full refund amount.
     * @param string|null $reason  Optional human-readable reason.
     * @param int|null    $refundId Our refund row, stored before the call. A repeated call with the
     *                              same id must return the refund made before, not make another.
     *
     * @throws \MinPin\Core\Payments\GatewayRejectedException the gateway answered: no money moves.
     *         Any other exception means the outcome is unknown and the refund stays pending.
     */
    public function refund(Payment $payment, Money $amount, ?string $reason = null, ?int $refundId = null): RefundResult;
}
