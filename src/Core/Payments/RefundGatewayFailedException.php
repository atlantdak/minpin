<?php

declare(strict_types=1);

namespace MinPin\Core\Payments;

/**
 * Thrown when the gateway->refund() call fails.
 *
 * Spec §1.3 error: minpin_refund_gateway_failed (502).
 */
class RefundGatewayFailedException extends \RuntimeException
{
    /** The connection broke: the refund may have been made. It stays pending. */
    public bool $outcomeUnknown = false;

    public static function fromThrowable(\Throwable $e, bool $outcomeUnknown = false): self
    {
        $self = new self(sprintf('Gateway refund failed: %s', $e->getMessage()), 0, $e);
        $self->outcomeUnknown = $outcomeUnknown;

        return $self;
    }
}
