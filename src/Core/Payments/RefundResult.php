<?php

declare(strict_types=1);

namespace MinPin\Core\Payments;

/**
 * Value object returned by PaymentGatewayInterface::refund().
 *
 * Spec §4.4: Plain DTO — immutable, no business logic.
 *
 * `status` is the gateway's initial status for the refund:
 *   - 'completed' — synchronous gateway; funds already returned.
 *   - 'pending'   — async gateway; refund will be confirmed via webhook.
 *
 * @see \MinPin\Core\Contracts\PaymentGatewayInterface::refund()
 */
final class RefundResult
{
    /**
     * @param string               $gatewayRefundId  Gateway-side refund identifier (e.g. Stripe "re_xxx").
     * @param string               $status           'pending' | 'completed'
     * @param array<string, mixed> $raw              Raw gateway response payload (for audit log / metadata).
     */
    public function __construct(
        public readonly string $gatewayRefundId,
        public readonly string $status,
        public readonly array $raw,
    ) {}
}
