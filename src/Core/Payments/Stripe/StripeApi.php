<?php

declare(strict_types=1);

namespace MinPin\Core\Payments\Stripe;

/**
 * The four Stripe calls we make. Objects come back as decoded arrays.
 *
 * Every method throws GatewayRejectedException when Stripe answered that nothing was done, and
 * any other exception when the outcome is unknown.
 */
interface StripeApi
{
    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function createPaymentIntent(array $params, string $idempotencyKey): array;

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function createRefund(array $params, string $idempotencyKey): array;

    /** @return array<string, mixed> */
    public function cancelPaymentIntent(string $paymentIntentId): array;

    /** @return list<array<string, mixed>> the refunds of a payment intent, newest first */
    public function listRefunds(string $paymentIntentId): array;
}
