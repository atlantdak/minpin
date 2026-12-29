<?php

declare(strict_types=1);

namespace MinPin\Core\Payments;

/**
 * Thrown when attempting to refund a payment that is not in 'completed' status.
 *
 * Spec §1.3: refunds require payment.status == 'completed'.
 */
class RefundPaymentNotCompletedException extends \DomainException
{
    public function __construct(
        public readonly string $actualStatus,
        string $message = '',
    ) {
        parent::__construct($message ?: sprintf(
            'Cannot refund a payment in status "%s". Payment must be completed.',
            $actualStatus,
        ));
    }

    public static function forStatus(string $status): self
    {
        return new self($status);
    }
}
