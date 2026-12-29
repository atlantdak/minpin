<?php

declare(strict_types=1);

namespace MinPin\Core\Payments;

/**
 * Thrown when a refund amount is non-positive, non-numeric, or otherwise invalid.
 *
 * Spec §1.3 error: minpin_invalid_refund_amount (400).
 */
class RefundInvalidAmountException extends \DomainException
{
    public function __construct(
        public readonly string $amount,
        string $message = '',
    ) {
        parent::__construct($message ?: sprintf(
            'Invalid refund amount: "%s". Amount must be a positive numeric string.',
            $amount,
        ));
    }

    public static function nonPositive(string $amount): self
    {
        return new self($amount);
    }
}
