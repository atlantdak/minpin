<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\GoogleCalendar;

/** Connecting a Google account and letting it go. */
final class CalendarConnection
{
    public function __construct(
        private readonly CalendarAccounts $accounts,
        private readonly CalendarApi $api,
        private readonly GoogleSignIn $signIn = new GoogleSignIn(),
    ) {
    }

    /** The person came back from Google's page with a code. */
    public function connect(int $employeeId, bool $readBusy, #[\SensitiveParameter] string $code, string $state): void
    {
        $access  = $this->signIn->exchange($code, $state);
        $sealed  = CalendarAccounts::sealed($access);
        $old     = $this->accounts->of($employeeId);
        $was     = $old === null ? null : CalendarAccounts::access($old);
        $isSame  = $was !== null && $was['person'] !== '' && $was['person'] === $access['person'] && $was['client'] === $access['client'];
        if ($was !== null && !$isSame) {
            // Another Google account: the calendar in the first one would never change again.
            $this->disconnect($old);
        }
        $hasBusy = in_array(GoogleSignIn::BUSY_SCOPE, $access['scopes'], true);
        $this->accounts->save($employeeId, [
            'access'       => $sealed,
            'token'        => '',
            'read_busy'    => (int) ($readBusy && $hasBusy),
            'problem'      => $readBusy && !$hasBusy ? 'busy_scope' : '',
            'next_try_gmt' => null,
            'checked_gmt'  => CalendarAccounts::now(),
        ]);
    }

    /**
     * Deletes the calendar of MinPin in Google, takes the access back and forgets all that is stored.
     * Here it always succeeds.
     *
     * @param array<string, mixed> $account
     * @return string|null what Google has not confirmed: 'calendar' | 'access'
     */
    public function disconnect(array $account): ?string
    {
        $access  = CalendarAccounts::access($account);
        $problem = null;
        if ((string) $account['calendar_id'] !== '') {
            try {
                $this->api->deleteCalendar($account);
            } catch (GoogleError $e) {
                $problem = $e->reason === 'missing' ? null : 'calendar';
            }
        }
        $this->accounts->remove((int) $account['id']);
        // Google takes back every right the person gave to the app, so not while something else needs them.
        $isTaken = $access !== null
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- The constant starts with minpin_.
            && !apply_filters(GoogleClient::IN_USE_FILTER, false, $access['client'], $access['person'])
            && $this->signIn->revoke($access['refresh']);
        if (!$isTaken) {
            $problem ??= 'access';
        }

        return $problem;
    }

    /** Whether a calendar is connected with this Google account; person is '' when it is not known. */
    public function uses(string $client, string $person): bool
    {
        foreach ($this->accounts->connected() as $account) {
            $access = CalendarAccounts::access($account);
            if ($access !== null && $access['client'] === $client && in_array($person, ['', $access['person']], true)) {
                return true;
            }
        }

        return false;
    }
}
