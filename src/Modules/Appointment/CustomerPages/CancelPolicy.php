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
     * The setting is on and the deadline of the first visit has not passed, whatever the status.
     *
     * @param Reservation[] $visits
     */
    public function isOpenFor(array $visits): bool
    {
        if (!$this->settings->isUserCanCancelBooking()) {
            return false;
        }

        $until = $this->until($visits);

        return $until === null || $until > $this->now();
    }

    /** The booking was open for cancelling online, and only the notice the business asks for has closed it. */
    public function isTooLate(Booking $booking): bool
    {
        $visits = $booking->getReservations();

        return $booking->getStatus()->isActive()
            && $this->settings->isUserCanCancelBooking()
            && $visits !== []
            && $this->until($visits) <= $this->now()
            && self::firstStart($visits) > $this->now();
    }

    /**
     * When cancelling online ends, on the clock of the visit: the one that starts first decides.
     *
     * @param Reservation[] $visits
     */
    public function until(array $visits): ?\DateTimeImmutable
    {
        return self::firstStart($visits)?->modify(sprintf('-%d hours', $this->settings->getCancelNoticeHours()));
    }

    /** @param Reservation[] $visits */
    private static function firstStart(array $visits): ?\DateTimeImmutable
    {
        $starts = array_map(static fn (Reservation $visit): \DateTimeImmutable => $visit->getStart()->getLocal(), $visits);

        return $starts === [] ? null : min($starts);
    }

    private function now(): \DateTimeImmutable
    {
        return $this->now !== null ? ($this->now)() : new \DateTimeImmutable('now');
    }
}
