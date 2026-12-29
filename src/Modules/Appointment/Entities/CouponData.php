<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Entities;

final class CouponData
{
    public function __construct(
        public readonly int $id,
        public readonly string $code,
        public readonly string $description,
        public readonly string $type,
        public readonly string $amount,
        public readonly ?string $expirationDate,
        public readonly array $serviceIds,
        public readonly ?string $minDate,
        public readonly ?string $maxDate,
        public readonly int $usageLimit,
        public readonly int $usageCount,
        public readonly bool $isPublic,
        /** Read only: whether its code can be redeemed. CouponRepository::save() decides it. */
        public readonly bool $isRedeemable = true,
    ) {
    }

    public function isPercentage(): bool
    {
        return $this->type === 'percentage';
    }

    public function isFixed(): bool
    {
        return $this->type === 'fixed';
    }
}
