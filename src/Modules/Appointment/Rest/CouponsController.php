<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest;

use MinPin\Core\Coupons\CouponDirectory;
use MinPin\Core\Exceptions\DuplicateKeyException;
use MinPin\Modules\Appointment\Entities\CouponData;
use MinPin\Modules\Appointment\Rest\Shared\BatchHandler;
use MinPin\Modules\Appointment\Rest\Shared\ResourceDeleteResult;
use MinPin\WordPress\Rest\AbstractWcStyleController;
use MinPin\WordPress\Rest\CapChecker;
use MinPin\WordPress\Rest\CollectionParams;
use MinPin\WordPress\Rest\ErrorFactory;
use MinPin\WordPress\Rest\ResponsePipeline;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

class CouponsController extends AbstractWcStyleController
{
    public function __construct(
        private readonly CouponDirectory $repo,
        private readonly CouponsSerializer $serializer,
        private readonly CollectionParams $collectionParams,
        ResponsePipeline $pipeline,
        CapChecker $capChecker,
    ) {
        parent::__construct($pipeline, $capChecker);
    }

    public function resource_name(): string
    {
        return 'coupons';
    }

    public function get_item_schema(): array
    {
        return $this->serializer->schema();
    }

    public function required_cap_for(string $method, string $context): ?string
    {
        // All coupon management requires auth. Public validate is a separate controller.
        return 'minpin_manage_coupons';
    }

    public function embed_providers(): array
    {
        return [
            new CouponsEmbedProvider('services'),
            new CouponsEmbedProvider('bookings_used'),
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
            filterWhitelist: ['search', 'discount_type'],
            orderbyWhitelist: ['id', 'code'],
        );

        $filters = [
            'page'     => $query->page,
            'per_page' => $query->perPage,
            'orderby'  => $query->orderby,
            'order'    => $query->order,
        ];

        if ($query->search !== null) {
            $filters['search'] = $query->search;
        }

        if (isset($query->filters['discount_type'])) {
            $filters['discount_type'] = $query->filters['discount_type'];
        }

        $coupons = $this->repo->findAll($filters);
        $total   = $this->repo->count($filters);

        $context = $request->get_param('context') ?: 'view';
        $items = array_map(
            fn(CouponData $c) => $this->serializer->toArray($c, $context),
            $coupons,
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
        $coupon = $this->repo->findById($id);
        if ($coupon === null) {
            return ErrorFactory::custom('minpin_coupon_not_found', __('Coupon not found.', 'minpin'), 404);
        }

        $context = $request->get_param('context') ?: 'view';
        $items = $this->pipeline([$this->serializer->toArray($coupon, $context)], $request);
        return new WP_REST_Response($items[0] ?? [], 200);
    }

    public function create_item($request): WP_REST_Response|\WP_Error
    {
        $payload = $request->get_json_params() ?: $request->get_body_params() ?: [];

        $code = isset($payload['code']) && (string) $payload['code'] !== ''
            ? strtoupper((string) $payload['code'])
            : strtoupper(bin2hex(random_bytes(4)));

        // Uniqueness check
        if ($this->repo->findByCode($code) !== null) {
            return ErrorFactory::custom('minpin_coupon_code_conflict', __('Coupon code already exists.', 'minpin'), 409);
        }

        $coupon = $this->buildCouponFromPayload(0, $code, $payload);
        $saved  = $this->save($coupon);
        if ($saved instanceof \WP_Error) {
            return $saved;
        }

        $items = $this->pipeline([$this->serializer->toArray($saved, 'edit')], $request);
        return new WP_REST_Response($items[0] ?? [], 201);
    }

    public function update_item($request): WP_REST_Response|\WP_Error
    {
        $id = (int) $request->get_param('id');
        $coupon = $this->repo->findById($id);
        if ($coupon === null) {
            return ErrorFactory::custom('minpin_coupon_not_found', __('Coupon not found.', 'minpin'), 404);
        }

        $payload = $request->get_json_params() ?: $request->get_body_params() ?: [];

        // If code is being changed, verify uniqueness (excluding current id)
        $newCode = isset($payload['code']) && (string) $payload['code'] !== ''
            ? strtoupper((string) $payload['code'])
            : $coupon->code;

        if ($newCode !== $coupon->code) {
            $existing = $this->repo->findByCode($newCode);
            if ($existing !== null && $existing->id !== $id) {
                return ErrorFactory::custom('minpin_coupon_code_conflict', __('Coupon code already exists.', 'minpin'), 409);
            }
        }

        $updated = $this->applyPayloadToCoupon($coupon, $newCode, $payload);
        $saved   = $this->save($updated);
        if ($saved instanceof \WP_Error) {
            return $saved;
        }

        $items = $this->pipeline([$this->serializer->toArray($saved, 'edit')], $request);
        return new WP_REST_Response($items[0] ?? [], 200);
    }

    public function delete_item($request): WP_REST_Response|\WP_Error
    {
        $id = (int) $request->get_param('id');
        $coupon = $this->repo->findById($id);
        if ($coupon === null) {
            return ErrorFactory::custom('minpin_coupon_not_found', __('Coupon not found.', 'minpin'), 404);
        }

        $force = $request->get_param('force');
        $force = $force === true || $force === 'true' || $force === 1;

        if (!$force) {
            return ErrorFactory::custom(
                'minpin_delete_requires_force',
                'Coupons support only force delete; pass ?force=true.',
                400,
            );
        }

        $previous = $this->serializer->toArray($coupon, 'edit');
        $this->repo->delete($coupon);
        return new WP_REST_Response(ResourceDeleteResult::force($id, $previous)->toArray(), 200);
    }

    public function handle_batch($request): WP_REST_Response|\WP_Error
    {
        $payload = $request->get_json_params() ?: $request->get_body_params() ?: [];

        $handler = new BatchHandler(
            onCreate: function (array $item) use ($request): array|\WP_Error {
                try {
                    $code = isset($item['code']) && (string) $item['code'] !== ''
                        ? strtoupper((string) $item['code'])
                        : strtoupper(bin2hex(random_bytes(4)));

                    if ($this->repo->findByCode($code) !== null) {
                        return ErrorFactory::custom('minpin_coupon_code_conflict', __('Coupon code already exists.', 'minpin'), 409);
                    }

                    $coupon = $this->buildCouponFromPayload(0, $code, $item);
                    $saved  = $this->save($coupon);
                    if ($saved instanceof \WP_Error) {
                        return $saved;
                    }
                    $items  = $this->pipeline([$this->serializer->toArray($saved, 'edit')], $request);
                    return $items[0] ?? [];
                } catch (\Throwable $e) {
                    return ErrorFactory::custom('minpin_batch_item_failed', $e->getMessage(), 500);
                }
            },
            onUpdate: function (int $id, array $item) use ($request): array|\WP_Error {
                try {
                    $coupon = $this->repo->findById($id);
                    if ($coupon === null) {
                        return ErrorFactory::custom('minpin_coupon_not_found', __('Coupon not found.', 'minpin'), 404);
                    }

                    $newCode = isset($item['code']) && (string) $item['code'] !== ''
                        ? strtoupper((string) $item['code'])
                        : $coupon->code;

                    if ($newCode !== $coupon->code) {
                        $existing = $this->repo->findByCode($newCode);
                        if ($existing !== null && $existing->id !== $id) {
                            return ErrorFactory::custom('minpin_coupon_code_conflict', __('Coupon code already exists.', 'minpin'), 409);
                        }
                    }

                    $updated = $this->applyPayloadToCoupon($coupon, $newCode, $item);
                    $saved   = $this->save($updated);
                    if ($saved instanceof \WP_Error) {
                        return $saved;
                    }
                    $items   = $this->pipeline([$this->serializer->toArray($saved, 'edit')], $request);
                    return $items[0] ?? [];
                } catch (\Throwable $e) {
                    return ErrorFactory::custom('minpin_batch_item_failed', $e->getMessage(), 500);
                }
            },
            onDelete: function (int $id): array|\WP_Error {
                try {
                    $coupon = $this->repo->findById($id);
                    if ($coupon === null) {
                        return ErrorFactory::custom('minpin_coupon_not_found', __('Coupon not found.', 'minpin'), 404);
                    }
                    $previous = $this->serializer->toArray($coupon, 'edit');
                    $this->repo->delete($coupon);
                    return ResourceDeleteResult::force($id, $previous)->toArray();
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
            'page'          => ['type' => 'integer', 'default' => 1,  'minimum' => 1],
            'per_page'      => ['type' => 'integer', 'default' => 10, 'minimum' => 1, 'maximum' => 100],
            'search'        => ['type' => 'string'],
            'orderby'       => ['type' => 'string', 'enum' => ['id', 'code']],
            'order'         => ['type' => 'string', 'enum' => ['asc', 'desc']],
            'discount_type' => ['type' => 'string', 'enum' => ['percentage', 'fixed']],
            'context'       => ['type' => 'string', 'enum' => ['view', 'edit', 'embed']],
        ];
    }

    /** The code check before a save can lose a race; the unique index then answers here. */
    private function save(CouponData $coupon): CouponData|\WP_Error
    {
        if ($coupon->minDate !== null && $coupon->maxDate !== null && $coupon->minDate > $coupon->maxDate) {
            return ErrorFactory::custom('rest_invalid_param', __('The last visit day is before the first one.', 'minpin'), 400);
        }
        if (preg_match('/^\d{1,10}(\.\d{1,4})?$/D', $coupon->amount) !== 1) {
            return ErrorFactory::custom('rest_invalid_param', __('Enter the discount as a number that is not below zero.', 'minpin'), 400);
        }
        if ($coupon->isPercentage() && (float) $coupon->amount > 100) {
            return ErrorFactory::custom('rest_invalid_param', __('A discount cannot be more than 100%.', 'minpin'), 400);
        }
        try {
            return $this->repo->save($coupon);
        } catch (DuplicateKeyException) {
            return ErrorFactory::custom('minpin_coupon_code_conflict', __('Coupon code already exists.', 'minpin'), 409);
        } catch (\InvalidArgumentException $e) {
            return ErrorFactory::custom('rest_invalid_param', $e->getMessage(), 400);
        }
    }

    /**
     * Build a new CouponData from a REST payload.
     *
     * @param array<string, mixed> $payload
     */
    private function buildCouponFromPayload(int $id, string $code, array $payload): CouponData
    {
        return new CouponData(
            id: $id,
            code: $code,
            description: isset($payload['description']) ? (string) $payload['description'] : '',
            type: isset($payload['discount_type']) ? (string) $payload['discount_type'] : 'fixed',
            amount: isset($payload['amount']) ? (string) $payload['amount'] : '0.00',
            expirationDate: isset($payload['date_expires']) && $payload['date_expires'] !== ''
                ? (string) $payload['date_expires']
                : null,
            serviceIds: isset($payload['service_ids']) && is_array($payload['service_ids'])
                ? array_map('intval', $payload['service_ids'])
                : [],
            minDate: isset($payload['min_date']) && $payload['min_date'] !== ''
                ? (string) $payload['min_date']
                : null,
            maxDate: isset($payload['max_date']) && $payload['max_date'] !== ''
                ? (string) $payload['max_date']
                : null,
            usageLimit: isset($payload['max_usage']) ? (int) $payload['max_usage'] : 0,
            usageCount: 0,
            isPublic: isset($payload['is_public']) ? (bool) $payload['is_public'] : false,
        );
    }

    /**
     * Apply an update payload to an existing CouponData (returns new immutable instance).
     *
     * @param array<string, mixed> $payload
     */
    private function applyPayloadToCoupon(CouponData $coupon, string $code, array $payload): CouponData
    {
        return new CouponData(
            id: $coupon->id,
            code: $code,
            description: array_key_exists('description', $payload)
                ? (string) $payload['description']
                : $coupon->description,
            type: array_key_exists('discount_type', $payload)
                ? (string) $payload['discount_type']
                : $coupon->type,
            amount: array_key_exists('amount', $payload)
                ? (string) $payload['amount']
                : $coupon->amount,
            expirationDate: array_key_exists('date_expires', $payload)
                ? ($payload['date_expires'] !== '' && $payload['date_expires'] !== null
                    ? (string) $payload['date_expires']
                    : null)
                : $coupon->expirationDate,
            serviceIds: array_key_exists('service_ids', $payload) && is_array($payload['service_ids'])
                ? array_map('intval', $payload['service_ids'])
                : $coupon->serviceIds,
            minDate: array_key_exists('min_date', $payload)
                ? ($payload['min_date'] !== '' && $payload['min_date'] !== null
                    ? (string) $payload['min_date']
                    : null)
                : $coupon->minDate,
            maxDate: array_key_exists('max_date', $payload)
                ? ($payload['max_date'] !== '' && $payload['max_date'] !== null
                    ? (string) $payload['max_date']
                    : null)
                : $coupon->maxDate,
            usageLimit: array_key_exists('max_usage', $payload)
                ? (int) $payload['max_usage']
                : $coupon->usageLimit,
            // Read-only (D14): the payload never changes it and CouponRepository::save() ignores it on update.
            usageCount: $coupon->usageCount,
            isPublic: array_key_exists('is_public', $payload)
                ? (bool) $payload['is_public']
                : $coupon->isPublic,
        );
    }
}
