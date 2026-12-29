<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\GoogleCalendar;

use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Modules\Appointment\Scope\BookingScopeSource;
use MinPin\WordPress\Brand\Brand;
use MinPin\WordPress\Rest\AuditPipelineStage;
use MinPin\WordPress\Rest\CapChecker;

/**
 * minpin/v1/google-calendar: the calendars of employees, and the shared one under the number 0.
 *
 * Whose calendar a person may connect follows from whose card they may change: everybody's for
 * those who manage employees without limits, their own for an employee. The shared one gets the
 * visits of all, so it is for a site administrator.
 */
final class CalendarController
{
    public function __construct(
        private readonly DataStoreInterface $store,
        private readonly CalendarAccounts $accounts,
        private readonly CalendarEvents $events,
        private readonly CalendarConnection $connection,
        private readonly CalendarStatus $status,
        private readonly BusyTimes $busy,
        private readonly BookingScopeSource $scope,
        private readonly CapChecker $caps,
        private readonly AuditPipelineStage $audit,
        private readonly GoogleSignIn $signIn = new GoogleSignIn(),
    ) {
    }

    public function register_routes(): void
    {
        $id  = ['id' => ['type' => 'integer', 'minimum' => 0, 'required' => true]];
        $may = fn (\WP_REST_Request $request): bool => $this->may((int) $request->get_param('id'));
        $one = '/google-calendar/employees/(?P<id>\d+)';
        $this->route($one, 'GET', $this->state(...), $may, $id);
        $this->route($one . '/connect', 'POST', $this->start(...), $may, $id + ['busy' => ['type' => 'boolean', 'default' => false]]);
        $this->route($one . '/disconnect', 'POST', $this->disconnect(...), $may, $id);
        $this->route($one . '/busy', 'POST', $this->setBusy(...), $may, $id + ['on' => ['type' => 'boolean', 'required' => true]]);
        $this->route($one . '/retry', 'POST', $this->retry(...), $may, $id);
        $this->route('/google-calendar/accounts', 'GET', $this->list(...), fn (): bool => $this->caps->can('manage_options'), []);
        $this->route(
            '/google-calendar/events/(?P<id>\d+)/retry',
            'POST',
            $this->retryEvent(...),
            fn (\WP_REST_Request $request): bool => $this->mayRetry($this->events->find((int) $request->get_param('id'))),
            $id,
        );
    }

    /** @param array<string, array<string, mixed>> $args */
    private function route(string $path, string $method, \Closure $callback, \Closure $may, array $args): void
    {
        register_rest_route('minpin/v1', $path, [[
            'methods'             => $method,
            'callback'            => $callback,
            'permission_callback' => $may,
            'args'                => $args,
        ]]);
    }

    public function may(int $employeeId): bool
    {
        if ($employeeId === CalendarAccounts::SHARED) {
            return $this->caps->can('manage_options');
        }
        $scope = $this->scope->current();

        return $this->caps->can('minpin_manage_employees') && ($scope->isUnrestricted() || $scope->linkedEmployeeId() === $employeeId);
    }

    /** @param array<string, mixed>|null $event */
    public function mayRetry(?array $event): bool
    {
        return $event !== null && $this->caps->can('minpin_manage_bookings')
            && $this->scope->current()->allowsReservation((int) $event['employee_id'], (int) $event['location_id'] ?: null);
    }

    private function state(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $id = (int) $request->get_param('id');

        return $this->unknown($id) ?? self::answer($this->status->of($id) + ['settings_url' => $this->caps->can('manage_options') ? self::settingsUrl() : '']);
    }

    /** Answers with the address of Google's page. */
    private function start(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $id = (int) $request->get_param('id');

        return $this->unknown($id) ?? $this->leave($id, $id !== CalendarAccounts::SHARED && $request->get_param('busy'));
    }

    private function leave(int $id, bool $readBusy): \WP_REST_Response|\WP_Error
    {
        $account = $this->accounts->of($id);
        $access  = $account === null ? null : CalendarAccounts::access($account);
        try {
            $url = $this->signIn->url($id, $readBusy, $access['email'] ?? '');
        } catch (GoogleError $e) {
            return self::error($e->reason, 400);
        }
        if ($account !== null && $access === null) {
            $this->accounts->save($id, ['problem' => '']);
        }

        return self::answer(['url' => $url]);
    }

    private function disconnect(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $account = $this->accounts->of((int) $request->get_param('id'));
        $problem = $account === null ? null : $this->connection->disconnect($account);
        CalendarCron::schedule($this->accounts->connected() !== []);

        return self::answer(['message' => match ($problem) {
            null       => sprintf(/* translators: %s: name of the product. */ __('Google Calendar is disconnected. Its %s calendar is deleted.', 'minpin'), Brand::name()),
            'calendar' => sprintf(/* translators: %s: name of the product. */ __('Google Calendar is disconnected here, but Google did not confirm that the %s calendar is deleted. Delete it in Google Calendar yourself, and remove the app at myaccount.google.com/connections.', 'minpin'), Brand::name()),
            'access'   => sprintf(/* translators: %s: name of the product. */ __('Google Calendar is disconnected here. %s still has rights in this Google account: another connection uses them, or Google did not confirm that they are taken back. To take all of them back, remove the app at myaccount.google.com/connections.', 'minpin'), Brand::name()),
        }]);
    }

    /** Turned on without the right to see the busy time, it answers with the page of Google that asks for it. */
    private function setBusy(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $id      = (int) $request->get_param('id');
        $account = $this->accounts->of($id);
        $access  = $account === null || $id === CalendarAccounts::SHARED ? null : CalendarAccounts::access($account);
        if ($access === null) {
            return self::error('off', 409);
        }
        $isOn = (bool) $request->get_param('on');
        if ($isOn && !in_array(GoogleSignIn::BUSY_SCOPE, $access['scopes'], true)) {
            return $this->leave($id, true);
        }
        $this->accounts->note($account, ['read_busy' => (int) $isOn, 'problem' => $account['problem'] === 'busy_scope' ? '' : $account['problem']]);
        if ($isOn) {
            CalendarCron::wake();
        } else {
            $this->busy->forget((int) $account['id']);
        }

        return self::answer(['message' => $isOn
            ? __('Time that is busy in Google is now closed for booking.', 'minpin')
            : __('Busy time in Google does not close anything any more.', 'minpin')]);
    }

    private function retry(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $account = $this->accounts->of((int) $request->get_param('id'));
        if ($account === null || (string) $account['access'] === '') {
            return self::error('off', 409);
        }
        $this->accounts->note($account, ['next_try_gmt' => null]);
        $this->events->retry((int) $account['id']);
        CalendarCron::wake();

        return self::answer(['message' => sprintf(/* translators: %s: name of the product. */ __('%s is trying again. The result will be here in a minute.', 'minpin'), Brand::name())]);
    }

    private function retryEvent(\WP_REST_Request $request): \WP_REST_Response
    {
        $event = $this->events->find((int) $request->get_param('id'));
        if ($event !== null) {
            $this->events->retry((int) $event['account_id'], (int) $event['id']);
            CalendarCron::wake();
        }

        return self::answer(['message' => sprintf(/* translators: %s: name of the product. */ __('%s is trying again. The result will be here in a minute.', 'minpin'), Brand::name())]);
    }

    /** The table of the settings: who has connected a calendar and how it works. */
    private function list(): \WP_REST_Response
    {
        $rows = [];
        foreach ($this->accounts->connected() as $account) {
            $employeeId = (int) $account['employee_id'];
            if ($employeeId === CalendarAccounts::SHARED) {
                continue;
            }
            $state  = $this->status->of($employeeId);
            $rows[] = [
                'id'       => (int) $account['id'],
                'employee' => [
                    'text' => (string) ($this->store->get('minpin_employees', $employeeId)['name'] ?? ''),
                    'note' => $state['email'],
                    'employee_id' => $employeeId,
                ],
                'status'   => [
                    'text' => match ($state['tone']) {
                        'success' => __('Works', 'minpin'),
                        'error'   => __('Does not work', 'minpin'),
                        default   => __('Waiting', 'minpin'),
                    },
                    'tone' => $state['tone'],
                    'note' => trim($state['status'] . ' ' . $state['note']),
                ],
                'busy'     => $state['read_busy'] ? __('Closes time', 'minpin') : __('Not used', 'minpin'),
            ];
        }
        $response = self::answer($rows);
        $response->header('X-WP-TotalPages', '1');

        return $response;
    }

    /**
     * The person is back from Google's page.
     *
     * @param array<string, mixed> $query
     * @return int|null whose calendar it was about; null: the request is not ours or is too old
     */
    public function finish(#[\SensitiveParameter] array $query): ?int
    {
        $text  = static fn (string $key): string => is_string($query[$key] ?? null) ? $query[$key] : '';
        $state = $this->signIn->readState($text('state'));
        if ($state === null || !$this->may($state['employee']) || $this->unknown($state['employee']) !== null) {
            return null;
        }
        $id = $state['employee'];
        try {
            if ($text('code') === '') {
                throw new GoogleError('denied');
            }
            $this->connection->connect($id, $state['busy'], $text('code'), $text('state'));
            if ($id === CalendarAccounts::SHARED) {
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- The constant starts with minpin_.
                do_action(\MinPin\WordPress\Audit\AuditTrail::SETTINGS_CHANGED, CalendarSettingsHandler::GROUP, ['google_account']);
            } else {
                $this->audit->record('employee', $id, 'google_calendar_connected');
            }
            CalendarCron::schedule(true);
            CalendarCron::wake();
        } catch (GoogleError $e) {
            $this->accounts->save($id, ['problem' => $e->reason]);
        }

        return $id;
    }

    /** The page behind GoogleSignIn::redirectUrl(). */
    public function back(): void
    {
        nocache_headers();
        // The address has the code in it.
        header('Referrer-Policy: no-referrer');
        // phpcs:ignore WordPress.Security.NonceVerification -- The answer of Google: finish() checks its state, our one-time code.
        $id = $this->finish(wp_unslash($_GET));
        if ($id === null) {
            wp_die(esc_html(GoogleError::describe('state')), '', ['response' => 403, 'link_url' => esc_url(admin_url('admin.php?page=minpin')), 'link_text' => esc_html(Brand::name())]);
        }
        wp_safe_redirect($id === CalendarAccounts::SHARED ? self::settingsUrl() : self::employeeUrl($id));
        exit;
    }

    private function unknown(int $employeeId): ?\WP_Error
    {
        return $employeeId === CalendarAccounts::SHARED || $this->store->get('minpin_employees', $employeeId) !== null
            ? null
            : new \WP_Error('minpin_employee_not_found', __('Employee not found.', 'minpin'), ['status' => 404]);
    }

    private static function settingsUrl(): string
    {
        return admin_url('admin.php?page=minpin&module=settings&view=list&tab=' . CalendarSettingsHandler::GROUP);
    }

    private static function employeeUrl(int $id): string
    {
        return admin_url("admin.php?page=minpin&module=employees&view=edit&id={$id}");
    }

    /** @param array<array-key, mixed> $data */
    private static function answer(array $data): \WP_REST_Response
    {
        $response = new \WP_REST_Response($data);
        $response->header('Cache-Control', 'no-store, private');

        return $response;
    }

    private static function error(string $reason, int $status): \WP_Error
    {
        return new \WP_Error('minpin_google_calendar', GoogleError::describe($reason), ['status' => $status]);
    }
}
