<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest;

use MinPin\Core\DateTime\SiteClock;
use MinPin\Modules\Appointment\Entities\ScheduleEntry;
use MinPin\Modules\Appointment\Repositories\EmployeeRepository;
use MinPin\Modules\Appointment\Repositories\ScheduleRepository;
use MinPin\Modules\Appointment\Repositories\ServiceEmployeeRepository;
use MinPin\Modules\Appointment\Support\VisitorEmployees;
use MinPin\WordPress\Rest\CapChecker;
use WP_REST_Controller;
use WP_REST_Response;
use WP_REST_Server;

/**
 * API Employee-locations controller — GET /minpin/v1/employee-locations.
 *
 * PUBLIC compute endpoint: permission_callback always returns true, same as
 * AvailabilityController. Exists because the public booking form needs to
 * cross-filter the employee and location pickers against each other (a
 * customer picking an employee should only see the locations that employee
 * actually works at, per their schedule — spec §4 D2), but the schedule
 * data that answers that (minpin_schedules.location_id) sits behind
 * SchedulesController, which requires minpin_manage_employees and so is
 * unreachable from an anonymous form.
 *
 * This endpoint exposes only the derived employee_id -> location_ids[]
 * shape (schedule times, exceptions, and other PII stay behind the admin
 * endpoint), and to a visitor only for the employees they can book. Places come from the weekly rows and from work rows for today or later
 * dates, so a place served only on particular days is offered too.
 * Cheap DB reads (a few batched queries), not a
 * per-slot compute like /availability, so no rate limiting.
 */
class EmployeeLocationsController extends WP_REST_Controller
{
    public function __construct(
        private readonly EmployeeRepository $employeeRepo,
        private readonly ScheduleRepository $scheduleRepo,
        private readonly ServiceEmployeeRepository $seRepo,
        private readonly CapChecker $capChecker = new CapChecker(),
        private readonly SiteClock $clock = new SiteClock(),
    ) {
        $this->namespace = 'minpin/v1';
        $this->rest_base = 'employee-locations';
    }

    public function register_routes(): void
    {
        register_rest_route($this->namespace, '/' . $this->rest_base, [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'get_items'],
            'permission_callback' => '__return_true',
        ]);
    }

    public function get_items($request): WP_REST_Response
    {
        $bookable    = (new VisitorEmployees($this->seRepo, $this->capChecker))->onlyIds();
        $employees   = $this->employeeRepo->findAll(
            ['status' => 'published'] + ($bookable !== null ? ['only_ids' => $bookable] : []),
        );
        $employeeIds = array_map(static fn ($e): int => $e->getId(), $employees);

        $schedulesByEmployee = $this->scheduleRepo->getWeeklySchedulesBatch($employeeIds);

        foreach ($this->scheduleRepo->getUpcomingWorkExceptions($employeeIds, $this->clock->today()) as $entry) {
            $schedulesByEmployee[$entry->employeeId][] = $entry;
        }

        $data = [];
        foreach ($employeeIds as $id) {
            $locationIds = [];
            foreach ($schedulesByEmployee[$id] ?? [] as $entry) {
                /** @var ScheduleEntry $entry */
                if ($entry->locationId !== null) {
                    $locationIds[$entry->locationId] = true;
                }
            }
            $data[] = [
                'employee_id'  => $id,
                'location_ids' => array_map('intval', array_keys($locationIds)),
            ];
        }

        return new WP_REST_Response($data, 200);
    }
}
