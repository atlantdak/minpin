<?php

declare(strict_types=1);

namespace MinPin\WordPress\Audit;

use MinPin\WordPress\Addons\AddonList;
use WP_REST_Request;

/**
 * Which minpin/v1 requests change data, and what they change.
 *
 * Bookings are written by BookingWritePipeline, erased customers, account links and accounts by their services:
 * those keep their own rows, made in the same transaction as the change. Settings are recorded from
 * minpin_settings_changed, which knows the changed fields. AuditedRoutesTest walks every registered
 * route, so a new writing route must be named here or in its list of exceptions.
 */
final class AuditedRoutes
{
    private const PREFIX = '/minpin/v1/';
    private const BATCH_MAX = 100;

    /** rest base => entity type */
    private const RESOURCES = [
        'customers'          => 'customer',
        'services'           => 'service',
        'service-categories' => 'service_category',
        'employees'          => 'employee',
        'locations'          => 'location',
        'coupons'            => 'coupon',
        'form_presets'       => 'form_preset',
        'payments'           => 'payment',
        'refunds'            => 'refund',
    ];

    private const SENSITIVE = ['customer', 'payment', 'refund'];

    /** @return list<AuditedAct> nothing for a request that changes nothing */
    public static function actsOf(WP_REST_Request $request): array
    {
        // WordPress matches routes without regard to case.
        $route = strtolower($request->get_route());
        if (!str_starts_with($route, self::PREFIX)) {
            return [];
        }
        $path   = explode('/', trim(substr($route, strlen(self::PREFIX)), '/'));
        $method = strtoupper($request->get_method());

        return $method === 'GET' || $method === 'HEAD' ? self::exports($path, $request) : self::writes($path, $method, $request);
    }

    /**
     * @param list<string> $path
     * @return list<AuditedAct>
     */
    private static function exports(array $path, WP_REST_Request $request): array
    {
        if ($path === ['bookings', 'export'] || $path === ['payments', 'export']) {
            // One file is several requests; the first one has no cursor.
            return in_array($request->get_param('cursor'), [null, ''], true)
                ? [new AuditedAct(AuditedAct::NOTE, self::RESOURCES[$path[0]] ?? 'booking', action: 'exported', sensitive: true)]
                : [];
        }
        if (count($path) === 3 && $path[0] === 'customers' && $path[2] === 'export') {
            return [new AuditedAct(AuditedAct::NOTE, 'customer', self::id($request), 'exported', true)];
        }

        return [];
    }

    /**
     * @param list<string> $path
     * @return list<AuditedAct>
     */
    private static function writes(array $path, string $method, WP_REST_Request $request): array
    {
        [$base, $second, $third] = [$path[0], $path[1] ?? null, $path[2] ?? null];

        if ($base === 'schedules' && $second === null) {
            $body = $request->get_json_params();
            $id   = is_array($body) ? (int) ($body['employee_id'] ?? 0) : 0;

            return [new AuditedAct(AuditedAct::UPDATE, 'schedule', $id)];
        }
        if ($base === 'form-page') {
            return [new AuditedAct(AuditedAct::NOTE, 'form_page', action: 'created')];
        }
        if ($base === 'schedules' && $second === 'exceptions') {
            return [self::scheduleException($method, $request)];
        }
        if ($base === 'settings' && $second !== null) {
            return [new AuditedAct(AuditedAct::ELSEWHERE, 'settings', sensitive: true, details: ['label' => $second])];
        }
        if ($base === 'emails' && $second === 'custom') {
            $action = match (true) {
                $method === 'DELETE' => 'notification_deleted',
                $third === null      => 'notification_created',
                default              => 'notification_changed',
            };

            return [new AuditedAct(AuditedAct::NOTE, 'settings', action: $action, sensitive: true, details: ['label' => 'emails'])];
        }
        if ($base === 'team') {
            $action = match (true) {
                $second === 'users' => ['password-link' => 'password_link_sent', 'sessions' => 'sessions_ended'][$path[3] ?? ''] ?? 'updated',
                $method === 'POST'  => 'invited',
                default             => $method === 'DELETE' ? 'role_removed' : 'role_changed',
            };

            // From the address, as TeamController reads it.
            return [new AuditedAct(AuditedAct::ELSEWHERE, 'user', (int) $third, $action, true)];
        }
        if ($base === 'profile') {
            $action = match ($second) {
                'email'    => $third === 'confirm' ? 'updated' : 'email_change_requested',
                'password' => 'password_changed',
                'sessions' => 'sessions_ended',
                default    => 'updated',
            };

            return [new AuditedAct(AuditedAct::ELSEWHERE, 'user', get_current_user_id(), $action, true)];
        }
        if ($base === 'import') {
            // In many portions; the controller writes one row when the last of them is moved.
            return [new AuditedAct(AuditedAct::ELSEWHERE, 'import', action: 'imported', sensitive: true)];
        }
        if ($base === 'setup' && $second === 'apply') {
            // SiteSetup writes the row in the same transaction.
            return [new AuditedAct(AuditedAct::ELSEWHERE, 'setup', action: 'set_up', sensitive: true)];
        }
        if ($base === 'addons' && $second === 'license') {
            return [new AuditedAct(AuditedAct::NOTE, 'addon', action: 'license_activated', sensitive: true)];
        }
        if ($base === 'addons' && $second !== null) {
            $action = filter_var($request->get_param('active'), FILTER_VALIDATE_BOOLEAN) ? 'switched_on' : 'switched_off';

            return [new AuditedAct(AuditedAct::NOTE, 'addon', action: $action, sensitive: true, details: ['label' => AddonList::catalog()[$second]['name'] ?? $second])];
        }
        if ($base === 'bookings') {
            return self::bookingWrites($path, $method, $request);
        }

        if ($base === 'google-calendar') {
            $done = ['disconnect' => 'google_calendar_disconnected', 'busy' => 'google_calendar_busy_changed'][$path[3] ?? ''] ?? null;
            $id   = self::id($request);

            return $done === null ? [] : [new AuditedAct(AuditedAct::NOTE, $id === 0 ? 'settings' : 'employee', $id, $done, true)];
        }

        $type = self::RESOURCES[$base] ?? null;
        if ($type === null) {
            return [];
        }
        $sensitive = in_array($type, self::SENSITIVE, true);
        if ($second === null || ($type === 'payment' && $second === 'record')) {
            return [new AuditedAct(AuditedAct::CREATE, $type, sensitive: $sensitive, details: self::parentOf($type, $request))];
        }
        if ($second === 'batch') {
            return self::batch($type, $request);
        }
        if ($second === 'order') {
            return [new AuditedAct(AuditedAct::NOTE, $type, action: 'reordered')];
        }
        if (!ctype_digit($second)) {
            return []; // coupons/validate, payments/intent: nothing of the owner's data changes
        }
        // Not from the path: the controllers read get_param(), where the body wins over the address.
        $id = self::id($request);
        if ($third === 'account') {
            return [new AuditedAct(AuditedAct::ELSEWHERE, $type, $id, $method === 'DELETE' ? 'employee_account_unlinked' : 'employee_account_linked', true)];
        }
        if ($method === 'DELETE') {
            return $type === 'customer'
                ? [new AuditedAct(AuditedAct::ELSEWHERE, $type, $id, 'erased', true)]
                : [new AuditedAct(AuditedAct::DELETE, $type, $id, sensitive: $sensitive)];
        }

        return [new AuditedAct(AuditedAct::UPDATE, $type, $id, sensitive: $sensitive)];
    }

    /** Dates of one employee show in their schedule; a closure of the whole business has no record of its own. */
    private static function scheduleException(string $method, WP_REST_Request $request): AuditedAct
    {
        $employeeId = (int) $request->get_param('employee_id');
        if ($employeeId > 0) {
            return new AuditedAct(AuditedAct::UPDATE, 'schedule', $employeeId);
        }
        [$from, $to] = [(string) $request->get_param('start_date'), (string) $request->get_param('end_date')];
        $action = match ($method) {
            'POST'   => 'closure_added',
            'DELETE' => 'closure_removed',
            default  => 'closure_changed',
        };

        return new AuditedAct(AuditedAct::NOTE, 'schedule', action: $action, details: $from === ''
            ? []
            : ['label' => $to === '' || $to === $from ? $from : "{$from} – {$to}"]);
    }

    /**
     * @param list<string> $path
     * @return list<AuditedAct>
     */
    private static function bookingWrites(array $path, string $method, WP_REST_Request $request): array
    {
        if ($method === 'DELETE' && count($path) === 2 && ctype_digit($path[1])) {
            // Without `force` this is a cancellation, recorded by the pipeline.
            return [new AuditedAct(AuditedAct::DELETE, 'booking', self::id($request))];
        }
        if (count($path) === 3 && $path[2] === 'resend-confirmation') {
            // EmailSender writes it into the history of the booking.
            return [new AuditedAct(AuditedAct::ELSEWHERE, 'booking', self::id($request), 'confirmation_resent', true)];
        }

        return [];
    }

    /** @return list<AuditedAct> */
    private static function batch(string $type, WP_REST_Request $request): array
    {
        $payload = $request->get_json_params() ?: $request->get_body_params() ?: [];
        if (!is_array($payload)) {
            return [];
        }
        $acts = [];
        foreach ([AuditedAct::CREATE, AuditedAct::UPDATE, AuditedAct::DELETE] as $part) {
            foreach (array_values(is_array($payload[$part] ?? null) ? $payload[$part] : []) as $index => $item) {
                $id = match ($part) {
                    AuditedAct::CREATE => 0,
                    AuditedAct::UPDATE => (int) (is_array($item) ? ($item['id'] ?? 0) : 0),
                    AuditedAct::DELETE => is_scalar($item) ? (int) $item : 0,
                };
                $acts[] = new AuditedAct($part, $type, $id, batchPart: $part, batchIndex: $index);
            }
        }

        // BatchHandler refuses a longer list as a whole.
        return count($acts) > self::BATCH_MAX ? [] : $acts;
    }

    /** @return array<string, int> */
    private static function parentOf(string $type, WP_REST_Request $request): array
    {
        $parent = match ($type) {
            'refund'  => 'payment_id',
            'payment' => 'booking_id',
            default   => null,
        };

        return $parent === null ? [] : [$parent => (int) $request->get_param($parent)];
    }

    private static function id(WP_REST_Request $request): int
    {
        return (int) $request->get_param('id');
    }
}
