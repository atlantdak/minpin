<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\GoogleCalendar;

/** How a connection is doing, in words. */
final class CalendarStatus
{
    public function __construct(
        private readonly CalendarAccounts $accounts,
        private readonly CalendarEvents $events,
        private readonly BusyTimes $busy,
    ) {
    }

    /**
     * @return array{ready: bool, connected: bool, email: string, read_busy: bool, status: string,
     *     tone: string, note: string, reconnect: bool, can_retry: bool}
     *     ready: the keys are entered; note: about the busy time
     */
    public function of(int $employeeId): array
    {
        $account   = $this->accounts->of($employeeId);
        $connected = $account !== null && (string) $account['access'] !== '';
        $counts    = $connected ? $this->events->counts((int) $account['id']) : ['waiting' => 0, 'failed' => 0];
        $putOff    = $connected ? $this->events->putOff((int) $account['id']) : null;
        $problem   = (string) ($account['problem'] ?? '');
        $reason    = $problem === '' ? '' : GoogleError::describe($problem);
        $hasStop   = !in_array($problem, ['', 'busy_scope'], true);
        $isFinal   = in_array($problem, GoogleError::FINAL, true);
        // Somebody has pressed "Try again", or the pause is over.
        $isTrying  = $hasStop && !$isFinal && (string) ($account['next_try_gmt'] ?? '') <= CalendarAccounts::now();
        [$status, $tone] = match (true) {
            !$connected && $problem !== '' => [$reason, 'error'],
            !$connected                    => [__('Google Calendar is not connected.', 'minpin'), 'neutral'],
            $isTrying                      => [__('Google is being asked again.', 'minpin'), 'info'],
            $hasStop && !$isFinal          => [self::nextTry($reason, (string) $account['next_try_gmt']), 'warning'],
            $hasStop                       => [$reason, 'error'],
            $counts['failed'] > 0          => [
                /* translators: %d: how many visits. */
                sprintf(_n('%d visit did not get into the calendar.', '%d visits did not get into the calendar.', $counts['failed'], 'minpin'), $counts['failed']),
                'error',
            ],
            $putOff !== null               => [self::nextTry(GoogleError::describe($putOff['error']), $putOff['next_try_gmt']), 'warning'],
            (string) $account['calendar_id'] === '' => [__('The calendar is being set up.', 'minpin'), 'info'],
            $counts['waiting'] > 0         => [__('Visits are being sent to the calendar.', 'minpin'), 'info'],
            default                        => [
                /* translators: %s: a date and time. */
                sprintf(__('All visits are in the calendar. Last checked: %s.', 'minpin'), self::moment((string) $account['checked_gmt'])),
                'success',
            ],
        };

        return [
            'ready'     => GoogleClient::keys() !== null,
            'connected' => $connected,
            'email'     => $connected ? (string) (CalendarAccounts::access($account)['email'] ?? '') : '',
            'read_busy' => $connected && (bool) $account['read_busy'],
            'status'    => $status,
            'tone'      => $tone,
            'note'      => $connected ? $this->note($account) : '',
            'reconnect' => $connected && $isFinal,
            'can_retry' => $connected && !$isFinal && !$isTrying && ($hasStop || $counts['failed'] > 0 || $putOff !== null),
        ];
    }

    /** @param array<string, mixed> $account */
    private function note(array $account): string
    {
        if ($account['problem'] === 'busy_scope') {
            return GoogleError::describe('busy_scope');
        }
        $since = $account['read_busy'] ? $this->busy->staleSince((int) $account['id']) : null;

        return match ($since) {
            null    => '',
            ''      => __('The busy time has not been read from Google yet, so it does not close anything.', 'minpin'),
            /* translators: %s: a date and time. */
            default => sprintf(__('The busy time from Google is not being updated. What was read last, %s, stays in force.', 'minpin'), self::moment($since)),
        };
    }

    private static function nextTry(string $reason, string $utc): string
    {
        /* translators: 1: the reason, a sentence, 2: a date and time. */
        return sprintf(__('%1$s The next try: %2$s.', 'minpin'), $reason, self::moment($utc));
    }

    public static function moment(string $utc): string
    {
        return (string) wp_date(get_option('date_format', 'Y-m-d') . ' ' . get_option('time_format', 'H:i'), (int) strtotime($utc . ' UTC'));
    }
}
