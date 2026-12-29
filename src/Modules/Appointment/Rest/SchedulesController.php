<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest;

use MinPin\Core\DateTime\SiteClock;
use MinPin\Core\Log;
use MinPin\Modules\Appointment\Employees\ScheduleLockReadiness;
use MinPin\Modules\Appointment\Entities\ScheduleEntry;
use MinPin\Modules\Appointment\Repositories\ScheduleRepository;
use MinPin\Modules\Appointment\Schedule\BranchSchedule;
use MinPin\Modules\Appointment\Schedule\ScheduleAccess;
use MinPin\Modules\Appointment\Scope\BookingScopeSource;
use MinPin\WordPress\Rest\ErrorFactory;
use DateTimeImmutable;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * API Schedules controller — GET + POST per-employee, bulk-replace semantics.
 *
 * Extends WP_REST_Controller directly (not AbstractWcStyleController) because
 * the POST endpoint is bulk-replace rather than single-item CRUD.
 *
 * Namespace : minpin/v1
 * Rest base : schedules
 * Final URL : /minpin/v1/schedules
 * Cap       : minpin_manage_employees — a schedule belongs to an employee, so the
 *             employee capability is its own gate; the services umbrella was the
 *             same category error as the employees/locations one.
 * Scope     : a restricted booking scope (capability spec D3) may read and
 *             write only its linked employee's schedule; anyone else's is 403. A scope with
 *             locations (a branch manager) also opens the schedules of the published employees
 *             who work there, narrowed by BranchSchedule; everyone else's is 404, as is a
 *             nonexistent employee's.
 */
class SchedulesController extends WP_REST_Controller
{
    private const CAP = 'minpin_manage_employees';

    private readonly ScheduleAccess $access;

    private readonly ScheduleLockReadiness $lockReadiness;

    /**
     * @param (\Closure(): int)|null $currentUserId defaults to get_current_user_id()
     * @param ScheduleLockReadiness|null $lockReadiness defaults to the schedules schema version
     */
    public function __construct(
        private readonly ScheduleRepository $repo,
        private readonly SchedulesSerializer $serializer,
        ?BookingScopeSource $scope = null,
        ?\Closure $currentUserId = null,
        ?ScheduleLockReadiness $lockReadiness = null,
        SiteClock $clock = new SiteClock(),
    ) {
        $this->namespace = 'minpin/v1';
        $this->rest_base = 'schedules';
        $this->lockReadiness = $lockReadiness ?? new ScheduleLockReadiness();
        $this->access = new ScheduleAccess($repo, $scope, $clock, $currentUserId);
    }

    // -------------------------------------------------------------------------
    // Route registration
    // -------------------------------------------------------------------------

    public function register_routes(): void
    {
        register_rest_route($this->namespace, '/' . $this->rest_base, [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_items'],
                'permission_callback' => [$this, 'get_items_permissions_check'],
                'args'                => [
                    'employee_id' => [
                        'description'       => 'Employee ID to fetch schedule for.',
                        'type'              => 'integer',
                        'required'          => true,
                        'sanitize_callback' => 'absint',
                    ],
                    'date_from' => [
                        'description' => 'Start date for exception range (Y-m-d).',
                        'type'        => 'string',
                    ],
                    'date_to' => [
                        'description' => 'End date for exception range (Y-m-d).',
                        'type'        => 'string',
                    ],
                ],
            ],
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'create_item'],
                'permission_callback' => [$this, 'create_item_permissions_check'],
            ],
        ]);
    }

    // -------------------------------------------------------------------------
    // Permission callbacks
    // -------------------------------------------------------------------------

    public function get_items_permissions_check($request): bool|WP_Error
    {
        if (!current_user_can(self::CAP)) {
            return ErrorFactory::custom(
                'minpin_forbidden',
                __('You do not have permission to manage schedules.', 'minpin'),
                403,
            );
        }

        return $this->access->check($request->get_param('employee_id'));
    }

    public function create_item_permissions_check($request): bool|WP_Error
    {
        if (!current_user_can(self::CAP)) {
            return ErrorFactory::custom(
                'minpin_forbidden',
                __('You do not have permission to manage schedules.', 'minpin'),
                403,
            );
        }

        // Judge the employee create_item() will actually write: the JSON body, not get_param().
        $body = $request->get_json_params();
        return $this->access->check(is_array($body) ? ($body['employee_id'] ?? null) : null);
    }

    /**
     * @param ScheduleEntry[] $entries
     * @return list<array<string, mixed>>
     */
    private function present(int $employeeId, array $entries): array
    {
        $rows = array_map(
            fn (ScheduleEntry $entry): array => $this->serializer->toArray($entry, 'view'),
            array_values($entries),
        );

        return $this->access->branchView($employeeId)?->view($rows) ?? $rows;
    }

    /**
     * Saves a colleague's shifts at the viewer's locations. Everything the permission check decided
     * is decided again on rows locked for the write: the viewer's locations, and whether the
     * colleague still works there.
     *
     * @param list<array<string, mixed>> $entries
     * @return mixed null when written, otherwise a WP_Error
     */
    private function saveColleague(int $employeeId, array $entries): mixed
    {
        return $this->repo->saveScheduleAtLocations($employeeId, $entries, function (array $weekly) use ($employeeId, $entries): mixed {
            $scope = $this->access->lockedScope();
            if (!$this->access->worksAt($scope, $employeeId)) {
                return $this->access->employeeNotFound();
            }

            return BranchSchedule::of($scope)->refusal($weekly, $entries) ?? $scope->locationIds();
        });
    }

    // -------------------------------------------------------------------------
    // GET /minpin/v1/schedules?employee_id=N[&date_from=Y-m-d&date_to=Y-m-d]
    // -------------------------------------------------------------------------

    /**
     * Returns the employee's weekly schedule, optionally merged with
     * date-range exceptions when date_from + date_to are both provided.
     */
    public function get_items($request): WP_REST_Response|WP_Error
    {
        $employeeId = $request->get_param('employee_id');

        if ($employeeId === null || (int) $employeeId === 0) {
            return ErrorFactory::custom(
                'minpin_missing_employee_id',
                'The employee_id parameter is required.',
                400,
            );
        }

        $employeeId = (int) $employeeId;
        $dateFrom   = $request->get_param('date_from');
        $dateTo     = $request->get_param('date_to');

        $weekly = $this->repo->getWeeklySchedule($employeeId);

        if ($dateFrom !== null && $dateTo !== null) {
            $from       = new DateTimeImmutable((string) $dateFrom);
            $to         = new DateTimeImmutable((string) $dateTo);
            $exceptions = $this->repo->getExceptions($employeeId, $from, $to);
            $entries    = array_merge($weekly, $exceptions);
        } else {
            $entries = $weekly;
        }

        return new WP_REST_Response($this->present($employeeId, $entries), 200);
    }

    // -------------------------------------------------------------------------
    // POST /minpin/v1/schedules — bulk-replace weekly schedule
    // -------------------------------------------------------------------------

    /**
     * Bulk-replaces the employee's weekly schedule.
     *
     * Accepts body: { "employee_id": int, "entries": [...] }
     * Returns the resulting weekly schedule (same shape as GET).
     */
    public function create_item($request): WP_REST_Response|WP_Error
    {
        $body       = $request->get_json_params();
        $employeeId = (int) ($body['employee_id'] ?? 0);
        $entries    = $body['entries'] ?? null;

        if ($employeeId === 0) {
            return ErrorFactory::custom(
                'minpin_missing_employee_id',
                'The employee_id parameter is required.',
                400,
            );
        }

        if (!is_array($entries)) {
            return ErrorFactory::custom(
                'minpin_invalid_entries',
                'The entries parameter must be an array.',
                400,
            );
        }

        $validationError = $this->validateEntries($entries);
        if ($validationError !== null) {
            return $validationError;
        }

        $entries = array_map(
            static fn (array $entry): array => array_intersect_key(
                $entry,
                array_flip(ScheduleRepository::WEEKLY_ENTRY_FIELDS),
            ),
            array_values($entries),
        );

        $guard = $this->access->guard($entries);
        if ($guard !== null && !$this->lockReadiness->isReady()) {
            // The guard judges rows read under the write's row lock and relies on rollback; on a
            // schedules table not verified InnoDB neither holds.
            return ScheduleAccess::lockUnavailable();
        }

        try {
            $verdict = $this->access->owns($employeeId)
                ? $this->repo->saveSchedule($employeeId, $entries, $guard)
                : $this->saveColleague($employeeId, $entries);
        } catch (\Throwable $e) {
            // A failed lock or delete rolled the transaction back.
            Log::error('MinPin schedule save failed: ' . $e->getMessage());
            return ScheduleAccess::notSaved();
        }
        if ($verdict instanceof WP_Error) {
            return $verdict;
        }
        if ($verdict !== null) {
            // Fail closed: a guard verdict that is not an error is still not a written schedule.
            return ScheduleAccess::notSaved();
        }

        return new WP_REST_Response($this->present($employeeId, $this->repo->getWeeklySchedule($employeeId)), 200);
    }

    /**
     * Validates bulk-replace entries payload shape.
     *
     * Each entry must be an associative array with:
     *   - day_of_week: int 0..6
     *   - start_time:  string HH:MM or HH:MM:SS (nullable for day_off)
     *   - end_time:    same
     *   - type:        'work'|'break'|'lunch'|'day_off'
     *   - location_id: int|null
     *
     * @param array $entries raw decoded JSON array
     * @return WP_Error|null null on success, WP_Error with 400 on first failure
     */
    private function validateEntries(array $entries): ?WP_Error
    {
        $allowedTypes = ['work', 'break', 'lunch', 'day_off'];

        foreach ($entries as $index => $entry) {
            if (!is_array($entry)) {
                return ErrorFactory::custom(
                    'minpin_invalid_entry',
                    sprintf('Entry at index %d must be an object.', $index),
                    400,
                    ['index' => $index],
                );
            }

            $type = $entry['type'] ?? null;
            if (!is_string($type) || !in_array($type, $allowedTypes, true)) {
                return ErrorFactory::custom(
                    'minpin_invalid_entry',
                    sprintf('Entry at index %d: type must be one of %s.', $index, implode('|', $allowedTypes)),
                    400,
                    ['index' => $index, 'field' => 'type'],
                );
            }

            $dow = $entry['day_of_week'] ?? null;
            if (!is_int($dow) || $dow < 0 || $dow > 6) {
                return ErrorFactory::custom(
                    'minpin_invalid_entry',
                    sprintf('Entry at index %d: day_of_week must be an integer 0..6.', $index),
                    400,
                    ['index' => $index, 'field' => 'day_of_week'],
                );
            }

            // day_off permits null times; others require time strings.
            if ($type !== 'day_off') {
                foreach (['start_time', 'end_time'] as $field) {
                    $val = $entry[$field] ?? null;
                    if (!is_string($val) || $val === '' || !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $val)) {
                        return ErrorFactory::custom(
                            'minpin_invalid_entry',
                            sprintf('Entry at index %d: %s must be a HH:MM or HH:MM:SS string for non-day_off entries.', $index, $field),
                            400,
                            ['index' => $index, 'field' => $field],
                        );
                    }
                }
            }

            $loc = $entry['location_id'] ?? null;
            if ($loc !== null && !is_int($loc)) {
                return ErrorFactory::custom(
                    'minpin_invalid_entry',
                    sprintf('Entry at index %d: location_id must be int or null.', $index),
                    400,
                    ['index' => $index, 'field' => 'location_id'],
                );
            }
        }

        return null;
    }

    // -------------------------------------------------------------------------
    // Schema
    // -------------------------------------------------------------------------

    public function get_item_schema(): array
    {
        return $this->serializer->schema();
    }
}
