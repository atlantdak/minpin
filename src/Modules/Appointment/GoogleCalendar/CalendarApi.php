<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\GoogleCalendar;

use MinPin\Core\Security\StoredSecret;

/** What MinPin asks of Google Calendar. https://developers.google.com/workspace/calendar/api/v3/reference */
final class CalendarApi
{
    private const API = 'https://www.googleapis.com/calendar/v3';

    public function __construct(
        private readonly CalendarAccounts $accounts,
        private readonly GoogleSignIn $signIn = new GoogleSignIn(),
    ) {
    }

    /** @param array<string, mixed> $account @return string the id of the new calendar */
    public function createCalendar(array $account, string $name): string
    {
        $made = $this->request($account, 'POST', '/calendars', ['summary' => $name]);
        $id   = $made['id'] ?? null;

        return is_string($id) && $id !== '' ? $id : throw new GoogleError('unavailable', true);
    }

    /** @param array<string, mixed> $account */
    public function deleteCalendar(array $account): void
    {
        $this->request($account, 'DELETE', '/calendars/' . rawurlencode((string) $account['calendar_id']));
    }

    /** @param array<string, mixed> $account @param array<string, mixed> $event */
    public function insertEvent(array $account, string $eventId, array $event): void
    {
        $this->request($account, 'POST', self::events((string) $account['calendar_id']), ['id' => $eventId] + $event);
    }

    /** @param array<string, mixed> $account @param array<string, mixed> $event */
    public function updateEvent(array $account, string $eventId, array $event): void
    {
        $this->request($account, 'PUT', self::events((string) $account['calendar_id']) . '/' . $eventId, $event);
    }

    /** @param array<string, mixed> $account */
    public function deleteEvent(array $account, string $calendarId, string $eventId): void
    {
        $this->request($account, 'DELETE', self::events($calendarId) . '/' . $eventId);
    }

    /**
     * When the person is busy in their main calendar. The calendar of MinPin is another one, so its
     * own events are never among these times.
     *
     * @param array<string, mixed> $account
     * @return list<array{int, int}> start and end, unix time
     */
    public function busy(array $account, \DateTimeImmutable $from, \DateTimeImmutable $to, int $timeout): array
    {
        $answer = $this->request($account, 'POST', '/freeBusy', [
            'timeMin' => $from->format('Y-m-d\TH:i:s\Z'),
            'timeMax' => $to->format('Y-m-d\TH:i:s\Z'),
            'items'   => [['id' => 'primary']],
        ], $timeout);
        $calendar = is_array($answer['calendars'] ?? null) ? reset($answer['calendars']) : null;
        if (!is_array($calendar) || ($calendar['errors'] ?? []) !== []) {
            throw new GoogleError('unavailable', true);
        }
        $periods = [];
        foreach ($calendar['busy'] ?? [] as $period) {
            $start = strtotime((string) ($period['start'] ?? ''));
            $end   = strtotime((string) ($period['end'] ?? ''));
            if ($start === false || $end === false) {
                throw new GoogleError('unavailable', true);
            }
            $periods[] = [$start, $end];
        }

        return $periods;
    }

    /** @param array<string, mixed> $account */
    public function token(array $account, bool $fresh = false, int $timeout = 10): string
    {
        $access = CalendarAccounts::access($account) ?? throw new GoogleError('lost');
        $keys   = GoogleClient::keys() ?? throw new GoogleError('no_keys');
        if ($access['client'] !== $keys['client']) {
            throw new GoogleError('off');
        }
        // The row may be older than a token another request has got.
        $kept = $fresh ? null : json_decode(StoredSecret::decrypt((string) ($this->accounts->find((int) $account['id'])['token'] ?? '')), true);
        if (is_array($kept) && $kept['until'] > time() && $kept['of'] === hash('sha256', $access['refresh'])) {
            return $kept['token'];
        }
        $new = $this->signIn->refresh($access['refresh'], $timeout);
        $this->accounts->note($account, ['token' => StoredSecret::encrypt((string) wp_json_encode([
            'token' => $new['token'],
            'until' => time() + $new['seconds'] - 60,
            'of'    => hash('sha256', $access['refresh']),
        ]))]);

        return $new['token'];
    }

    /**
     * @param array<string, mixed> $account
     * @param array<string, mixed>|null $body
     * @return array<string, mixed>
     */
    private function request(array $account, string $method, string $path, ?array $body = null, int $timeout = 10): array
    {
        $args = $body === null ? [] : ['body' => (string) wp_json_encode($body)];
        for ($fresh = false; ; $fresh = true) {
            $response = GoogleHttp::send($method, self::API . $path, $args + ['headers' => [
                'Authorization' => 'Bearer ' . $this->token($account, $fresh, $timeout),
                'Content-Type'  => 'application/json',
            ]], $timeout);
            // The token may have been revoked before its time: one more try with a new one.
            if ($response['status'] !== 401 || $fresh) {
                break;
            }
        }
        if ($response['status'] >= 200 && $response['status'] < 300) {
            return $response['data'];
        }

        $error   = is_array($response['data']['error'] ?? null) ? $response['data']['error'] : [];
        $reasons = array_merge(
            array_column(is_array($error['errors'] ?? null) ? $error['errors'] : [], 'reason'),
            array_column(is_array($error['details'] ?? null) ? $error['details'] : [], 'reason'),
        );
        $is = static fn (string ...$any): bool => array_intersect($any, $reasons) !== [];

        throw match (true) {
            $is('rateLimitExceeded', 'userRateLimitExceeded', 'quotaExceeded')     => new GoogleError('limit', true),
            $is('accessNotConfigured', 'SERVICE_DISABLED')                         => new GoogleError('api_off'),
            $is('insufficientPermissions', 'ACCESS_TOKEN_SCOPE_INSUFFICIENT')      => new GoogleError('scopes'),
            $response['status'] === 401                                            => new GoogleError('revoked'),
            $response['status'] === 403                                            => new GoogleError('forbidden'),
            in_array($response['status'], [404, 410], true)                        => new GoogleError('missing'),
            $response['status'] === 409                                            => new GoogleError('duplicate'),
            default                                                                => new GoogleError("refused {$response['status']}"),
        };
    }

    private static function events(string $calendarId): string
    {
        return '/calendars/' . rawurlencode($calendarId) . '/events';
    }
}
