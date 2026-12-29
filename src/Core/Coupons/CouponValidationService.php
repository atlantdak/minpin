<?php

declare(strict_types=1);

namespace MinPin\Core\Coupons;

use MinPin\Core\DateTime\SiteClock;
use MinPin\Modules\Appointment\Entities\CouponData;

class CouponValidationService
{
    public function __construct(
        private readonly CouponDirectory $repo,
        private readonly SiteClock $clock = new SiteClock(),
    ) {
    }

    /**
     * @param int[]   $serviceIds
     * @param ?string $visitDate  site-local Y-m-d; null while the visit has no date yet
     * @param list<array{service_id: int, date: ?string}> $visits several services booked together; replaces
     *        $serviceIds and $visitDate. The coupon is valid when it covers at least one of them.
     */
    public function validate(string $code, array $serviceIds, ?string $email, ?string $visitDate = null, array $visits = []): CouponValidationResult
    {
        if ($visits !== []) {
            $serviceIds = array_column($visits, 'service_id');
        }
        $code   = strtoupper(trim($code));
        $coupon = $this->repo->findByCode($code);
        if ($coupon === null) {
            return CouponValidationResult::failure('minpin_coupon_invalid', __('Coupon code is invalid.', 'minpin'));
        }

        // Expiration check — CouponData uses Y-m-d in $expirationDate.
        // Same rule as CouponRepository::isValid(): the expiry day itself, at the site, still counts.
        if ($coupon->expirationDate !== null) {
            if ($coupon->expirationDate < $this->clock->today()) {
                return CouponValidationResult::failure('minpin_coupon_expired', __('Coupon has expired.', 'minpin'));
            }
        }

        // Usage limit check (usageLimit = 0 means unlimited)
        if ($coupon->usageLimit > 0 && $coupon->usageCount >= $coupon->usageLimit) {
            return CouponValidationResult::failure('minpin_coupon_max_uses', __('Coupon usage limit reached.', 'minpin'));
        }

        // Scope by service_ids (empty = applies to all)
        $scope   = $coupon->serviceIds;
        if ($scope !== [] && array_intersect($scope, $serviceIds) === []) {
            return CouponValidationResult::failure('minpin_coupon_invalid', __('Coupon does not apply to selected services.', 'minpin'));
        }

        $covers = array_map(
            static fn (array $visit): bool => ($scope === [] || in_array($visit['service_id'], $scope, true))
                && self::coversDate($coupon, $visit['date']),
            $visits,
        );
        if ($visits === [] ? !self::coversDate($coupon, $visitDate) : !in_array(true, $covers, true)) {
            return CouponValidationResult::failure('minpin_coupon_invalid', __('Coupon does not apply to the selected date.', 'minpin'));
        }

        // Determine which service ids this coupon actually applies to
        $applies = $scope === [] ? $serviceIds : array_values(array_intersect($scope, $serviceIds));

        return CouponValidationResult::success(
            $coupon->amount,
            $coupon->type, // 'percentage' or 'fixed' — real CouponData field name
            $applies,
            $covers,
        );
    }

    /** A visit without a date yet is not refused for it. */
    private static function coversDate(CouponData $coupon, ?string $date): bool
    {
        return $date === null
            || (($coupon->minDate === null || $date >= $coupon->minDate) && ($coupon->maxDate === null || $date <= $coupon->maxDate));
    }
}
