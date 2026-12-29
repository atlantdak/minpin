<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\CustomerPages;

use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Entities\Reservation;

/** The booking the visitor of this request has a link to; the shortcodes print it. */
final class LinkedBooking
{
    /** After the last visit: long enough for a receipt or a question, not for ever. */
    private const WORKS_AFTER_VISIT = 90 * 86400;

    private bool $isFound = false;
    private ?Booking $booking = null;

    /**
     * @param \Closure(int): ?Booking                $find
     * @param (\Closure(): \DateTimeImmutable)|null $now
     */
    public function __construct(private readonly \Closure $find, private readonly ?\Closure $now = null)
    {
    }

    /**
     * null for a broken, foreign and missing booking alike. The booking must carry the uid of the
     * link: the number alone may be the number of another booking.
     */
    public function of(DirectLink $link): ?Booking
    {
        $booking = $link->id > 0 ? ($this->find)($link->id) : null;

        return $booking !== null && hash_equals($booking->getUid(), $link->uid) ? $booking : null;
    }

    /** Counted from the last visit as it is now: a link sent long ago works until a rescheduled visit too. */
    public function isExpired(Booking $booking): bool
    {
        $ends = array_map(static fn (Reservation $visit): int => $visit->getEnd()->getUtc()->getTimestamp(), $booking->getReservations());
        if ($ends === []) {
            $created = strtotime((string) $booking->getDateCreatedGmt() . ' UTC');
            if ($booking->getDateCreatedGmt() === null || $created === false) {
                return false;
            }
            $ends = [$created];
        }
        $now = $this->now !== null ? ($this->now)()->getTimestamp() : time();

        return $now > max($ends) + self::WORKS_AFTER_VISIT;
    }

    public function current(): ?Booking
    {
        if (!$this->isFound) {
            // phpcs:ignore WordPress.Security.NonceVerification -- A link from an email: its token is checked instead.
        $link          = DirectLink::fromQuery(wp_unslash($_GET));
            $booking       = $link !== null ? $this->of($link) : null;
            $this->booking = $booking !== null && !$this->isExpired($booking) ? $booking : null;
            $this->isFound = true;
        }

        return $this->booking;
    }
}
