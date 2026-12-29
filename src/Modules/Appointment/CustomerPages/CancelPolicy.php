<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\CustomerPages;

use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Entities\Reservation;
use MinPin\Modules\Appointment\SettingsAdapter;

/** Whether the customer may cancel a booking without the business. */
final class CancelPolicy
{
    /** @param (\Closure(): \DateTimeImmutable)|null $now null → the current moment */
    public function __construct(
        private readonly SettingsAdapter $settings,
        private readonly ?\Closure $now = null,
    ) {
    }

    public function allows(Booking $booking): bool
    {
        $visits = $booking->getReservations();

        return $booking->getStatus()->isActive() && $visits !== [] && $this->isOpenFor($visits);
    }

    /**
     * The setting is on and none of the visits has started, whatever the status.
     *
     * @param Reservation[] $visits
     */
    public function isOpenFor(array $visits): bool
    {
        if (!$this->settings->isUserCanCancelBooking()) {
            return false;
        }

        $now = $this->now !== null ? ($this->now)() : new \DateTimeImmutable('now');
        foreach ($visits as $visit) {
            if ($visit->getStart()->getUtc() <= $now) {
                return false;
            }
        }

        return true;
    }
}
