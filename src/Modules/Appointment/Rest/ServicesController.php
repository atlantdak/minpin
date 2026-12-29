<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest;

use MinPin\Core\ValueObjects\Money;
use MinPin\Modules\Appointment\Entities\Service;
use MinPin\Modules\Appointment\Rest\Shared\FieldRules;
use MinPin\Modules\Appointment\Repositories\ServiceCategoryRepository;
use MinPin\Modules\Appointment\Repositories\ServiceEmployeeRepository;
use MinPin\Modules\Appointment\Repositories\ServiceRepository;
use MinPin\Modules\Appointment\Rest\Shared\BatchHandler;
use MinPin\Modules\Appointment\Rest\Shared\SoftStatusTrait;
use MinPin\WordPress\Rest\AbstractWcStyleController;
use MinPin\WordPress\Rest\CapChecker;
use MinPin\WordPress\Rest\CollectionParams;
use MinPin\WordPress\Rest\ErrorFactory;
use MinPin\WordPress\Rest\ResponsePipeline;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

class ServicesController extends AbstractWcStyleController
{
    use SoftStatusTrait;

    public function __construct(
        private readonly ServiceRepository $repo,
        private readonly ServiceEmployeeRepository $seRepo,
        private readonly ServicesSerializer $serializer,
        private readonly CollectionParams $collectionParams,
        ResponsePipeline $pipeline,
        CapChecker $capChecker,
        private readonly string $currency = 'USD',
        private readonly ?ServiceCategoryRepository $categories = null,
    ) {
        parent::__construct($pipeline, $capChecker);
    }

    public function resource_name(): string
    {
        return 'services';
    }

    public function get_item_schema(): array
    {
        return $this->serializer->schema();
    }

    public function required_cap_for(string $method, string $context): ?string
    {
        if ($method === 'GET') {
            return $context === 'edit' ? 'minpin_manage_services' : null;
        }
        return 'minpin_manage_services';
    }

    public function embed_providers(): array
    {
        return [new ServicesEmbedProvider()];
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
        $query = $this->collectionParams->parse(
            $request,
            filterWhitelist: ['status', 'type', 'location_id', 'employee_id', 'category_id'],
            orderbyWhitelist: ['id', 'date_created_gmt', 'name', 'sort_order'],
        );

        $filters = [
            'page'     => $query->page,
            'per_page' => $query->perPage,
            'orderby'  => $query->orderby,
            'order'    => $query->order,
        ];

        foreach (['type', 'location_id', 'employee_id', 'category_id'] as $k) {
            if (isset($query->filters[$k])) {
                $raw = $query->filters[$k];
                $filters[$k] = is_array($raw) ? $raw[0] : $raw;
            }
        }

        // Handle status filter with SoftStatusTrait
        $statusRaw = $query->filters['status'] ?? null;
        $parsedStatuses = $this->parseStatusFilter($statusRaw);
        if (!empty($parsedStatuses)) {
            $filters['status'] = $parsedStatuses;
        }
        $filters = $this->forcePublicStatus($filters, $this->mayReadUnpublished());

        if ($query->search !== null) {
            $filters['search'] = $query->search;
        }

        $services = $this->repo->findAll($filters);
        $total = $this->repo->count($filters);

        $context = $request->get_param('context') ?: 'view';
        $items = array_map(
            fn(Service $s) => $this->serializer->toArray($s, $context),
            $services,
        );
        $items = $this->pipeline($items, $request);

        $response = new WP_REST_Response($items, 200);
        $response->header('X-WP-Total', (string) $total);
        $response->header('X-WP-TotalPages', (string) max(1, (int) ceil($total / max(1, $query->perPage))));
        return $response;
    }

    public function get_item($request): WP_REST_Response|\WP_Error
    {
        $id = (int) $request->get_param('id');
        /** @var Service|null $service */
        $service = $this->repo->findById($id);
        if ($service === null) {
            return ErrorFactory::custom('minpin_service_not_found', __('Service not found.', 'minpin'), 404);
        }

        if (!$this->mayReadUnpublished() && $service->getStatus() !== 'published') {
            return ErrorFactory::custom('minpin_service_not_found', __('Service not found.', 'minpin'), 404);
        }

        $context = $request->get_param('context') ?: 'view';
        $items = $this->pipeline([$this->serializer->toArray($service, $context)], $request);
        return new WP_REST_Response($items[0] ?? [], 200);
    }

    /**
     * Draft and trashed services are back-office records: only who manages services reads them.
     * Everyone else, signed in or not, sees the published catalogue of the booking form.
     */
    private function mayReadUnpublished(): bool
    {
        return function_exists('is_user_logged_in') && is_user_logged_in()
            && $this->capChecker->can('minpin_manage_services');
    }

    public function create_item($request): WP_REST_Response|\WP_Error
    {
        $payload = $request->get_json_params() ?: $request->get_body_params() ?: [];
        if (!$this->categoryExists($payload)) {
            return $this->unknownCategory();
        }

        $service = Service::fromRow($this->buildRowFromPayload($payload), $this->currency);
        $refused = $this->applyFields($service, $payload, $overrides);
        if ($refused !== null) {
            return $refused;
        }
        $this->repo->save($service);
        $this->syncEmployees($service, $payload, $overrides);

        $items = $this->pipeline([$this->serializer->toArray($service, 'edit')], $request);
        return new WP_REST_Response($items[0] ?? [], 201);
    }

    public function update_item($request): WP_REST_Response|\WP_Error
    {
        $id = (int) $request->get_param('id');
        /** @var Service|null $service */
        $service = $this->repo->findById($id);
        if ($service === null) {
            return ErrorFactory::custom('minpin_service_not_found', __('Service not found.', 'minpin'), 404);
        }

        $payload = $request->get_json_params() ?: $request->get_body_params() ?: [];
        if (!$this->categoryExists($payload)) {
            return $this->unknownCategory();
        }
        $refused = $this->applyPayloadToService($service, $payload, $overrides);
        if ($refused !== null) {
            return $refused;
        }
        $this->repo->save($service);
        $this->syncEmployees($service, $payload, $overrides);

        $items = $this->pipeline([$this->serializer->toArray($service, 'edit')], $request);
        return new WP_REST_Response($items[0] ?? [], 200);
    }

    public function delete_item($request): WP_REST_Response|\WP_Error
    {
        $id = (int) $request->get_param('id');
        /** @var Service|null $service */
        $service = $this->repo->findById($id);
        if ($service === null) {
            return ErrorFactory::custom('minpin_service_not_found', __('Service not found.', 'minpin'), 404);
        }

        $force = $request->get_param('force');
        $force = $force === true || $force === 'true' || $force === 1;

        if ($force) {
            if ($this->seRepo->hasAnyForService($id)) {
                return ErrorFactory::custom(
                    'minpin_service_has_references',
                    __('Service has employee references and cannot be hard deleted.', 'minpin'),
                    409,
                );
            }
            $previous = $this->serializer->toArray($service, 'edit');
            $this->repo->delete($service);
            return new WP_REST_Response(
                ['deleted' => true, 'id' => $id, 'force' => true, 'previous' => $previous],
                200,
            );
        }

        // Soft delete — set status to trashed
        $previous = $this->serializer->toArray($service, 'edit');
        $service->setStatus('trashed');
        $this->repo->save($service);
        return new WP_REST_Response(
            ['deleted' => true, 'id' => $id, 'force' => false, 'previous' => $previous],
            200,
        );
    }

    public function handle_batch($request): WP_REST_Response|\WP_Error
    {
        $payload = $request->get_json_params() ?: $request->get_body_params() ?: [];

        $handler = new BatchHandler(
            onCreate: function (array $item) use ($request): array|\WP_Error {
                try {
                    if (!$this->categoryExists($item)) {
                        return $this->unknownCategory();
                    }
                    $service = Service::fromRow($this->buildRowFromPayload($item), $this->currency);
                    $refused = $this->applyFields($service, $item, $overrides);
                    if ($refused !== null) {
                        return $refused;
                    }
                    $this->repo->save($service);
                    $this->syncEmployees($service, $item, $overrides);
                    $items = $this->pipeline([$this->serializer->toArray($service, 'edit')], $request);
                    return $items[0] ?? [];
                } catch (\Throwable $e) {
                    return ErrorFactory::custom('minpin_batch_item_failed', $e->getMessage(), 500);
                }
            },
            onUpdate: function (int $id, array $item) use ($request): array|\WP_Error {
                try {
                    /** @var Service|null $service */
                    $service = $this->repo->findById($id);
                    if ($service === null) {
                        return ErrorFactory::custom('minpin_service_not_found', __('Service not found.', 'minpin'), 404);
                    }
                    if (!$this->categoryExists($item)) {
                        return $this->unknownCategory();
                    }
                    $refused = $this->applyPayloadToService($service, $item, $overrides);
                    if ($refused !== null) {
                        return $refused;
                    }
                    $this->repo->save($service);
                    $this->syncEmployees($service, $item, $overrides);
                    $items = $this->pipeline([$this->serializer->toArray($service, 'edit')], $request);
                    return $items[0] ?? [];
                } catch (\Throwable $e) {
                    return ErrorFactory::custom('minpin_batch_item_failed', $e->getMessage(), 500);
                }
            },
            onDelete: function (int $id) use ($request): array|\WP_Error {
                try {
                    /** @var Service|null $service */
                    $service = $this->repo->findById($id);
                    if ($service === null) {
                        return ErrorFactory::custom('minpin_service_not_found', __('Service not found.', 'minpin'), 404);
                    }
                    $previous = $this->serializer->toArray($service, 'edit');
                    $service->setStatus('trashed');
                    $this->repo->save($service);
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
            'type'        => ['type' => 'string', 'enum' => ['on_premise', 'online']],
            'location_id' => ['type' => 'integer'],
            'employee_id' => ['type' => 'integer'],
            // 0: services without a category.
            'category_id' => ['type' => 'integer', 'minimum' => 0],
            'context'     => ['type' => 'string', 'enum' => ['view', 'edit', 'embed']],
        ];
    }

    /**
     * Build a row array for Service::fromRow from a REST payload (for create). The fields of
     * ServiceFields start from their defaults here and are written by ServiceFields::apply().
     * A wrong price is left out here and refused by applyFields().
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function buildRowFromPayload(array $payload): array
    {
        return [
            'id'                    => null,
            'title'                 => isset($payload['name']) ? (string) $payload['name'] : '',
            'description'           => isset($payload['description']) ? (string) $payload['description'] : '',
            'type'                  => isset($payload['type']) ? (string) $payload['type'] : 'on_premise',
            'status'                => isset($payload['status']) ? (string) $payload['status'] : 'published',
            'price'                 => self::isPrice($payload['price'] ?? null) ? (string) $payload['price'] : '0.00',
            'cost_basis'            => self::isPrice($payload['cost_basis'] ?? null) ? (string) $payload['cost_basis'] : null,
            'duration'              => isset($payload['duration_minutes']) ? (int) $payload['duration_minutes'] : 60,
            'buffer_time_before'    => isset($payload['buffer_before_minutes']) ? (int) $payload['buffer_before_minutes'] : 0,
            'buffer_time_after'     => isset($payload['buffer_after_minutes']) ? (int) $payload['buffer_after_minutes'] : 0,
            'is_group_service'      => isset($payload['capacity_mode']) && $payload['capacity_mode'] === 'group',
            'multiply_price'        => false,
            'is_active'             => true,
            'default_timezone'      => isset($payload['default_timezone']) ? (string) $payload['default_timezone'] : null,
            'default_employee_id'   => isset($payload['default_employee_id']) ? (int) $payload['default_employee_id'] : null,
            'default_location_id'   => isset($payload['default_location_id']) ? (int) $payload['default_location_id'] : null,
            'category_id'           => $this->categoryId($payload),
            'created_at'            => gmdate('Y-m-d H:i:s'),
            'updated_at'            => gmdate('Y-m-d H:i:s'),
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<int, array<string, int|string|null>>|null $overrides set to what syncEmployees() has to write
     */
    private function applyFields(Service $service, array $payload, ?array &$overrides): ?\WP_Error
    {
        foreach (['price', 'cost_basis'] as $field) {
            if (isset($payload[$field]) && !self::isPrice($payload[$field])) {
                return FieldRules::refuse($field, __('Enter the price as a number that is not below zero, for example 12.50.', 'minpin'));
            }
        }
        $read = EmployeeOverrides::read($payload, $service);
        if ($read instanceof \WP_Error) {
            return $read;
        }
        $overrides = $read;

        return ServiceFields::apply($service, $payload, $this->currency);
    }

    private static function isPrice(mixed $value): bool
    {
        return is_scalar($value) && preg_match('/^\d{1,10}(\.\d{1,4})?$/D', (string) $value) === 1;
    }

    /**
     * A refused payload leaves the service as it was.
     *
     * @param array<string, mixed> $payload
     * @param array<int, array<string, int|string|null>>|null $overrides see applyFields()
     */
    private function applyPayloadToService(Service $service, array $payload, ?array &$overrides): ?\WP_Error
    {
        $refused = $this->applyFields($service, $payload, $overrides);
        if ($refused !== null) {
            return $refused;
        }

        $allowed = [
            'name', 'description', 'type', 'status', 'price', 'cost_basis',
            'duration_minutes', 'buffer_before_minutes', 'buffer_after_minutes',
            'capacity_mode',
            'default_timezone', 'default_employee_id', 'default_location_id',
            'category_id',
        ];
        foreach ($allowed as $field) {
            if (!array_key_exists($field, $payload)) {
                continue;
            }
            $value = $payload[$field];
            match ($field) {
                'name'                  => $service->setTitle((string) $value),
                'description'           => $service->setDescription((string) $value),
                'type'                  => $service->setType((string) $value),
                'status'                => $service->setStatus((string) $value),
                'price'                 => $service->setPrice(Money::from((string) $value, $this->currency)),
                'cost_basis'            => $service->setCostBasis(
                    $value === null ? null : Money::from((string) $value, $this->currency)
                ),
                'duration_minutes'      => $service->setDuration((int) $value),
                'buffer_before_minutes' => $service->setBufferTimeBefore((int) $value),
                'buffer_after_minutes'  => $service->setBufferTimeAfter((int) $value),
                'capacity_mode'         => $service->setIsGroupService($value === 'group'),
                'default_timezone'      => $service->setDefaultTimezone(
                    $value === null ? null : (string) $value
                ),
                'default_employee_id'   => $service->setDefaultEmployeeId(
                    $value === null ? null : (int) $value
                ),
                'default_location_id'   => $service->setDefaultLocationId(
                    $value === null ? null : (int) $value
                ),
                'category_id'           => $service->setCategoryId($this->categoryId($payload)),
            };
        }

        return null;
    }

    /**
     * The category in the payload; null, 0 and '' all mean "without a category".
     *
     * @param array<string, mixed> $payload
     */
    private function categoryId(array $payload): ?int
    {
        return (int) ($payload['category_id'] ?? 0) ?: null;
    }

    /** @param array<string, mixed> $payload */
    private function categoryExists(array $payload): bool
    {
        $id = $this->categoryId($payload);

        return $id === null || $this->categories?->findById($id) !== null;
    }

    private function unknownCategory(): \WP_Error
    {
        return ErrorFactory::custom('minpin_invalid_category', __('This category no longer exists.', 'minpin'), 400);
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<int, array<string, int|string|null>>|null $overrides null = keep them
     */
    private function syncEmployees(Service $service, array $payload, ?array $overrides): void
    {
        $id     = $service->getId();
        $people = is_array($payload['employees'] ?? null);
        if ($id === null || (!$people && $overrides === null)) {
            return;
        }
        if ($people) {
            $this->seRepo->syncForService($id, array_map('intval', $payload['employees']));
        }
        if ($overrides !== null) {
            $this->seRepo->setOverrides($id, $overrides);
        }
        $service->setVariations($this->seRepo->findByService($id));
    }
}
