<?php

declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.

namespace MinPin\Modules\Appointment\GoogleCalendar;

use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Core\Database\NamedLock;
use MinPin\WordPress\Brand\Brand;

/**
 * Brings the events in Google in line with the bookings.
 *
 * Nobody tells it what has changed: each run compares every event with its visits, so a missed
 * hook, a lost answer or an hour without Google are all repaired by the next run. An event has an
 * id of ours before it is sent, so sending it twice does not make two.
 */
final class CalendarSync
{
    /** Minutes to the next try after each failure in a row; the last one goes on. */
    private const PAUSES   = [1, 5, 15, 60, 180, 360];
    private const ATTEMPTS = 20;
    /** Failures in a row after which Google is thought to be down. */
    private const DOWN     = 3;

    /** Seconds one run may take. */
    private const BUDGET = 20;
    private const PORTION = 50;

    private float $until = 0.0;
    private int $failures = 0;
    private bool $asked = false;

    public function __construct(
        private readonly DataStoreInterface $store,
        private readonly CalendarAccounts $accounts,
        private readonly CalendarEvents $events,
        private readonly CalendarApi $api,
        private readonly BusyTimes $busy,
        private readonly CalendarConnection $connection,
        private readonly string $lock,
    ) {
    }

    /** The name of the lock is for the whole MySQL server, so it has to be this site's own. */
    public static function lockName(string $prefix): string
    {
        return 'minpin_google_calendar_' . substr(md5((defined('DB_NAME') ? (string) DB_NAME : '') . '|' . $prefix), 0, 12);
    }

    /** @return bool whether there is more to do right away */
    public function run(): bool
    {
        // Two runs at once would both send what is waiting.
        if (!NamedLock::isTaken($this->store->rawQueryOrFail('SELECT GET_LOCK(%s, %d) AS taken', [$this->lock, 0])[0]['taken'] ?? null)) {
            return false;
        }
        $this->until = microtime(true) + self::BUDGET;
        $isMore      = false;
        try {
            foreach ($this->accounts->connected() as $account) {
                if ($this->isLate()) {
                    return true;
                }
                $isMore = $this->serve($account) || $isMore;
            }
        } finally {
            $this->store->rawQueryOrFail('SELECT RELEASE_LOCK(%s) AS freed', [$this->lock]);
        }

        return $isMore;
    }

    /** @param array<string, mixed> $account */
    private function serve(array $account): bool
    {
        $employeeId = (int) $account['employee_id'];
        if ($employeeId !== CalendarAccounts::SHARED && $this->store->get('minpin_employees', $employeeId) === null) {
            $this->connection->disconnect($account);

            return false;
        }
        if ((string) $account['next_try_gmt'] > CalendarAccounts::now() || in_array($account['problem'], GoogleError::FINAL, true)) {
            return false;
        }
        $this->failures = 0;
        $this->asked    = false;
        try {
            // Once a day even with nothing to send: a lost access has to show before it is missed.
            if (!in_array($account['problem'], ['', 'busy_scope'], true) || (string) $account['checked_gmt'] <= CalendarAccounts::now(-DAY_IN_SECONDS)) {
                $this->api->token($account, true);
                $this->asked = true;
            }
            if ((string) $account['calendar_id'] === '') {
                $account = $this->makeCalendar($account);
            }
            $isMore = $this->sendAll($account);
            if ($account['read_busy']) {
                $this->asked = true;
                try {
                    $this->busy->prepare($account);
                } catch (GoogleError $e) {
                    if ($e->reason !== 'busy_scope') {
                        throw $e;
                    }
                }
            }
            if ($this->asked) {
                $this->accounts->works($this->accounts->find((int) $account['id']) ?? $account);
            }

            return $isMore;
        } catch (GoogleError $e) {
            $this->accounts->note($account, [
                'problem'      => $e->reason,
                'next_try_gmt' => CalendarAccounts::now($e->retryAfter ?? ($e->temporary ? 5 * MINUTE_IN_SECONDS : HOUR_IN_SECONDS)),
            ]);

            return false;
        }
    }

    /** @param array<string, mixed> $account @return array<string, mixed> */
    private function makeCalendar(array $account): array
    {
        $site = trim(html_entity_decode((string) get_option('blogname', ''), ENT_QUOTES));
        $id   = $this->api->createCalendar($account, mb_substr($site === '' ? Brand::name() : "{$site} – " . Brand::name(), 0, 200));
        $this->accounts->note($account, ['calendar_id' => $id]);
        $this->asked = true;

        return ['calendar_id' => $id] + $account;
    }

    /** @param array<string, mixed> $account */
    private function sendAll(array $account): bool
    {
        $isMore = $this->events->addMissing($account, 200);
        foreach (array_chunk($this->events->toCompare((int) $account['id']), self::PORTION) as $ids) {
            foreach ($this->events->withVisits($ids) as $event) {
                if ($this->isLate()) {
                    return true;
                }
                $this->compare($account, $event);
            }
        }

        return $isMore;
    }

    /** @param array<string, mixed> $account @param array<string, mixed> $event */
    private function compare(array $account, array $event): void
    {
        $body  = EventText::of($event, (int) $account['employee_id'] === CalendarAccounts::SHARED);
        $hash  = $body === null ? 'none' : md5((string) wp_json_encode($body));
        $known = (string) $event['calendar_id'] !== '';
        if ($body === null && !$known) {
            $this->events->remove((int) $event['id']);
            return;
        }
        if ($hash === $event['sent'] && $event['calendar_id'] === $account['calendar_id']) {
            // Changed and changed back before it was sent.
            if ($event['status'] !== CalendarEvents::READY) {
                $this->events->save((int) $event['id'], self::done($hash));
            }
            return;
        }
        $isNew = $hash !== $event['tried'];
        if (!$isNew && ($event['status'] === CalendarEvents::FAILED || (string) $event['next_try_gmt'] > CalendarAccounts::now())) {
            return;
        }
        $this->events->save((int) $event['id'], ['tried' => $hash, 'status' => CalendarEvents::WAITING] + ($isNew ? ['attempts' => 0, 'error' => '', 'next_try_gmt' => null] : []));
        try {
            $this->send($account, $event, $body, $hash);
            $this->failures = 0;
            $this->asked    = true;
        } catch (GoogleError $e) {
            if ($e->isOfAccount() || $e->reason === 'limit') {
                throw $e;
            }
            $attempts = $isNew ? 1 : (int) $event['attempts'] + 1;
            $goesOn   = $e->temporary && $attempts < self::ATTEMPTS;
            $this->events->save((int) $event['id'], [
                'status'       => $goesOn ? CalendarEvents::WAITING : CalendarEvents::FAILED,
                'error'        => $e->reason,
                'attempts'     => $attempts,
                'next_try_gmt' => $goesOn ? CalendarAccounts::now(self::PAUSES[min($attempts, count(self::PAUSES)) - 1] * MINUTE_IN_SECONDS) : null,
            ]);
            if ($e->temporary && ++$this->failures >= self::DOWN) {
                throw $e;
            }
        }
    }

    /**
     * @param array<string, mixed> $account
     * @param array<string, mixed> $event
     * @param array<string, mixed>|null $body null: delete
     */
    private function send(array $account, array $event, ?array $body, string $hash): void
    {
        $id      = (int) $event['id'];
        $eventId = (string) $event['event_id'];
        if ($body === null) {
            try {
                $this->api->deleteEvent($account, (string) $event['calendar_id'], $eventId);
            } catch (GoogleError $e) {
                if ($e->reason !== 'missing') {
                    throw $e;
                }
            }
            $this->events->remove($id);
            return;
        }
        if ($event['calendar_id'] === $account['calendar_id'] && $event['sent'] !== '') {
            try {
                $this->api->updateEvent($account, $eventId, $body);
                $this->events->save($id, self::done($hash));
                return;
            } catch (GoogleError $e) {
                if ($e->reason !== 'missing') {
                    throw $e;
                }
                if ($event['end_utc'] <= CalendarAccounts::now()) {
                    // The person has tidied up the past.
                    $this->events->remove($id);
                    return;
                }
                $eventId = CalendarEvents::newId();
            }
        } elseif ($event['calendar_id'] !== $account['calendar_id'] && $event['calendar_id'] !== '') {
            $eventId = CalendarEvents::newId();
        }
        $this->events->save($id, ['calendar_id' => $account['calendar_id'], 'event_id' => $eventId, 'sent' => '']);
        try {
            $this->api->insertEvent($account, $eventId, $body);
        } catch (GoogleError $e) {
            if ($e->reason === 'missing') {
                // The person has deleted the calendar: the next run makes another one and fills it.
                $this->accounts->note($account, ['calendar_id' => '']);
                throw new GoogleError('gone', true, MINUTE_IN_SECONDS);
            }
            if ($e->reason !== 'duplicate') {
                throw $e;
            }
            // The answer to an earlier try was lost on the way.
            $this->api->updateEvent($account, $eventId, $body);
        }
        $this->events->save($id, self::done($hash));
    }

    /** @return array<string, mixed> */
    private static function done(string $hash): array
    {
        return ['sent' => $hash, 'tried' => $hash, 'status' => CalendarEvents::READY, 'error' => '', 'attempts' => 0, 'next_try_gmt' => null];
    }

    private function isLate(): bool
    {
        return microtime(true) >= $this->until;
    }
}
