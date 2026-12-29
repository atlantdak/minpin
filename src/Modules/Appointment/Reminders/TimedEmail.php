<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Reminders;

use MinPin\Modules\Appointment\Entities\Reservation;
use MinPin\WordPress\Emails\CustomNotification;
use MinPin\WordPress\Emails\NotificationChannels;

/** A notification that goes out some time before or after a visit, as the owner has set it. */
final class TimedEmail
{
    public function __construct(
        /** EmailDefinition::$key */
        public readonly string $key,
        public readonly ReminderTiming $timing,
        /** When it was switched on: what was due earlier is never sent. Null: before this was kept. */
        public readonly ?\DateTimeImmutable $since = null,
        /** Null: one of MinPin's own, for the customer about any visit. */
        public readonly ?CustomNotification $custom = null,
    ) {
    }

    /** @param \DateTimeImmutable|null $setAt when the visit got its time */
    public function isFor(\DateTimeImmutable $visit, ?\DateTimeImmutable $setAt): bool
    {
        return $this->timing->wasSetInTime($visit, $setAt)
            && ($this->since === null || $this->timing->due($visit) > $this->since);
    }

    /** Every employee gets one about their own visits. */
    public function isPerEmployee(): bool
    {
        return $this->custom?->audience === 'employee';
    }

    /** Whether a booking without the email of its customer gets none. */
    public function needsCustomerEmail(): bool
    {
        return $this->custom === null
            || ($this->custom->audience === 'customer' && $this->custom->channel === NotificationChannels::EMAIL);
    }

    /**
     * The visits it belongs to: before a visit the first one of every day, after it the one that
     * ends last. The same rule as in VisitReminders::waiting().
     *
     * @param iterable<Reservation> $visits all of a booking
     * @return list<Reservation>
     */
    public function subjects(iterable $visits): array
    {
        $isAfter = $this->timing->isAfter;
        $moment  = static fn (Reservation $visit): array => [($isAfter ? $visit->getEnd() : $visit->getStart())->getUtc(), $visit->getId()];
        $visits  = $this->suitable($visits);
        usort($visits, static fn (Reservation $a, Reservation $b): int => ($isAfter ? -1 : 1) * ($moment($a) <=> $moment($b)));

        $first = [];
        foreach ($visits as $visit) {
            $first[$this->groupOf($visit)] ??= $visit;
        }

        return array_values($first);
    }

    /**
     * What it tells about when it belongs to this visit.
     *
     * @param iterable<Reservation> $visits all of the booking
     * @return list<Reservation> empty: the visit is no longer there
     */
    public function about(iterable $visits, int $reservationId): array
    {
        $visits = $this->suitable($visits);
        foreach ($visits as $subject) {
            if ($subject->getId() === $reservationId) {
                return array_values(array_filter($visits, fn (Reservation $visit): bool => $this->groupOf($visit) === $this->groupOf($subject)));
            }
        }

        return [];
    }

    /**
     * @param iterable<Reservation> $visits
     * @return list<Reservation>
     */
    private function suitable(iterable $visits): array
    {
        $out = [];
        foreach ($visits as $visit) {
            if ($this->custom === null || $this->custom->suits($visit)) {
                $out[] = $visit;
            }
        }

        return $out;
    }

    /** Visits of one group share one notification. */
    private function groupOf(Reservation $visit): string
    {
        return ($this->timing->isAfter ? '' : $visit->getStart()->getLocal()->format('Y-m-d'))
            . ($this->isPerEmployee() ? '|' . $visit->getEmployeeId() : '');
    }
}
