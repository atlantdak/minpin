<?php

declare(strict_types=1);

namespace MinPin\Core\Coupons;

final class CouponValidationResult
{
    /**
     * @param int[]      $appliesTo
     * @param list<bool> $covers    for each visit asked about, whether the coupon discounts it
     */
    public function __construct(
        public readonly bool $isValid,
        public readonly ?string $discount = null,
        public readonly ?string $discountType = null,
        public readonly array $appliesTo = [],
        public readonly ?string $errorCode = null,
        public readonly ?string $errorMessage = null,
        public readonly array $covers = [],
    ) {}

    /**
     * @param int[]      $appliesTo
     * @param list<bool> $covers
     */
    public static function success(string $discount, string $discountType, array $appliesTo, array $covers = []): self
    {
        return new self(true, $discount, $discountType, $appliesTo, covers: $covers);
    }

    public static function failure(string $code, string $message): self
    {
        return new self(false, errorCode: $code, errorMessage: $message);
    }
}
