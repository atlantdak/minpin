<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest;

use MinPin\Core\DateTime\SiteClock;
use MinPin\Core\Log;
use MinPin\Modules\Appointment\Employees\ScheduleLockReadiness;
use MinPin\Modules\Appointment\Entities\ScheduleEntry;
use MinPin\Modules\Appointment\Enums\ScheduleType;
use MinPin\Modules\Appointment\Repositories\ScheduleRepository;
use MinPin\Modules\Appointment\Rest\Shared\FieldRules;
use MinPin\Modules\Appointment\Schedule\ScheduleAccess;
use MinPin\Modules\Appointment\Schedule\ScheduleConflicts;
use MinPin\Modules\Appointment\Scope\BookingScopeSource;
use MinPin\WordPress\Format\DateTimeFormatter;
use MinPin\WordPress\Rest\ErrorFactory;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Days that differ from the usual week: days off, a holiday, special hours — /schedules/exceptions.
 *
 * One exception is a span of dates of one employee with either a day off or a list of hours for
 * every day of it. employee_id 0 is everyone: the whole business, or one location of it, is closed.
 * Spans of one owner never overlap, so a date has one answer.
 *
 * A day off never touches bookings. When expected visits are left without working time, the write is
 * refused with 409 minpin_schedule_has_bookings and their list, until it comes with `confirm`.
 *
 * Who may: as the weekly schedule (ScheduleAccess), except that a branch manager only reads the
 * dates of a colleague, and only an unrestricted viewer closes the business.
 */
final class ScheduleExceptionsController extends WP_REST_Controller
{
    private const CAP       = 'minpin_manage_employees';
    private const MAX_DAYS  = 366;
    /** Visits listed in a refusal; `total` tells how many there are. */
    private const MAX_SHOWN = 50;

    private readonly ScheduleAccess $access;
    private readonly ScheduleLockReadiness $lockReadiness;

    /** @param (\Closure(): int)|null $currentUserId defaults to get_current_user_id() */
    public function __construct(
        private readonly ScheduleRepository $repo,
        private readonly SchedulesSerializer $serializer,
        private readonly ScheduleConflicts $conflicts,
        ?BookingScopeSource $scope = null,
        ?\Closure $currentUserId = null,
        ?ScheduleLockReadiness $lockReadiness = null,
        private readonly SiteClock $clock = new SiteClock(),
    ) {
        $this->namespace     = 'minpin/v1';
        $this->rest_base     = 'schedules/exceptions';
        $this->access        = new ScheduleAccess($repo, $scope, $clock, $currentUserId);
        $this->lockReadiness = $lockReadiness ?? new ScheduleLockReadiness();
    }

    public function register_routes(): void
    {
        $owner = ['employee_id' => [
            'description' => 'The employee; 0 for the whole business.',
            'type'        => 'integer',
            'minimum'     => 0,
            'required'    => true,
        ]];

        register_rest_route($this->namespace, '/' . $this->rest_base, [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_items'],
                'permission_callback' => [$this, 'read_permission'],
                'args'                => $owner,
            ],
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'create_item'],
                'permission_callback' => [$this, 'write_permission'],
                'args'                => $owner,
            ],
        ]);
        register_rest_route($this->namespace, '/' . $this->rest_base . '/(?P<id>[\d]+)', [
            [
                'methods'             => WP_REST_Server::EDITABLE,
                'callback'            => [$this, 'update_item'],
                'permission_callback' => [$this, 'write_permission'],
                'args'                => $owner,
            ],
            [
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => [$this, 'delete_item'],
                'permission_callback' => [$this, 'write_permission'],
                'args'                => $owner,
            ],
        ]);
    }

    public function read_permission($request): bool|WP_Error
    {
        if (!current_user_can(self::CAP)) {
            return $this->forbidden();
        }
        $employeeId = (int) $request->get_param('employee_id');

        return $employeeId === ScheduleRepository::EVERYONE ? true : $this->access->check($employeeId);
    }

    public function write_permission($request): bool|WP_Error
    {
        if (!current_user_can(self::CAP)) {
            return $this->forbidden();
        }
        $employeeId = (int) $request->get_param('employee_id');
        if ($this->access->owns($employeeId)) {
            return true;
        }
        $seen = $employeeId === ScheduleRepository::EVERYONE ? true : $this->access->check($employeeId);

        return $seen === true ? $this->access->outOfScope() : $seen;
    }

    /** Exceptions that are not over: the employee's own and those of the whole business. */
    public function get_items($request): WP_REST_Response
    {
        $employeeId = (int) $request->get_param('employee_id');
        $own        = [];
        $everyone   = [];
        foreach ($this->repo->getUpcomingExceptions($employeeId, $this->clock->today()) as $entry) {
            $row = $this->serializer->toArray($entry, 'view');
            if ($entry->employeeId === ScheduleRepository::EVERYONE) {
                $everyone[] = $row;
            } else {
                $own[] = $row;
            }
        }
        $own    = $this->access->branchView($employeeId)?->view($own) ?? $own;
        $spans  = [...self::spans($own), ...self::spans($everyone)];
        usort($spans, static fn (array $a, array $b): int => [$a['start_date'], $a['employee_id']] <=> [$b['start_date'], $b['employee_id']]);

        return new WP_REST_Response($spans, 200);
    }

    public function create_item($request): WP_REST_Response|WP_Error
    {
        return $this->save($request, null);
    }

    public function update_item($request): WP_REST_Response|WP_Error
    {
        return $this->save($request, (int) $request->get_param('id'));
    }

    public function delete_item($request): WP_REST_Response|WP_Error
    {
        $id      = (int) $request->get_param('id');
        $refused = $this->write((int) $request->get_param('employee_id'), [], $id);

        return $refused ?? new WP_REST_Response(['deleted' => true, 'id' => $id], 200);
    }

    private function save(WP_REST_Request $request, ?int $replacedId): WP_REST_Response|WP_Error
    {
        $employeeId = (int) $request->get_param('employee_id');
        $rows       = $this->rows($request, $employeeId);
        if ($rows instanceof WP_Error) {
            return $rows;
        }

        if ($request->get_param('confirm') !== true) {
            $first   = $rows[0];
            $entries = array_map(static fn (array $row): ScheduleEntry => ScheduleEntry::fromRow($row + ['id' => 0, 'employee_id' => $employeeId]), $rows);
            $visits  = $this->conflicts->of(
                $employeeId,
                $first['type'] === ScheduleType::DayOff->value ? $first['location_id'] : null,
                $first['start_date'],
                $first['end_date'],
                $entries,
                $this->access->scope(),
            );
            if ($visits !== []) {
                return ErrorFactory::custom(
                    'minpin_schedule_has_bookings',
                    __('There are bookings on these dates.', 'minpin'),
                    409,
                    ['total' => count($visits), 'visits' => array_slice($visits, 0, self::MAX_SHOWN)],
                );
            }
        }

        $refused = $this->write($employeeId, $rows, $replacedId);
        if ($refused !== null) {
            return $refused;
        }
        foreach ($this->get_items($request)->get_data() as $span) {
            if ($span['employee_id'] === $employeeId && $span['start_date'] === $rows[0]['start_date'] && $span['location_id'] === self::closedLocation($rows[0])) {
                return new WP_REST_Response($span, $replacedId === null ? 201 : 200);
            }
        }

        return ScheduleAccess::notSaved();
    }

    /**
     * @param list<array<string, mixed>> $rows empty = only take the replaced one away
     */
    private function write(int $employeeId, array $rows, ?int $replacedId): ?WP_Error
    {
        $guard = $this->access->guard($rows);
        if ($guard !== null && !$this->lockReadiness->isReady()) {
            return ScheduleAccess::lockUnavailable();
        }

        try {
            $verdict = $this->repo->saveException(
                $employeeId,
                $rows,
                function (array $dated, array $places, ?array $employee) use ($employeeId, $rows, $replacedId, $guard): mixed {
                    if ($employeeId !== ScheduleRepository::EVERYONE && $employee === null) {
                        return $this->access->employeeNotFound();
                    }

                    return ($guard !== null ? $guard($places, $employee) : null) ?? $this->replaced($dated, $employeeId, $rows, $replacedId);
                },
            );
        } catch (\Throwable $e) {
            Log::error('MinPin schedule exception save failed: ' . $e->getMessage());
            return ScheduleAccess::notSaved();
        }

        return $verdict === null || $verdict instanceof WP_Error ? $verdict : ScheduleAccess::notSaved();
    }

    /**
     * The ids of the rows the write replaces, or why it may not be made.
     *
     * @param ScheduleEntry[] $dated rows of the employee and of the whole business, locked
     * @param list<array<string, mixed>> $rows
     * @return list<int>|WP_Error
     */
    private function replaced(array $dated, int $employeeId, array $rows, ?int $replacedId): array|WP_Error
    {
        $key    = static fn (ScheduleEntry $e): array => [$e->employeeId, $e->startDate, $e->endDate, $e->employeeId === ScheduleRepository::EVERYONE ? $e->locationId : null];
        $target = null;
        foreach ($dated as $entry) {
            if ($replacedId !== null && $entry->id === $replacedId && $entry->employeeId === $employeeId) {
                $target = $key($entry);
            }
        }
        if ($replacedId !== null && $target === null) {
            return ErrorFactory::custom('minpin_schedule_exception_not_found', __('These dates are no longer in the schedule. Reload the page.', 'minpin'), 404);
        }

        $ids = [];
        foreach ($dated as $entry) {
            if ($key($entry) === $target) {
                $ids[] = $entry->id;
                continue;
            }
            if ($rows === [] || $entry->startDate > $rows[0]['end_date'] || ($entry->endDate ?? $entry->startDate) < $rows[0]['start_date']) {
                continue;
            }
            $closed = $entry->employeeId === ScheduleRepository::EVERYONE;
            if ($closed && $employeeId !== ScheduleRepository::EVERYONE) {
                // Hours on a day when everything is closed would do nothing; a day off of one's own is harmless.
                if ($entry->locationId === null && $rows[0]['type'] !== ScheduleType::DayOff->value) {
                    /* translators: %s: date */
                    return $this->taken($entry, __('The business is closed on %s. Remove that closure first.', 'minpin'));
                }
                continue;
            }
            if (!$closed || $entry->locationId === $rows[0]['location_id']) {
                /* translators: %s: date */
                return $this->taken($entry, __('There is already an entry for %s. Change or remove it first.', 'minpin'));
            }
        }

        return $ids;
    }

    private function taken(ScheduleEntry $entry, string $message): WP_Error
    {
        $end   = $entry->endDate ?? $entry->startDate;
        $dates = DateTimeFormatter::date(new \DateTimeImmutable((string) $entry->startDate)) . ($end === $entry->startDate ? '' : ' – ' . DateTimeFormatter::date(new \DateTimeImmutable((string) $end)));

        return ErrorFactory::custom('minpin_schedule_dates_taken', sprintf($message, $dates), 409, ['params' => ['start_date']]);
    }

    /**
     * The rows of the request, checked.
     *
     * @return non-empty-list<array{location_id: ?int, start_date: string, end_date: string, start_time: ?string, end_time: ?string, type: string}>|WP_Error
     */
    private function rows(WP_REST_Request $request, int $employeeId): array|WP_Error
    {
        $start = $request->get_param('start_date');
        $end   = $request->get_param('end_date') ?? $start;
        if (!is_string($start) || !SiteClock::isDate($start)) {
            return FieldRules::refuse('start_date', __('Choose the first day.', 'minpin'));
        }
        if (!is_string($end) || !SiteClock::isDate($end) || $end < $start) {
            return FieldRules::refuse('end_date', __('The last day must not be before the first one.', 'minpin'));
        }
        if ($end < $this->clock->today()) {
            return FieldRules::refuse('end_date', __('These dates have already passed.', 'minpin'));
        }
        if ((new \DateTimeImmutable($start))->diff(new \DateTimeImmutable($end))->days >= self::MAX_DAYS) {
            return FieldRules::refuse('end_date', __('Choose at most one year.', 'minpin'));
        }
        $dates = ['start_date' => $start, 'end_date' => $end];

        if ($request->get_param('type') === ScheduleType::DayOff->value) {
            $location = $request->get_param('location_id');
            if ($location !== null && ($employeeId !== ScheduleRepository::EVERYONE || FieldRules::whole($location, 1) === null)) {
                return FieldRules::refuse('location_id', __('Choose a location from the list.', 'minpin'));
            }

            return [['location_id' => $location === null ? null : (int) $location, ...$dates, 'start_time' => null, 'end_time' => null, 'type' => ScheduleType::DayOff->value]];
        }
        if ($request->get_param('type') !== 'hours' || $employeeId === ScheduleRepository::EVERYONE) {
            return FieldRules::refuse('type', __('Choose a day off or special hours.', 'minpin'));
        }

        return $this->hourRows($request->get_param('hours'), $dates);
    }

    /**
     * @param array{start_date: string, end_date: string} $dates
     * @return non-empty-list<array<string, mixed>>|WP_Error
     */
    private function hourRows(mixed $hours, array $dates): array|WP_Error
    {
        $rows = [];
        $work = [];
        foreach (is_array($hours) ? array_values($hours) : [] as $hour) {
            $type     = is_array($hour) ? $hour['type'] ?? null : null;
            $from     = is_array($hour) ? self::time($hour['start_time'] ?? null) : null;
            $to       = is_array($hour) ? self::time($hour['end_time'] ?? null) : null;
            $location = is_array($hour) ? $hour['location_id'] ?? null : null;
            if (!in_array($type, ['work', 'break', 'lunch'], true) || $from === null || $to === null || ($location !== null && FieldRules::whole($location, 1) === null)) {
                return FieldRules::refuse('hours', __('Enter the start and the end of every time.', 'minpin'));
            }
            if ($to <= $from) {
                return FieldRules::refuse('hours', __('The end must be after the start.', 'minpin'));
            }
            if ($type === 'work') {
                foreach ($work as [$otherFrom, $otherTo]) {
                    if ($from < $otherTo && $otherFrom < $to) {
                        return FieldRules::refuse('hours', __('Two working times overlap.', 'minpin'));
                    }
                }
                $work[] = [$from, $to];
            }
            $rows[] = ['location_id' => $location === null ? null : (int) $location, ...$dates, 'start_time' => $from, 'end_time' => $to, 'type' => $type];
        }

        return $work === [] ? FieldRules::refuse('hours', __('Add at least one working time, or choose a day off.', 'minpin')) : $rows;
    }

    /** "HH:MM[:SS]" → "HH:MM:00"; 24:00 is the end of the day. */
    private static function time(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^((?:[01]\d|2[0-3]):[0-5]\d|24:00)(?::\d{2})?$/D', $value, $m) === 1 ? $m[1] . ':00' : null;
    }

    /** @param array<string, mixed> $row */
    private static function closedLocation(array $row): ?int
    {
        return $row['type'] === ScheduleType::DayOff->value ? $row['location_id'] : null;
    }

    /**
     * Rows of the same dates as one exception.
     *
     * @param list<array<string, mixed>> $rows SchedulesSerializer rows of one owner, by date and time
     * @return list<array<string, mixed>>
     */
    private static function spans(array $rows): array
    {
        $spans = [];
        foreach ($rows as $row) {
            $end  = $row['end_date'] ?? $row['start_date'];
            $key  = implode('|', [$row['start_date'], $end, $row['employee_id'] === ScheduleRepository::EVERYONE ? $row['location_id'] : '']);
            $spans[$key] ??= [
                'id'          => $row['id'],
                'employee_id' => $row['employee_id'],
                'location_id' => self::closedLocation($row),
                'start_date'  => $row['start_date'],
                'end_date'    => $end,
                'type'        => 'hours',
                'hours'       => [],
            ];
            if ($row['type'] === ScheduleType::DayOff->value) {
                $spans[$key]['type'] = $row['type'];
                continue;
            }
            $spans[$key]['hours'][] = array_intersect_key($row, array_flip(['type', 'start_time', 'end_time', 'location_id', 'restricted']));
        }

        return array_values($spans);
    }

    private function forbidden(): WP_Error
    {
        return ErrorFactory::custom('minpin_forbidden', __('You do not have permission to manage schedules.', 'minpin'), 403);
    }
}
