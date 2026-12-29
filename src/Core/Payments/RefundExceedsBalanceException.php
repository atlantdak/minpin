<?php

declare(strict_types=1);

namespace MinPin\Core\Payments;

/**
 * Thrown when a refund amount exceeds the remaining refundable balance.
 *
 * Spec §1.3 error: minpin_refund_exceeds_remaining (422).
 */
class RefundExceedsBalanceException extends \DomainException
{
    public function __construct(
        public readonly string $requested,
        public readonly string $remaining,
        string $message = '',
    ) {
        parent::__construct($message ?: sprintf(
            'Refund amount %s exceeds remaining refundable balance %s.',
            $requested,
            $remaining,
        ));
    }

    public static function forAmounts(string $requested, string $remaining): self
    {
        return new self($requested, $remaining);
    }
}
