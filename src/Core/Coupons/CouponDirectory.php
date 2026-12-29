<?php

declare(strict_types=1);

namespace MinPin\Core\Coupons;

use MinPin\Modules\Appointment\Repositories\CouponRepository;
use MinPin\Modules\Appointment\Entities\CouponData;

/**
 * What the coupon controllers and services may do with coupons: everything but counting a
 * use, which belongs to the booking write path. Storage is CouponRepository's.
 */
class CouponDirectory
{
    public function __construct(private readonly CouponRepository $coupons)
    {
    }

    public function findById(int $id): ?CouponData
    {
        return $this->coupons->findById($id);
    }

    public function findByCode(string $code): ?CouponData
    {
        return $this->coupons->findByCode($code);
    }

    /**
     * @param array<string, mixed> $filters
     * @return CouponData[]
     */
    public function findAll(array $filters = []): array
    {
        return $this->coupons->findAll($filters);
    }

    /** @param array<string, mixed> $filters */
    public function count(array $filters = []): int
    {
        return $this->coupons->count($filters);
    }

    public function save(CouponData $coupon): CouponData
    {
        return $this->coupons->save($coupon);
    }

    public function delete(CouponData $coupon): void
    {
        $this->coupons->delete($coupon);
    }
}
