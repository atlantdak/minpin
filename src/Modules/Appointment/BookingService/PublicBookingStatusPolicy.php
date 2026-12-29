<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\BookingService;

use MinPin\Core\Payments\PublicGatewayPolicy;
use MinPin\Core\ValueObjects\Money;
use MinPin\Modules\Appointment\Enums\BookingStatus;
use MinPin\Modules\Appointment\Enums\ConfirmationMode;
use MinPin\Modules\Appointment\SettingsAdapter;

/**
 * Initial status for a booking created through the public path.
 *
 * `payment` mode: a free booking is confirmed; with an active public gateway the booking waits
 * for the money until its deadline (D10); without one it degrades to a manual-like `pending`
 * with no deadline and asks the caller to log a warning (design §0.1).
 */
final class PublicBookingStatusPolicy
{
    public function __construct(
        private readonly SettingsAdapter $settings,
        private readonly ?PublicGatewayPolicy $gateways = null,
    ) {
    }

    public function resolve(Money $total): PublicBookingStatusDecision
    {
        return match ($this->settings->getConfirmationMode()) {
            ConfirmationMode::Auto   => new PublicBookingStatusDecision(BookingStatus::Confirmed, false),
            ConfirmationMode::Manual => new PublicBookingStatusDecision(BookingStatus::Pending, false),
            ConfirmationMode::Payment => $this->resolvePaymentMode($total),
        };
    }

    private function resolvePaymentMode(Money $total): PublicBookingStatusDecision
    {
        if ($total->isZero() || !$total->isPositive()) {
            return new PublicBookingStatusDecision(BookingStatus::Confirmed, false);
        }

        if ($this->gateways?->hasAny() === true) {
            return new PublicBookingStatusDecision(BookingStatus::Pending, false, $this->settings->getPendingPaymentMinutes());
        }

        return new PublicBookingStatusDecision(BookingStatus::Pending, true);
    }
}

final class PublicBookingStatusDecision
{
    public function __construct(
        public readonly BookingStatus $status,
        public readonly bool $degradedPaymentWarning,
        /** Minutes the customer has to pay; null when no payment is awaited. */
        public readonly ?int $paymentDueMinutes = null,
    ) {
    }
}
