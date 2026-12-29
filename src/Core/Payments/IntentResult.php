<?php

declare(strict_types=1);

namespace MinPin\Core\Payments;

/**
 * Value object returned by PaymentGatewayInterface::createIntent().
 *
 * Spec §4.4: Plain DTO — immutable, no business logic.
 *
 * @see \MinPin\Core\Contracts\PaymentGatewayInterface::createIntent()
 */
final class IntentResult
{
    /**
     * @param int                  $paymentId        MinPin payment row id (already persisted).
     * @param string               $gatewayIntentId  Gateway-side intent/charge identifier
     *                                               (e.g. Stripe PaymentIntent id "pi_xxx").
     * @param array<string, mixed> $clientData       Data to pass to the frontend SDK
     *                                               (e.g. {client_secret: "pi_xxx_secret_yyy"} for Stripe.js).
     * @param array<string, string> $notes           Kept with the payment for later checks, never sent to the
     *                                               browser (Payment::getGatewayNote()).
     * @param ?PaymentEvent $event                   What has already happened to the money, when the service told
     *                                               it at once. As from handleWebhook(), setDetails() included:
     *                                               without details it is not believed.
     */
    public function __construct(
        public readonly int $paymentId,
        public readonly string $gatewayIntentId,
        public readonly array $clientData,
        public readonly array $notes = [],
        public readonly ?PaymentEvent $event = null,
    ) {}
}
