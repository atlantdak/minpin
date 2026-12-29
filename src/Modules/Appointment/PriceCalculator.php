<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment;

use MinPin\Core\ValueObjects\Money;
use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Entities\CouponData;
use MinPin\Modules\Appointment\Repositories\CouponRepository;
use MinPin\Modules\Appointment\Entities\Reservation;
use MinPin\Modules\Appointment\Entities\Service;
use MinPin\Modules\Appointment\Enums\DepositType;
use MinPin\Modules\Appointment\Repositories\ServiceEmployeeRepository;

class PriceCalculator
{
    public function __construct(
        private readonly ServiceEmployeeRepository $serviceEmployeeRepo,
        private readonly CouponRepository $couponAdapter,
        private readonly SettingsAdapter $settings,
    ) {
    }

    public function calculateReservationPrice(Service $service, int $employeeId, int $capacity): Money
    {
        return $service->getEffectivePrice($employeeId, $capacity);
    }

    /**
     * @param Reservation[] $reservations
     * @param Service[] $services Indexed by service ID
     */
    public function applyDiscounts(
        Booking $booking,
        array $reservations,
        ?CouponData $coupon,
        array $services,
    ): void {
        $currency = $this->settings->getCurrency();
        $decimals = $this->settings->getDecimalsCount();
        $bookingTotal = Money::zero($currency);
        $bookingDiscount = Money::zero($currency);

        // Index services by ID
        $serviceMap = [];
        foreach ($services as $service) {
            $serviceMap[$service->getId()] = $service;
        }

        // A fixed amount is taken off the booking once: what one visit does not use is left for the next.
        $left = $coupon !== null && $coupon->isFixed() ? Money::from($coupon->amount, $currency) : null;

        foreach ($reservations as $reservation) {
            $service = $serviceMap[$reservation->getServiceId()] ?? null;
            $resPrice = Money::from($reservation->getPrice()->getAmount(), $currency);

            // Calculate discount
            $discount = Money::zero($currency);
            if ($coupon !== null && $service !== null) {
                if ($this->couponAdapter->appliesToVisit($coupon, $reservation->getServiceId(), $reservation->getStart()->getUtc())) {
                    $discount = $left !== null
                        ? $this->minMoney($left, $resPrice)
                        : $this->couponAdapter->calculateDiscount($coupon, $resPrice);
                    $left = $left?->subtract($discount);
                }
            }

            $totalPrice = $resPrice->subtract($discount);
            if ($totalPrice->isNegative()) {
                $totalPrice = Money::zero($currency);
            }

            // Calculate deposit from discounted total
            $depositAmount = Money::zero($currency);
            if ($service !== null && $service->getDepositType()->isEnabled()) {
                $depositAmount = $this->calculateDeposit($service, $totalPrice, $decimals);
            }

            $reservation->setDiscount($discount);
            $reservation->setTotalPrice($totalPrice);
            $reservation->setDepositAmount($depositAmount);

            $bookingTotal = $bookingTotal->add($totalPrice);
            $bookingDiscount = $bookingDiscount->add($discount);
        }

        $booking->setTotal($bookingTotal);
        $booking->setDiscount($bookingDiscount);
    }

    private function calculateDeposit(Service $service, Money $totalPrice, int $decimals): Money
    {
        $currency = $totalPrice->getCurrency();

        return match ($service->getDepositType()) {
            DepositType::Fixed => $this->minMoney(
                Money::from($service->getDepositAmount()->getAmount(), $currency),
                $totalPrice,
            ),
            DepositType::Percentage => $totalPrice->multiply(
                bcdiv($service->getDepositAmount()->getAmount(), '100', 4)
            ),
            DepositType::Disabled => Money::zero($currency),
        };
    }

    private function minMoney(Money $a, Money $b): Money
    {
        return bccomp($a->getAmount(), $b->getAmount(), 2) <= 0 ? $a : $b;
    }
}
