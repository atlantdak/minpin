<?php

declare(strict_types=1);

namespace MinPin\Core\Payments;

/**
 * An earlier refund of the same payment was sent to the gateway and its outcome is not known yet.
 * Repeating it with its own amount finishes it; another amount has to wait.
 */
class RefundInProgressException extends \RuntimeException
{
    public function __construct(public readonly string $pendingAmount)
    {
        parent::__construct(sprintf('A refund of %s for this payment is still being processed.', $pendingAmount));
    }
}
