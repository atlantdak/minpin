<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Reminders;

use MinPin\Core\ActivityLog\ActivityLogger;
use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\WordPress\Emails\BookingEmails;
use MinPin\WordPress\Emails\EmailCatalog;
use MinPin\WordPress\Emails\EmailDefinition;
use MinPin\WordPress\Emails\NotificationChannels;

/** What staff see about the emails of one booking: the sent ones, those still to come, and what can be sent again. */
final class BookingEmailsReport
{
    /** Codes of EmailSender: who got the email, and whether it went out. */
    private const NOTES = [
        'email_sent_customer'   => ['customer', true],
        'email_failed_customer' => ['customer', false],
        'email_resent_customer' => ['customer', true],
        'email_sent_employee'   => ['employee', true],
        'email_failed_employee' => ['employee', false],
        'email_sent_admin'      => ['admin', true],
        'email_failed_admin'    => ['admin', false],
        'email_sent_copy'       => ['copy', true],
        'email_failed_copy'     => ['copy', false],
        'email_sent_address'    => ['address', true],
        'email_failed_address'  => ['address', false],
        // To whom, the note itself says.
        'channel_sent'          => [null, true],
        'channel_failed'        => [null, false],
    ];

    private const HISTORY = 500;

    /**
     * @param \Closure(): list<TimedEmail> $timed those switched on
     * @param \Closure(): \DateTimeImmutable $now
     * @param \Closure(int): string $employeeAddress '' when there is none
     */
    public function __construct(
        private readonly ActivityLogger $activity,
        private readonly DataStoreInterface $store,
        private readonly VisitReminders $reminders,
        private readonly \Closure $timed,
        private readonly \Closure $now,
        private readonly \Closure $employeeAddress,
        private readonly EmailCatalog $catalog = new EmailCatalog(),
    ) {
    }

    /** @return list<array{email: string, label: string, audience: string, sent: bool, at_gmt: string}> the latest first */
    public function sent(int $bookingId): array
    {
        $out = [];
        foreach ($this->activity->getLogsFor('booking', $bookingId, self::HISTORY) as $row) {
            $values = json_decode((string) ($row['new_values'] ?? ''), true);
            $note   = is_array($values) ? $values['note'] ?? null : null;
            $kind   = is_array($note) ? self::NOTES[$note['code'] ?? ''] ?? null : null;
            if ($kind === null) {
                continue;
            }
            $key   = (string) ($note['params']['email'] ?? '');
            $out[] = [
                'email'    => $key,
                'label'    => $this->catalog->get($key)->label ?? $key,
                'audience' => $kind[0] ?? (string) ($note['params']['audience'] ?? 'customer'),
                'sent'     => $kind[1],
                'at_gmt'   => self::iso(self::utc((string) $row['created_at'])),
            ];
        }

        return $out;
    }

    /** @return list<array{email: string, label: string, at_gmt: string}> the next one first */
    public function planned(Booking $booking): array
    {
        $setAt = array_column($this->store->query('minpin_reservations', ['booking_id' => (int) $booking->getId()]), 'start_set_gmt', 'id');
        $now   = ($this->now)();

        $out = [];
        foreach (($this->timed)() as $email) {
            $isAfter = $email->timing->isAfter;
            if (!VisitReminders::suits($isAfter, $booking->getStatus()) || ($email->needsCustomerEmail() && $booking->getCustomerEmail() === '')) {
                continue;
            }
            foreach ($email->subjects($booking->getReservations()) as $visit) {
                if ($email->isPerEmployee() && $email->custom?->channel === NotificationChannels::EMAIL && ($this->employeeAddress)($visit->getEmployeeId()) === '') {
                    continue;
                }
                $moment = ($isAfter ? $visit->getEnd() : $visit->getStart())->getUtc();
                $id     = (int) $visit->getId();
                $set    = $setAt[$id] ?? null;
                $due    = $email->timing->due($moment);
                if (
                    // A little late is not too late: the cron may not have run yet.
                    ($due > $now || $email->timing->isDue($moment, $now))
                    && ($isAfter || $moment > $now)
                    && $email->isFor($moment, $set === null ? null : self::utc((string) $set))
                    && !$this->reminders->hasRecord($email, (int) $booking->getId(), $id, $moment->format('Y-m-d H:i:s'))
                ) {
                    $out[] = ['email' => $email->key, 'label' => $this->catalog->get($email->key)->label ?? $email->key, 'at_gmt' => self::iso($due)];
                }
            }
        }
        usort($out, static fn (array $a, array $b): int => $a['at_gmt'] <=> $b['at_gmt']);

        return $out;
    }

    /** The confirmation that can be sent to the customer again; null: there is nothing to confirm any more. */
    public function confirmation(Booking $booking): ?EmailDefinition
    {
        $key = BookingEmails::confirmationOf($booking);
        if ($key === null || !is_email($booking->getCustomerEmail())) {
            return null;
        }
        $now = ($this->now)();
        foreach ($booking->getReservations() as $visit) {
            if ($visit->getEnd()->getUtc() > $now) {
                return $this->catalog->get($key);
            }
        }

        return null;
    }

    private static function utc(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable($time, new \DateTimeZone('UTC'));
    }

    private static function iso(\DateTimeImmutable $time): string
    {
        return $time->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
