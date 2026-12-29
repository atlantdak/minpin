<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest;

use MinPin\Core\DateTime\SiteClock;
use MinPin\Core\Log;
use MinPin\Modules\Appointment\Employees\EmployeeAccountLinkService;
use MinPin\Modules\Appointment\Employees\LinkableAccounts;
use MinPin\Modules\Appointment\Entities\Employee;
use MinPin\Modules\Appointment\Entities\ScheduleEntry;
use MinPin\Modules\Appointment\Repositories\EmployeeRepository;
use MinPin\Modules\Appointment\Repositories\ScheduleRepository;
use MinPin\Modules\Appointment\Repositories\ServiceEmployeeRepository;
use MinPin\Modules\Appointment\Rest\Shared\BatchHandler;
use MinPin\Modules\Appointment\Rest\Shared\FieldRules;
use MinPin\Modules\Appointment\Rest\Shared\SoftStatusTrait;
use MinPin\Modules\Appointment\Scope\BookingScope;
use MinPin\Modules\Appointment\Scope\BookingScopeSource;
use MinPin\WordPress\Rest\AbstractWcStyleController;
use MinPin\Modules\Appointment\Support\VisitorEmployees;
use MinPin\WordPress\Rest\CapChecker;
use MinPin\WordPress\Rest\CollectionParams;
use MinPin\WordPress\Rest\ErrorFactory;
use MinPin\WordPress\Rest\ResponsePipeline;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Scope: a restricted booking scope (capability spec D3) sees and edits, in edit context,
 * only its linked employee's record, personal fields only, and may not create, delete or
 * batch-edit employees. A scope with locations (a branch manager) also reads, without contacts,
 * the published employees who work there; everyone else's record answers like a missing one. The view context — the public catalogue — stays unscoped.
 */
class EmployeesController extends AbstractWcStyleController
{
    use SoftStatusTrait;

    private const ASSIGN_CAP = 'minpin_assign_user_to_employee';

    /**
     * What a scoped user may change on their own record. The contacts keys stay subject to
     * the minpin_read_employee_contacts rule in applyPayloadToEmployee().
     */
    private const SELF_EDITABLE = [
        'name', 'email', 'phone', 'bio', 'avatar_url', 'timezone', 'color',
        'contacts', 'social_networks', 'additional_info',
    ];

    /**
     * Gated fields a scoped user reads on their own linked record without
     * minpin_read_employee_contacts (owner decision). The free-form lists (contacts,
     * social_networks, additional_info) stay behind the capability: managers keep notes there.
     */
    private const OWN_READABLE = ['email', 'phone'];

    public function __construct(
        private readonly EmployeeRepository $repo,
        private readonly ServiceEmployeeRepository $seRepo,
        private readonly EmployeesSerializer $serializer,
        private readonly CollectionParams $collectionParams,
        ResponsePipeline $pipeline,
        CapChecker $capChecker,
        private readonly ?EmployeeAccountLinkService $accountLinks = null,
        private readonly ?BookingScopeSource $scope = null,
        /** Who works at the locations of a scope. Null → a scoped viewer sees no colleague. */
        private readonly ?ScheduleRepository $schedules = null,
        private readonly SiteClock $clock = new SiteClock(),
        private readonly ?LinkableAccounts $linkable = null,
    ) {
        parent::__construct($pipeline, $capChecker);
    }

    public function resource_name(): string
    {
        return 'employees';
    }

    public function get_item_schema(): array
    {
        return $this->serializer->schema();
    }

    public function required_cap_for(string $method, string $context): ?string
    {
        if ($method === 'GET') {
            // Anonymous booking traffic reads employees in view context.
            return $context === 'edit' ? 'minpin_manage_employees' : null;
        }

        return 'minpin_manage_employees';
    }

    public function embed_providers(): array
    {
        return [
            new EmployeesEmbedProvider('services'),
            new EmployeesEmbedProvider('schedule'),
        ];
    }

    public function register_routes(): void
    {
        register_rest_route($this->namespace, '/' . $this->rest_base, [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_items'],
                'permission_callback' => [$this, 'permission_callback'],
                'args'                => $this->collection_args(),
            ],
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'create_item'],
                'permission_callback' => [$this, 'permission_callback'],
            ],
        ]);

        register_rest_route($this->namespace, '/' . $this->rest_base . '/(?P<id>[\d]+)', [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_item'],
                'permission_callback' => [$this, 'permission_callback'],
                'args'                => ['id' => ['type' => 'integer', 'sanitize_callback' => 'absint']],
            ],
            [
                'methods'             => WP_REST_Server::EDITABLE,
                'callback'            => [$this, 'update_item'],
                'permission_callback' => [$this, 'permission_callback'],
            ],
            [
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => [$this, 'delete_item'],
                'permission_callback' => [$this, 'permission_callback'],
            ],
        ]);

        // Spec D6: the link is a grant of access, written only through this privileged route.
        register_rest_route($this->namespace, '/' . $this->rest_base . '/(?P<id>[\d]+)/account', [
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'link_account'],
                'permission_callback' => [$this, 'account_permission_callback'],
                'args'                => [
                    'id'         => ['type' => 'integer', 'sanitize_callback' => 'absint'],
                    'wp_user_id' => ['type' => 'integer', 'required' => true, 'minimum' => 1],
                ],
            ],
            [
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => [$this, 'unlink_account'],
                'permission_callback' => [$this, 'account_permission_callback'],
                'args'                => ['id' => ['type' => 'integer', 'sanitize_callback' => 'absint']],
            ],
        ]);

        // Whom to link: the same right as linking.
        register_rest_route($this->namespace, '/' . $this->rest_base . '/linkable-accounts', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'linkable_accounts'],
            'permission_callback' => [$this, 'account_permission_callback'],
            'args'                => ['search' => ['type' => 'string', 'required' => true, 'maxLength' => 100]],
        ]);

        // POST only (CREATABLE), not EDITABLE. The batch body carries a `create` list whose
        // items have no client-supplied id and no natural unique key, so replaying the request
        // inserts a second row — that is not idempotent, and PUT/PATCH promise idempotence.
        // Rather than invent a dedup token for an admin-only, capability-gated endpoint, the
        // route states the truth it can keep: POST, which HTTP does not require to be idempotent.
        // (Same "document the honest convention" habit as docs/architecture/rest-public-private.md.)
        register_rest_route($this->namespace, '/' . $this->rest_base . '/batch', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'handle_batch'],
            'permission_callback' => [$this, 'permission_callback'],
        ]);
    }

    public function get_items($request): WP_REST_Response
    {
        $scope    = $this->restrictedScope();
        $branched = false;
        if ($scope !== null && $request->get_param('context') === 'edit') {
            if ($scope->locationIds() === []) {
                return $this->ownRecordList($scope, $request);
            }
            $branched = true;
        }

        $query = $this->collectionParams->parse(
            $request,
            filterWhitelist: ['status', 'service_id', 'location_id'],
            orderbyWhitelist: ['id', 'date_created_gmt', 'name', 'sort_order'],
        );

        $filters = [
            'page'     => $query->page,
            'per_page' => $query->perPage,
            'orderby'  => $query->orderby,
            'order'    => $query->order,
        ];

        foreach (['service_id', 'location_id'] as $k) {
            if (isset($query->filters[$k])) {
                $raw = $query->filters[$k];
                $filters[$k] = is_array($raw) ? (int) $raw[0] : (int) $raw;
            }
        }

        // Handle status filter with SoftStatusTrait
        $statusRaw = $query->filters['status'] ?? null;
        $parsedStatuses = $this->parseStatusFilter($statusRaw);
        if (!empty($parsedStatuses)) {
            $filters['status'] = $parsedStatuses;
        }
        $filters = $this->forcePublicStatus($filters, $this->mayReadUnpublished());

        $bookable = $this->visitorEmployees()->onlyIds();
        if ($bookable !== null) {
            $filters['only_ids'] = $bookable;
        }
        if ($branched) {
            $filters['only_ids'] = [(int) $scope->linkedEmployeeId(), ...$this->colleagueIds($scope)];
        }

        if ($query->search !== null) {
            $filters['search'] = $query->search;
            // The email is matched only for a viewer who may read it (EmployeesSerializer gates it).
            // A scoped viewer reads colleagues' contacts nowhere, so
            // their search never matches an email either.
            $filters['search_email'] = $this->capChecker->can('minpin_read_employee_contacts')
                && $this->restrictedScope() === null;
        }

        $employees = $this->repo->findAll($filters);
        $total = $this->repo->count($filters);

        $context = $request->get_param('context') ?: 'view';
        $items = $this->pipeline($this->records($employees, $context), $request);

        $response = new WP_REST_Response($items, 200);
        $response->header('X-WP-Total', (string) $total);
        $response->header('X-WP-TotalPages', (string) max(1, (int) ceil($total / max(1, $query->perPage))));
        return $response;
    }

    public function get_item($request): WP_REST_Response|\WP_Error
    {
        $id = (int) $request->get_param('id');
        if ($request->get_param('context') === 'edit' && !$this->isOwnRecord($id) && !$this->isColleague($id)) {
            return $this->notFound();
        }
        /** @var Employee|null $employee */
        $employee = $this->repo->findById($id);
        if ($employee === null) {
            return ErrorFactory::custom('minpin_employee_not_found', __('Employee not found.', 'minpin'), 404);
        }

        if (!$this->mayReadUnpublished() && $employee->getStatus() !== 'published') {
            return ErrorFactory::custom('minpin_employee_not_found', __('Employee not found.', 'minpin'), 404);
        }
        $bookable = $this->visitorEmployees()->onlyIds();
        if ($bookable !== null && !in_array($id, $bookable, true)) {
            return $this->notFound();
        }

        $context = $request->get_param('context') ?: 'view';
        $items = $this->pipeline($this->records([$employee], $context), $request);
        return new WP_REST_Response($items[0] ?? [], 200);
    }

    public function create_item($request): WP_REST_Response|\WP_Error
    {
        if ($this->restrictedScope() !== null) {
            return $this->scopeForbidden();
        }
        $payload = $request->get_json_params() ?: $request->get_body_params() ?: [];
        if (($refusal = $this->refuseAccountField($payload) ?? FieldRules::checkCommon($payload)) !== null) {
            return $refusal;
        }

        if (isset($payload['copy_from'])) {
            return $this->copy((int) $payload['copy_from'], $request);
        }

        $row = $this->buildRowFromPayload($payload);
        $employee = Employee::fromRow($row);
        $this->repo->save($employee);

        if ($employee->getId() !== null && array_key_exists('services', $payload) && is_array($payload['services'])) {
            $this->seRepo->syncForEmployee($employee->getId(), array_map('intval', $payload['services']));
        }

        $items = $this->pipeline($this->records([$employee], 'edit'), $request);
        return new WP_REST_Response($items[0] ?? [], 201);
    }

    /**
     * A draft with the work of another employee: services with their own prices, weekly hours and the
     * public text. Contacts, the photo, the account and the dates off are personal and stay behind.
     */
    private function copy(int $sourceId, WP_REST_Request $request): WP_REST_Response|\WP_Error
    {
        /** @var Employee|null $source */
        $source = $this->repo->findById($sourceId);
        if ($source === null) {
            return $this->notFound();
        }
        $now  = gmdate('Y-m-d H:i:s');
        $kept = array_flip(['bio', 'color', 'timezone', 'default_location_id', 'sort_order', 'is_active']);
        $copy = Employee::fromRow(array_intersect_key($source->toArray(), $kept) + [
            /* translators: %s: name of the copied employee */
            'name'       => sprintf(__('%s (copy)', 'minpin'), $source->getName()),
            'status'     => 'draft',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->repo->save($copy);
        $id = (int) $copy->getId();
        $this->seRepo->copyLinks($sourceId, $id);
        if ($this->schedules !== null) {
            $week = array_map(static fn (ScheduleEntry $entry): array => $entry->toArray(), $this->schedules->getWeeklySchedule($sourceId));
            if ($week !== []) {
                $this->schedules->saveSchedule($id, $week);
            }
        }

        $items = $this->pipeline($this->records([$copy], 'edit'), $request);
        return new WP_REST_Response($items[0] ?? [], 201);
    }

    public function update_item($request): WP_REST_Response|\WP_Error
    {
        $payload = $request->get_json_params() ?: $request->get_body_params() ?: [];
        if (($refusal = $this->refuseAccountField($payload) ?? FieldRules::checkCommon($payload)) !== null) {
            return $refusal;
        }

        $id = (int) $request->get_param('id');
        if (!$this->isOwnRecord($id)) {
            return $this->isColleague($id)
                ? $this->scopeForbidden(__('You can change only your own record.', 'minpin'))
                : $this->notFound();
        }
        if ($this->restrictedScope() !== null) {
            $denied = array_values(array_diff(array_map('strval', array_keys($payload)), self::SELF_EDITABLE));
            if ($denied !== []) {
                return $this->scopeForbidden(
                    'You can change only your own personal fields, not: ' . implode(', ', $denied) . '.',
                );
            }
        }
        /** @var Employee|null $employee */
        $employee = $this->repo->findById($id);
        if ($employee === null) {
            return ErrorFactory::custom('minpin_employee_not_found', __('Employee not found.', 'minpin'), 404);
        }
        // Same rule as list and detail: a scoped viewer's own draft
        // or trashed record does not exist for them, so it is neither written nor returned.
        if ($this->restrictedScope() !== null && $employee->getStatus() !== 'published') {
            return $this->notFound();
        }

        $this->applyPayloadToEmployee($employee, $payload);
        if ($this->restrictedScope() !== null) {
            // The ownership and status checks above read the record before any lock:
            // the scoped write rechecks both on the row locked for the write, so an
            // unlink, re-link or trash that commits in between wins. Services are not self-editable.
            try {
                $written = $this->repo->saveOwnPublished(
                    $employee,
                    function_exists('get_current_user_id') ? (int) get_current_user_id() : 0,
                );
            } catch (\Throwable $e) {
                Log::error('MinPin scoped employee save failed: ' . $e->getMessage());
                return ErrorFactory::custom('minpin_employee_not_saved', __('The employee was not saved.', 'minpin'), 500);
            }
            if (!$written) {
                return $this->notFound();
            }
        } else {
            $this->repo->save($employee);
        }

        if ($employee->getId() !== null && array_key_exists('services', $payload) && is_array($payload['services'])) {
            $this->seRepo->syncForEmployee($employee->getId(), array_map('intval', $payload['services']));
        }

        $items = $this->pipeline($this->records([$employee], 'edit'), $request);
        return new WP_REST_Response($items[0] ?? [], 200);
    }

    public function delete_item($request): WP_REST_Response|\WP_Error
    {
        if ($this->restrictedScope() !== null) {
            return $this->scopeForbidden();
        }
        $id = (int) $request->get_param('id');
        /** @var Employee|null $employee */
        $employee = $this->repo->findById($id);
        if ($employee === null) {
            return ErrorFactory::custom('minpin_employee_not_found', __('Employee not found.', 'minpin'), 404);
        }

        $force = $request->get_param('force');
        $force = $force === true || $force === 'true' || $force === 1;

        if ($force) {
            if ($this->repo->hasActiveBookings($id)) {
                return ErrorFactory::custom(
                    'minpin_employee_has_bookings',
                    __('Employee has active bookings and cannot be hard deleted.', 'minpin'),
                    409,
                );
            }
            $previous = $this->records([$employee], 'edit')[0];
            $this->repo->delete($employee);
            return new WP_REST_Response(
                ['deleted' => true, 'id' => $id, 'force' => true, 'previous' => $previous],
                200,
            );
        }

        // Soft delete — set status to trashed
        $previous = $this->records([$employee], 'edit')[0];
        $employee->setStatus('trashed');
        $this->repo->save($employee);
        return new WP_REST_Response(
            ['deleted' => true, 'id' => $id, 'force' => false, 'previous' => $previous],
            200,
        );
    }

    public function account_permission_callback($request): bool|\WP_Error
    {
        if (!(function_exists('is_user_logged_in') && is_user_logged_in())) {
            return ErrorFactory::forbidden(__('Authentication required.', 'minpin'));
        }
        if (!$this->capChecker->can(self::ASSIGN_CAP)) {
            return ErrorFactory::insufficientCapability(self::ASSIGN_CAP);
        }
        // The link grants a booking scope, so only unrestricted authority delegates it: a scoped
        // caller holding the assign cap must not relink themselves to a colleague's record.
        // Fail-closed: without scope wiring nobody delegates.
        $scope = $this->scope?->current();
        if ($scope === null || !$scope->isUnrestricted()) {
            return $this->scopeForbidden(__('Only a user with unrestricted booking access can link employee accounts.', 'minpin'));
        }
        return true;
    }

    public function linkable_accounts($request): WP_REST_Response
    {
        if ($this->linkable === null) {
            return new WP_REST_Response(['code' => 'rest_not_yet_implemented'], 501);
        }

        return new WP_REST_Response($this->linkable->search((string) $request->get_param('search')), 200);
    }

    public function link_account($request): WP_REST_Response|\WP_Error
    {
        if ($this->accountLinks === null) {
            return new WP_REST_Response(['code' => 'rest_not_yet_implemented'], 501);
        }
        $userId = (int) ($request->get_param('wp_user_id') ?? 0);
        if ($userId <= 0) {
            return ErrorFactory::custom('rest_invalid_param', 'wp_user_id must be a positive integer.', 400);
        }
        $result = $this->accountLinks->link((int) $request->get_param('id'), $userId);
        return $result instanceof \WP_Error ? $result : $this->accountResponse($result);
    }

    public function unlink_account($request): WP_REST_Response|\WP_Error
    {
        if ($this->accountLinks === null) {
            return new WP_REST_Response(['code' => 'rest_not_yet_implemented'], 501);
        }
        $result = $this->accountLinks->unlink((int) $request->get_param('id'));
        return $result instanceof \WP_Error ? $result : $this->accountResponse($result);
    }

    private function accountResponse(Employee $employee): WP_REST_Response
    {
        return new WP_REST_Response(['employee_id' => $employee->getId(), 'wp_user_id' => $employee->getWpUserId()], 200);
    }

    public function handle_batch($request): WP_REST_Response|\WP_Error
    {
        if ($this->restrictedScope() !== null) {
            return $this->scopeForbidden();
        }
        $payload = $request->get_json_params() ?: $request->get_body_params() ?: [];

        $handler = new BatchHandler(
            onCreate: function (array $item) use ($request): array|\WP_Error {
                if (($refusal = $this->refuseAccountField($item) ?? FieldRules::checkCommon($item)) !== null) {
                    return $refusal;
                }
                try {
                    $row = $this->buildRowFromPayload($item);
                    $employee = Employee::fromRow($row);
                    $this->repo->save($employee);
                    if ($employee->getId() !== null && array_key_exists('services', $item) && is_array($item['services'])) {
                        $this->seRepo->syncForEmployee($employee->getId(), array_map('intval', $item['services']));
                    }
                    $items = $this->pipeline($this->records([$employee], 'edit'), $request);
                    return $items[0] ?? [];
                } catch (\Throwable $e) {
                    return ErrorFactory::custom('minpin_batch_item_failed', $e->getMessage(), 500);
                }
            },
            onUpdate: function (int $id, array $item) use ($request): array|\WP_Error {
                if (($refusal = $this->refuseAccountField($item) ?? FieldRules::checkCommon($item)) !== null) {
                    return $refusal;
                }
                try {
                    /** @var Employee|null $employee */
                    $employee = $this->repo->findById($id);
                    if ($employee === null) {
                        return ErrorFactory::custom('minpin_employee_not_found', __('Employee not found.', 'minpin'), 404);
                    }
                    $this->applyPayloadToEmployee($employee, $item);
                    $this->repo->save($employee);
                    if (array_key_exists('services', $item) && is_array($item['services'])) {
                        $this->seRepo->syncForEmployee($id, array_map('intval', $item['services']));
                    }
                    $items = $this->pipeline($this->records([$employee], 'edit'), $request);
                    return $items[0] ?? [];
                } catch (\Throwable $e) {
                    return ErrorFactory::custom('minpin_batch_item_failed', $e->getMessage(), 500);
                }
            },
            onDelete: function (int $id) use ($request): array|\WP_Error {
                try {
                    /** @var Employee|null $employee */
                    $employee = $this->repo->findById($id);
                    if ($employee === null) {
                        return ErrorFactory::custom('minpin_employee_not_found', __('Employee not found.', 'minpin'), 404);
                    }
                    $previous = $this->records([$employee], 'edit')[0];
                    $employee->setStatus('trashed');
                    $this->repo->save($employee);
                    return ['deleted' => true, 'id' => $id, 'force' => false, 'previous' => $previous];
                } catch (\Throwable $e) {
                    return ErrorFactory::custom('minpin_batch_item_failed', $e->getMessage(), 500);
                }
            },
        );

        $result = $handler->dispatch($payload);
        if ($result instanceof \WP_Error) {
            return $result;
        }

        return new WP_REST_Response($result, 200);
    }

    /**
     * Every response of this controller passes here. For a restricted viewer the capability-gated
     * fields of the schema (contacts, the account link) are removed from every record but their
     * own before the field gate runs: a scoped user who also holds
     * minpin_manage_employees or minpin_read_employee_contacts still reads only the public
     * catalogue of their colleagues. The public catalogue itself is unchanged.
     *
     * On their own record — the one linked to their account (wp_user_id), never one named by the
     * request — the gate lets OWN_READABLE through without the contacts capability.
     *
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array<string, mixed>>
     */
    public function pipeline(array $items, WP_REST_Request $request): array
    {
        $scope = $this->restrictedScope();
        if ($scope === null) {
            return parent::pipeline($items, $request);
        }

        $schema  = $this->get_item_schema();
        $private = [];
        foreach ($schema['properties'] ?? [] as $field => $property) {
            if (is_array($property) && isset($property['required_cap'])) {
                $private[(string) $field] = true;
            }
        }

        $linked = $scope->linkedEmployeeId();
        $own    = [];
        $others = [];
        foreach ($items as $i => $item) {
            if ($linked !== null && $linked > 0 && (int) ($item['id'] ?? 0) === $linked) {
                $own[$i] = $item;
            } else {
                $others[$i] = array_diff_key($item, $private);
            }
        }

        $ownSchema = $schema;
        foreach (self::OWN_READABLE as $field) {
            unset($ownSchema['properties'][$field]['required_cap']);
        }

        $out = $this->pipelineWithSchema($others, $request, $schema)
            + $this->pipelineWithSchema($own, $request, $ownSchema);
        ksort($out);

        return $out;
    }

    /**
     * The records with the services each employee does. Who may not read unpublished employees —
     * a visitor, an employee, a branch manager — is told of the published services only, as in the
     * public catalogue of services.
     *
     * @param Employee[] $employees
     * @return list<array<string, mixed>>
     */
    private function records(array $employees, string $context): array
    {
        $ids      = array_values(array_filter(array_map(static fn (Employee $e): ?int => $e->getId(), $employees)));
        $services = $this->seRepo->findServiceIdsForEmployees($ids, publishedOnly: !$this->mayReadUnpublished());

        return array_map(function (Employee $employee) use ($services, $context): array {
            $employee->setServiceIds($services[(int) $employee->getId()] ?? []);

            return $this->serializer->toArray($employee, $context);
        }, array_values($employees));
    }

    /**
     * Draft and trashed employees are back-office records: only an unrestricted employee
     * manager reads them. Everyone else — anonymous visitors, employees, any other logged-in
     * user — sees the published catalogue.
     */
    private function mayReadUnpublished(): bool
    {
        return function_exists('is_user_logged_in') && is_user_logged_in()
            && $this->capChecker->can('minpin_manage_employees')
            && $this->restrictedScope() === null;
    }

    private function visitorEmployees(): VisitorEmployees
    {
        return new VisitorEmployees($this->seRepo, $this->capChecker);
    }

    /**
     * The viewer's scope when it is restricted; null only for an unrestricted viewer. A
     * controller built without a scope source is deny-all, never unrestricted.
     */
    private function restrictedScope(): ?BookingScope
    {
        $scope = $this->scope?->current() ?? BookingScope::denyAll();

        return $scope->isUnrestricted() ? null : $scope;
    }

    /** True for an unrestricted viewer, and for a scoped viewer only on their linked employee. */
    private function isOwnRecord(int $id): bool
    {
        $scope = $this->restrictedScope();
        if ($scope === null) {
            return true;
        }
        $linked = $scope->linkedEmployeeId();

        return $linked !== null && $linked > 0 && $id === $linked;
    }

    /**
     * The published employees who work at the scope's locations.
     *
     * @return list<int>
     */
    private function colleagueIds(BookingScope $scope, ?int $only = null): array
    {
        return $this->schedules?->getEmployeeIdsAtLocations($scope->locationIds(), $this->clock->today(), $only) ?? [];
    }

    /** A published employee a scoped viewer may read because both work at a location of the scope. */
    private function isColleague(int $id): bool
    {
        $scope = $this->restrictedScope();

        return $scope !== null && $this->colleagueIds($scope, $id) !== [];
    }

    private function ownRecordList(BookingScope $scope, WP_REST_Request $request): WP_REST_Response
    {
        $linked = $scope->linkedEmployeeId();
        $employee = ($linked !== null && $linked > 0) ? $this->repo->findById($linked) : null;

        // Same rule as the detail route: a scoped viewer never reads a draft or trashed record,
        // their own included.
        $visible = $employee instanceof Employee
            && ($this->mayReadUnpublished() || $employee->getStatus() === 'published');
        $items = $visible ? $this->records([$employee], 'edit') : [];
        $items = $this->pipeline($items, $request);

        $response = new WP_REST_Response($items, 200);
        $response->header('X-WP-Total', (string) count($items));
        $response->header('X-WP-TotalPages', '1');
        return $response;
    }

    private function notFound(): \WP_Error
    {
        return ErrorFactory::custom('minpin_employee_not_found', __('Employee not found.', 'minpin'), 404);
    }

    private function scopeForbidden(?string $message = null): \WP_Error
    {
        $message ??= __('A scoped user cannot create, delete or batch-edit employees.', 'minpin');

        return ErrorFactory::custom('minpin_employee_scope_forbidden', $message, 403);
    }

    /**
     * The account link grants a booking scope (capability spec D6), so it is written only
     * through POST/DELETE /employees/{id}/account — never as a profile field.
     *
     * @param array<string, mixed> $payload
     */
    private function refuseAccountField(array $payload): ?\WP_Error
    {
        if (!array_key_exists('wp_user_id', $payload)) {
            return null;
        }

        return ErrorFactory::custom(
            'minpin_wp_user_id_read_only',
            'wp_user_id is not an employee field. Use POST or DELETE /minpin/v1/employees/{id}/account.',
            400,
        );
    }

    /** @return array<string, mixed> */
    private function collection_args(): array
    {
        return [
            'page'        => ['type' => 'integer', 'default' => 1,  'minimum' => 1],
            'per_page'    => ['type' => 'integer', 'default' => 10, 'minimum' => 1, 'maximum' => 100],
            'search'      => ['type' => 'string'],
            'orderby'     => ['type' => 'string', 'enum' => ['id', 'date_created_gmt', 'name', 'sort_order']],
            'order'       => ['type' => 'string', 'enum' => ['asc', 'desc']],
            'status'      => ['type' => 'string'],
            'service_id'  => ['type' => 'integer'],
            'location_id' => ['type' => 'integer'],
            'context'     => ['type' => 'string', 'enum' => ['view', 'edit', 'embed']],
        ];
    }

    /**
     * Build a row array for Employee::fromRow from a REST payload (for create).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function buildRowFromPayload(array $payload): array
    {
        $canWriteContacts = $this->capChecker->can('minpin_read_employee_contacts');

        return [
            'id'                  => null,
            'name'                => isset($payload['name']) ? (string) $payload['name'] : '',
            'status'              => isset($payload['status']) ? (string) $payload['status'] : 'published',
            'email'               => isset($payload['email']) ? (string) $payload['email'] : null,
            'phone'               => isset($payload['phone']) ? (string) $payload['phone'] : '',
            'wp_user_id'          => null,
            'timezone'            => isset($payload['timezone']) ? (string) $payload['timezone'] : null,
            'color'               => isset($payload['color']) ? (string) $payload['color'] : '#3858e9',
            'bio'                 => isset($payload['bio']) ? (string) $payload['bio'] : '',
            'avatar_url'          => isset($payload['avatar_url']) ? (string) $payload['avatar_url'] : null,
            'default_location_id' => isset($payload['default_location_id']) ? (int) $payload['default_location_id'] : null,
            'contacts'        => ($canWriteContacts && isset($payload['contacts'])) ? wp_json_encode($this->normalizeKvList($payload['contacts'])) : null,
            'social_networks' => ($canWriteContacts && isset($payload['social_networks'])) ? wp_json_encode($this->normalizeKvList($payload['social_networks'])) : null,
            'additional_info' => ($canWriteContacts && isset($payload['additional_info'])) ? wp_json_encode($this->normalizeKvList($payload['additional_info'])) : null,
            'is_active'           => true,
            'sort_order'          => (int) ($payload['sort_order'] ?? 0),
            'created_at'          => gmdate('Y-m-d H:i:s'),
            'updated_at'          => gmdate('Y-m-d H:i:s'),
        ];
    }

    /** @param array<string, mixed> $payload */
    private function applyPayloadToEmployee(Employee $employee, array $payload): void
    {
        $canWriteContacts = $this->capChecker->can('minpin_read_employee_contacts');

        $allowed = [
            'name', 'status', 'email', 'phone',
            'timezone', 'color', 'bio', 'avatar_url', 'default_location_id', 'sort_order',
        ];
        // Only include PII write fields when the caller has the contacts capability.
        // Without it, we skip them entirely so existing stored values are NOT overwritten.
        if ($canWriteContacts) {
            $allowed = array_merge($allowed, ['contacts', 'social_networks', 'additional_info']);
        }

        foreach ($allowed as $field) {
            if (!array_key_exists($field, $payload)) {
                continue;
            }
            $value = $payload[$field];
            match ($field) {
                'name'                => $employee->setName((string) $value),
                'status'              => $employee->setStatus((string) $value),
                'email'               => $employee->setEmail($value === null ? null : (string) $value),
                'phone'               => $employee->setPhone((string) ($value ?? '')),
                'timezone'            => $employee->setTimezone($value === null ? null : (string) $value),
                'color'               => $employee->setColor((string) ($value ?? '#3858e9')),
                'bio'                 => $employee->setBio((string) ($value ?? '')),
                'avatar_url'          => $employee->setAvatarUrl((string) $value ?: null),
                'default_location_id' => $employee->setDefaultLocationId($value === null ? null : (int) $value),
                'sort_order'          => $employee->setSortOrder((int) $value),
                'contacts'            => $employee->setContacts($this->normalizeKvList($value)),
                'social_networks'     => $employee->setSocialNetworks($this->normalizeKvList($value)),
                'additional_info'     => $employee->setAdditionalInfo($this->normalizeKvList($value)),
            };
        }
    }

    /**
     * Coerce a raw payload value into a clean list of {key, value} string pairs.
     * Drops malformed rows; never throws on bad input.
     *
     * @param mixed $value
     * @return list<array{key: string, value: string}>
     */
    private function normalizeKvList(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }
        $out = [];
        foreach ($value as $row) {
            if (!is_array($row)) {
                continue;
            }
            $out[] = [
                'key'   => isset($row['key']) ? (string) $row['key'] : '',
                'value' => isset($row['value']) ? (string) $row['value'] : '',
            ];
        }
        return $out;
    }
}
