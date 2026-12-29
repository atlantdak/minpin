<?php

declare(strict_types=1);

namespace MinPin\Core\Payments;

use MinPin\Core\Enums\PaymentStatus;

/** Payments MinPin only writes down: the money changes hands without it. The ids are kept with payments, never change them. */
final class OfflinePayments
{
    /** What a customer may choose in the booking form instead of paying online. */
    public const ON_SITE  = 'pay_on_site';
    public const TRANSFER = 'bank_transfer';

    /** What staff chooses from when it records money. */
    public const RECORDED = ['cash', 'card_on_site', self::TRANSFER];

    /** With the ids of payments made through the API. */
    private const ALL = [...self::RECORDED, self::ON_SITE, 'pay_at_office', 'manual'];

    public static function has(string $gateway): bool
    {
        return in_array($gateway, self::ALL, true);
    }

    public static function isOffline(Payment $payment): bool
    {
        return self::has($payment->getGateway()) && ($payment->getGatewayPaymentId() ?? '') === '';
    }

    /** The customer chose to pay later; no money has come yet. */
    public static function isPromise(Payment $payment): bool
    {
        return $payment->getStatus() === PaymentStatus::Pending
            && in_array($payment->getGateway(), [self::ON_SITE, self::TRANSFER], true);
    }
}
