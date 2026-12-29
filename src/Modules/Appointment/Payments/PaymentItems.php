<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Payments;

use MinPin\Core\ValueObjects\Money;
use MinPin\Modules\Appointment\Entities\Booking;

/**
 * What a payment is for, line by line: services that make receipts ask for it. The lines always add
 * up to the sum paid, so a coupon or a part of a deposit is spread over them.
 *
 * @phpstan-type Item array{code: string, name: string, amount: string, deposit: bool}
 */
final class PaymentItems
{
    /** @param \Closure(int): string $serviceName */
    public function __construct(private readonly \Closure $serviceName)
    {
    }

    /** @return list<Item> code: the id of the service; deposit: only a part of its price is paid now */
    public function of(Booking $booking, Money $amount): array
    {
        $isDeposit = $amount->equals(BookingPayability::required($booking)) && !$amount->equals($booking->getTotal());
        $items     = [];
        foreach ($booking->getReservations() as $visit) {
            $price   = $visit->getTotalPrice()->getAmount();
            $part    = $isDeposit ? BookingPayability::requiredFor($visit) : $price;
            $items[] = [
                'code'    => (string) $visit->getServiceId(),
                'name'    => ($this->serviceName)($visit->getServiceId()),
                'amount'  => $part,
                'deposit' => bccomp($part, $price, 2) < 0,
            ];
        }

        return self::share($items, $amount->getAmount());
    }

    /**
     * The same lines for another sum, for example for a partial refund. Not a cent is lost.
     *
     * @param list<Item> $items
     * @return list<Item> without the lines that get nothing
     */
    public static function share(array $items, string $amount): array
    {
        $sum = '0';
        foreach ($items as $item) {
            $sum = bcadd($sum, $item['amount'], 2);
        }
        if ($items !== [] && bccomp($sum, '0', 2) === 0) {
            return [['amount' => $amount] + $items[0]];
        }

        $before = '0';
        $given  = '0';
        $shared = [];
        foreach ($items as $item) {
            $before = bcadd($before, $item['amount'], 2);
            $upTo   = bcdiv(bcmul($before, $amount, 4), $sum, 2);
            $part   = bcsub($upTo, $given, 2);
            $given  = $upTo;
            if (bccomp($part, '0', 2) > 0) {
                $shared[] = ['amount' => $part] + $item;
            }
        }

        return $shared;
    }
}
