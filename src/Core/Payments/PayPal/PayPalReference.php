<?php

declare(strict_types=1);

namespace MinPin\Core\Payments\PayPal;

/**
 * What we write into custom_id: whose payment or refund it is. The letters in front
 * tell it from the bare booking numbers of payments made before.
 */
final class PayPalReference
{
    public function __construct(
        public readonly int $paymentId,
        public readonly string $bookingUid,
        public readonly ?int $refundId = null,
    ) {
    }

    public static function parse(mixed $customId): ?self
    {
        if (!is_string($customId) || preg_match('/^minpin-([1-9]\d{0,18})-([A-Za-z0-9-]{1,64}?)(?:-r([1-9]\d{0,18}))?$/D', $customId, $m) !== 1) {
            return null;
        }

        return new self((int) $m[1], $m[2], isset($m[3]) ? (int) $m[3] : null);
    }

    public function __toString(): string
    {
        return "minpin-{$this->paymentId}-{$this->bookingUid}" . ($this->refundId !== null ? "-r{$this->refundId}" : '');
    }
}
