<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest;

use MinPin\Modules\Appointment\Entities\Location;
use MinPin\Modules\Appointment\Repositories\LocationRepository;
use MinPin\Modules\Appointment\Rest\Shared\BatchHandler;
use MinPin\Modules\Appointment\Rest\Shared\FieldRules;
use MinPin\Modules\Appointment\Rest\Shared\ResourceDeleteResult;
use MinPin\Modules\Appointment\Rest\Shared\SoftStatusTrait;
use MinPin\WordPress\Rest\AbstractWcStyleController;
use MinPin\WordPress\Rest\CapChecker;
use MinPin\WordPress\Rest\CollectionParams;
use MinPin\WordPress\Rest\ErrorFactory;
use MinPin\WordPress\Rest\ResponsePipeline;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

class LocationsController extends AbstractWcStyleController
{
    use SoftStatusTrait;

    public function __construct(
        private readonly LocationRepository $repo,
        private readonly LocationsSerializer $serializer,
        private readonly CollectionParams $collectionParams,
        ResponsePipeline $pipeline,
        CapChecker $capChecker,
    ) {
        parent::__construct($pipeline, $capChecker);
    }

    public function resource_name(): string
    {
        return 'locations';
    }

    public function get_item_schema(): array
    {
        return $this->serializer->schema();
    }

    public function required_cap_for(string $method, string $context): ?string
    {
        if ($method === 'GET') {
            return $context === 'edit' ? 'minpin_manage_locations' : null;
        }

        return 'minpin_manage_locations';
    }

    public function embed_providers(): array
    {
        return [
            new LocationsEmbedProvider('services'),
            new LocationsEmbedProvider('employees'),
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
            filterWhitelist: ['status', 'country', 'city', 'timezone'],
            orderbyWhitelist: ['id', 'date_created_gmt', 'name', 'sort_order'],
        );

        $filters = [
            'page'     => $query->page,
            'per_page' => $query->perPage,
            'orderby'  => $query->orderby,
            'order'    => $query->order,
        ];

        foreach (['country', 'city', 'timezone'] as $k) {
            if (isset($query->filters[$k])) {
                $filters[$k] = $query->filters[$k];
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

        $locations = $this->repo->findAll($filters);
        $total = $this->repo->count($filters);

        $context = $request->get_param('context') ?: 'view';
        $items = array_map(
            fn(Location $loc) => $this->serializer->toArray($loc, $context),
            $locations,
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
        /** @var Location|null $location */
        $location = $this->repo->findById($id);
        if ($location === null) {
            return ErrorFactory::custom('minpin_location_not_found', __('Location not found.', 'minpin'), 404);
        }

        if (!$this->mayReadUnpublished() && $location->getStatus() !== 'published') {
            return ErrorFactory::custom('minpin_location_not_found', __('Location not found.', 'minpin'), 404);
        }

        $context = $request->get_param('context') ?: 'view';
        $items = $this->pipeline([$this->serializer->toArray($location, $context)], $request);
        return new WP_REST_Response($items[0] ?? [], 200);
    }

    /**
     * Draft and trashed locations are back-office records: only who manages locations reads them.
     * Everyone else, signed in or not, sees the published catalogue of the booking form.
     */
    private function mayReadUnpublished(): bool
    {
        return function_exists('is_user_logged_in') && is_user_logged_in()
            && $this->capChecker->can('minpin_manage_locations');
    }

    public function create_item($request): WP_REST_Response|\WP_Error
    {
        $payload = $request->get_json_params() ?: $request->get_body_params() ?: [];
        $refused = FieldRules::checkCommon($payload);
        if ($refused !== null) {
            return $refused;
        }

        $row = $this->buildRowFromPayload($payload);
        $location = Location::fromRow($row);
        $this->repo->save($location);

        $items = $this->pipeline([$this->serializer->toArray($location, 'edit')], $request);
        return new WP_REST_Response($items[0] ?? [], 201);
    }

    public function update_item($request): WP_REST_Response|\WP_Error
    {
        $id = (int) $request->get_param('id');
        /** @var Location|null $location */
        $location = $this->repo->findById($id);
        if ($location === null) {
            return ErrorFactory::custom('minpin_location_not_found', __('Location not found.', 'minpin'), 404);
        }

        $payload = $request->get_json_params() ?: $request->get_body_params() ?: [];
        $refused = FieldRules::checkCommon($payload);
        if ($refused !== null) {
            return $refused;
        }
        $this->applyPayloadToLocation($location, $payload);
        $this->repo->save($location);

        $items = $this->pipeline([$this->serializer->toArray($location, 'edit')], $request);
        return new WP_REST_Response($items[0] ?? [], 200);
    }

    public function delete_item($request): WP_REST_Response|\WP_Error
    {
        $id = (int) $request->get_param('id');
        /** @var Location|null $location */
        $location = $this->repo->findById($id);
        if ($location === null) {
            return ErrorFactory::custom('minpin_location_not_found', __('Location not found.', 'minpin'), 404);
        }

        $force = $request->get_param('force');
        $force = $force === true || $force === 'true' || $force === 1;

        if ($force) {
            if (!$this->capChecker->can('minpin_manage_locations')) {
                return ErrorFactory::insufficientCapability('minpin_manage_locations');
            }
            if ($this->repo->hasServiceReferences($id)) {
                return ErrorFactory::custom(
                    'minpin_location_referenced',
                    __('Location is referenced by services; detach first or use soft delete.', 'minpin'),
                    409,
                );
            }
            if ($this->repo->hasActiveBookings($id)) {
                return ErrorFactory::custom(
                    'minpin_location_has_bookings',
                    __('Location has active bookings; resolve them first.', 'minpin'),
                    409,
                );
            }
            $previous = $this->serializer->toArray($location, 'edit');
            $this->repo->delete($location);
            return new WP_REST_Response(ResourceDeleteResult::force($id, $previous)->toArray(), 200);
        }

        // Soft delete — set status to trashed
        $previous = $this->serializer->toArray($location, 'edit');
        $location->setStatus('trashed');
        $this->repo->save($location);
        return new WP_REST_Response(ResourceDeleteResult::soft($id, $previous)->toArray(), 200);
    }

    public function handle_batch($request): WP_REST_Response|\WP_Error
    {
        $payload = $request->get_json_params() ?: $request->get_body_params() ?: [];

        $handler = new BatchHandler(
            onCreate: function (array $item) use ($request): array|\WP_Error {
                $refused = FieldRules::checkCommon($item);
                if ($refused !== null) {
                    return $refused;
                }
                try {
                    $row = $this->buildRowFromPayload($item);
                    $location = Location::fromRow($row);
                    $this->repo->save($location);
                    $items = $this->pipeline([$this->serializer->toArray($location, 'edit')], $request);
                    return $items[0] ?? [];
                } catch (\Throwable $e) {
                    return ErrorFactory::custom('minpin_batch_item_failed', $e->getMessage(), 500);
                }
            },
            onUpdate: function (int $id, array $item) use ($request): array|\WP_Error {
                $refused = FieldRules::checkCommon($item);
                if ($refused !== null) {
                    return $refused;
                }
                try {
                    /** @var Location|null $location */
                    $location = $this->repo->findById($id);
                    if ($location === null) {
                        return ErrorFactory::custom('minpin_location_not_found', __('Location not found.', 'minpin'), 404);
                    }
                    $this->applyPayloadToLocation($location, $item);
                    $this->repo->save($location);
                    $items = $this->pipeline([$this->serializer->toArray($location, 'edit')], $request);
                    return $items[0] ?? [];
                } catch (\Throwable $e) {
                    return ErrorFactory::custom('minpin_batch_item_failed', $e->getMessage(), 500);
                }
            },
            onDelete: function (int $id) use ($request): array|\WP_Error {
                try {
                    /** @var Location|null $location */
                    $location = $this->repo->findById($id);
                    if ($location === null) {
                        return ErrorFactory::custom('minpin_location_not_found', __('Location not found.', 'minpin'), 404);
                    }
                    $previous = $this->serializer->toArray($location, 'edit');
                    $location->setStatus('trashed');
                    $this->repo->save($location);
                    return ResourceDeleteResult::soft($id, $previous)->toArray();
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
            'page'     => ['type' => 'integer', 'default' => 1,  'minimum' => 1],
            'per_page' => ['type' => 'integer', 'default' => 10, 'minimum' => 1, 'maximum' => 100],
            'search'   => ['type' => 'string'],
            'orderby'  => ['type' => 'string', 'enum' => ['id', 'date_created_gmt', 'name', 'sort_order']],
            'order'    => ['type' => 'string', 'enum' => ['asc', 'desc']],
            'status'   => ['type' => 'string'],
            'country'  => ['type' => 'string'],
            'city'     => ['type' => 'string'],
            'timezone' => ['type' => 'string'],
            'context'  => ['type' => 'string', 'enum' => ['view', 'edit', 'embed']],
        ];
    }

    /**
     * Build a row array for Location::fromRow from a REST payload (for create).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function buildRowFromPayload(array $payload): array
    {
        return [
            'id'         => null,
            'name'       => isset($payload['name']) ? (string) $payload['name'] : '',
            'status'     => isset($payload['status']) ? (string) $payload['status'] : 'published',
            'info'       => (string) ($payload['description'] ?? ''),
            'timezone'   => isset($payload['timezone']) ? (string) $payload['timezone'] : null,
            'address'    => isset($payload['address']) ? (string) $payload['address'] : null,
            'city'       => isset($payload['city']) ? (string) $payload['city'] : null,
            'country'    => isset($payload['country']) ? (string) $payload['country'] : null,
            'postcode'   => isset($payload['postcode']) ? (string) $payload['postcode'] : null,
            'phone'      => isset($payload['phone']) ? (string) $payload['phone'] : null,
            'email'      => isset($payload['email']) ? (string) $payload['email'] : null,
            'lat'        => isset($payload['lat']) ? (float) $payload['lat'] : null,
            'lng'        => isset($payload['lng']) ? (float) $payload['lng'] : null,
            'is_active'  => true,
            'color'      => (string) ($payload['color'] ?? '#3858e9'),
            'sort_order' => (int) ($payload['sort_order'] ?? 0),
            'created_at' => gmdate('Y-m-d H:i:s'),
            'updated_at' => gmdate('Y-m-d H:i:s'),
        ];
    }

    /** @param array<string, mixed> $payload */
    private function applyPayloadToLocation(Location $location, array $payload): void
    {
        $allowed = [
            'name', 'status', 'description', 'timezone', 'address', 'city',
            'country', 'postcode', 'phone', 'email', 'lat', 'lng',
            'color', 'sort_order',
        ];
        foreach ($allowed as $field) {
            if (!array_key_exists($field, $payload)) {
                continue;
            }
            $value = $payload[$field];
            match ($field) {
                'name'     => $location->setName((string) $value),
                'status'   => $location->setStatus((string) $value),
                'description' => $location->setInfo((string) ($value ?? '')),
                'timezone' => $location->setTimezone($value === null ? null : (string) $value),
                'address'  => $location->setAddress($value === null ? null : (string) $value),
                'city'     => $location->setCity($value === null ? null : (string) $value),
                'country'  => $location->setCountry($value === null ? null : (string) $value),
                'postcode' => $location->setPostcode($value === null ? null : (string) $value),
                'phone'    => $location->setPhone($value === null ? null : (string) $value),
                'email'    => $location->setEmail($value === null ? null : (string) $value),
                'lat'      => $location->setLat($value === null ? null : (float) $value),
                'lng'      => $location->setLng($value === null ? null : (float) $value),
                'color'      => $location->setColor((string) $value),
                'sort_order' => $location->setSortOrder((int) $value),
            };
        }
    }
}
