<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Reminders;

use MinPin\Core\Log;
/**
 * One cron run: sends the emails before and after visits whose moment has come, until the time is
 * up. The next run continues; what is later than ReminderTiming::maxDelay() by then is left out.
 */
final class ReminderRunner
{
    private const BATCH = 20;

    private const FORMAT = 'Y-m-d H:i:s';

    /**
     * @param \Closure(): list<TimedEmail> $emails those switched on
     * @param \Closure(TimedEmail, int, int): ?bool $send booking id, reservation id → accepted by
     *        the mail server; null when there is nothing to send
     * @param \Closure(): \DateTimeImmutable $now
     * @param int $timeLimit seconds
     */
    public function __construct(
        private readonly VisitReminders $reminders,
        private readonly \Closure $emails,
        private readonly \Closure $send,
        private readonly \Closure $now,
        private readonly int $timeLimit = 20,
    ) {
    }

    /** @return int emails sent */
    public function run(): int
    {
        $stop = $this->now()->modify("+{$this->timeLimit} seconds");
        $sent = 0;
        foreach (($this->emails)() as $email) {
            $sent += $this->runOne($email, $stop);
        }

        return $sent;
    }

    private function runOne(TimedEmail $email, \DateTimeImmutable $stop): int
    {
        $now    = $this->now();
        $period = $email->timing->visitsDueAt($now);
        if ($period === null) {
            return 0;
        }
        // Never a reminder of a visit that has begun.
        $after = ($email->timing->isAfter ? $period[0] : max($period[0], $now))->format(self::FORMAT);
        $until = $period[1]->format(self::FORMAT);

        $sent   = 0;
        $cursor = [$after, 0];
        do {
            $visits = $this->reminders->waiting($email, $after, $until, $cursor[0], $cursor[1], self::BATCH);
            foreach ($visits as $visit) {
                if ($this->now() >= $stop) {
                    return $sent;
                }
                $cursor = [$visit['at'], $visit['id']];
                $at     = self::utc($visit['at']);
                if ($email->timing->isDue($at, $now) && $email->isFor($at, $visit['start_set_gmt'] === null ? null : self::utc($visit['start_set_gmt']))) {
                    $sent += $this->remind($email, $visit['id'], $visit['booking_id'], $visit['at']) ? 1 : 0;
                }
            }
        } while (count($visits) === self::BATCH);

        return $sent;
    }

    private function remind(TimedEmail $email, int $reservationId, int $bookingId, string $at): bool
    {
        $record = $this->reminders->claim($email, $bookingId, $reservationId, $at, $this->now()->format(self::FORMAT));
        if ($record === null) {
            return false;
        }
        $isAfter = $email->timing->isAfter;
        if (!$this->reminders->isOn($isAfter, $reservationId, $at) || (!$isAfter && self::utc($at) <= $this->now())) {
            $this->reminders->release($record);

            return false;
        }

        try {
            $accepted = ($this->send)($email, $bookingId, $reservationId);
        } catch (\Throwable $e) {
            // The email may have left before the error: the record stays "sending", never repeated.
            Log::error('MinPin: ' . $email->key . ' about visit ' . $reservationId . ' stopped: ' . $e->getMessage());

            return false;
        }
        if ($accepted === null) {
            $this->reminders->release($record);

            return false;
        }
        $this->reminders->finish($record, $accepted, $this->now()->format(self::FORMAT));

        return $accepted;
    }

    private function now(): \DateTimeImmutable
    {
        return ($this->now)()->setTimezone(new \DateTimeZone('UTC'));
    }

    private static function utc(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable($time, new \DateTimeZone('UTC'));
    }
}
