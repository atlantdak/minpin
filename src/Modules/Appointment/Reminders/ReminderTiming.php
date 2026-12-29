<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Reminders;

/**
 * When an email about the time of a visit goes out: so many hours before its start or, with
 * $isAfter, after its end. Whole days are days of the site's calendar, so "24 hours before" a
 * visit at 10:00 is 10:00 the day before, also when the clocks change in between; the remaining
 * hours are real hours.
 *
 * With $sendAt the email waits for this time of the day the moment falls on. When that is on the
 * wrong side of the visit, it is the day before (or, after the visit, the next one).
 */
final class ReminderTiming
{
    public const DEFAULT_HOURS = 24;

    public const MAX_HOURS = 720;

    /** Seconds. Longer after the moment, an email is not worth sending any more. */
    private const MAX_DELAY = 3 * 3600;

    private readonly int $days;

    private readonly int $hours;

    /** @param string|null $sendAt "18:00" in the time of the site */
    public function __construct(
        int $hours,
        private readonly \DateTimeZone $siteZone,
        private readonly ?string $sendAt = null,
        public readonly bool $isAfter = false,
    ) {
        $hours       = min(max(1, $hours), self::MAX_HOURS);
        $this->days  = intdiv($hours, 24);
        $this->hours = $hours % 24;
    }

    /**
     * The moment to send, in UTC.
     *
     * @param \DateTimeImmutable $visit the start of the visit; its end for an email after it
     */
    public function due(\DateTimeImmutable $visit): \DateTimeImmutable
    {
        $moment = $this->shift($visit, $this->isAfter ? 1 : -1);
        if ($this->sendAt === null) {
            return $moment;
        }

        $due = $moment->setTimezone($this->siteZone)->modify($this->sendAt);
        if ($this->isAfter && $due <= $visit) {
            $due = $due->modify('+1 day');
        } elseif (!$this->isAfter && $due >= $visit) {
            $due = $due->modify('-1 day');
        }

        return self::utc($due);
    }

    /** The other way round: the visit whose email goes out at this moment, in UTC, if no time of day is set. */
    public function startDueAt(\DateTimeImmutable $moment): \DateTimeImmutable
    {
        // Hours first: the inverse of due().
        return self::utc(self::hours($moment, ($this->isAfter ? -1 : 1) * $this->hours)
            ->setTimezone($this->siteZone)
            ->modify(sprintf('%+d days', ($this->isAfter ? -1 : 1) * $this->days)));
    }

    /**
     * Between which moments the visits are whose email may be due now; isDue() has the last word.
     *
     * @return array{\DateTimeImmutable, \DateTimeImmutable}|null null: nothing can be due now
     */
    public function visitsDueAt(\DateTimeImmutable $now): ?array
    {
        $since = $now->modify("-{$this->maxDelay()} seconds");
        if ($this->sendAt === null) {
            return [$this->startDueAt($since), $this->startDueAt($now)];
        }

        $today = $now->setTimezone($this->siteZone)->modify($this->sendAt);
        $last  = $today <= $now ? $today : $today->modify('-1 day');

        return $last > $since ? [$this->startDueAt($now->modify('-2 days')), $this->startDueAt($now->modify('+2 days'))] : null;
    }

    public function isDue(\DateTimeImmutable $visit, \DateTimeImmutable $now): bool
    {
        $due = $this->due($visit);

        return $due <= $now && $due->modify("+{$this->maxDelay()} seconds") > $now;
    }

    /**
     * How many seconds late an email may still go out: WP-Cron waits for a visitor of the
     * site. Before a visit never more than half of the time left to it.
     */
    public function maxDelay(): int
    {
        return $this->isAfter || $this->sendAt !== null
            ? self::MAX_DELAY
            : min(self::MAX_DELAY, intdiv(($this->days * 24 + $this->hours) * 3600, 2));
    }

    /** A visit booked or moved after its moment gets no email. */
    public function wasSetInTime(\DateTimeImmutable $visit, ?\DateTimeImmutable $setAt): bool
    {
        return $setAt === null || $setAt <= $this->due($visit);
    }

    private function shift(\DateTimeImmutable $time, int $sign): \DateTimeImmutable
    {
        return self::hours(
            $time->setTimezone($this->siteZone)->modify(sprintf('%+d days', $sign * $this->days)),
            $sign * $this->hours,
        );
    }

    /** In UTC: "+1 hour" on a local time may land in the hour the clocks skip. */
    private static function hours(\DateTimeImmutable $time, int $hours): \DateTimeImmutable
    {
        return self::utc($time)->modify(sprintf('%+d hours', $hours));
    }

    private static function utc(\DateTimeImmutable $time): \DateTimeImmutable
    {
        return $time->setTimezone(new \DateTimeZone('UTC'));
    }
}
