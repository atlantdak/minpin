<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest;

use MinPin\Core\Exceptions\DuplicateKeyException;
use MinPin\Modules\Appointment\Customers\UpcomingContacts;
use MinPin\Core\Customers\Customer;
use MinPin\Core\Customers\CustomerEraseServiceInterface;
use MinPin\Core\Customers\CustomerExportServiceInterface;
use MinPin\Core\Customers\CustomerHardDeleteServiceInterface;
use MinPin\Core\Customers\CustomerRepository;
use MinPin\Core\Customers\CustomerDirectory;
use MinPin\Core\Customers\CustomerStatsService;
use MinPin\Core\Identity\CustomerMatchService;
use MinPin\Core\Identity\MatchResult;
use MinPin\Modules\Appointment\Customers\ScopedCustomerRepository;
use MinPin\Modules\Appointment\Scope\BookingScope;
use MinPin\Modules\Appointment\Scope\BookingScopeSource;
use MinPin\Modules\Appointment\Scope\UnscopedSurfaceGate;
use MinPin\WordPress\Rest\AbstractWcStyleController;
use MinPin\WordPress\Rest\CapChecker;
use MinPin\WordPress\Rest\CollectionParams;
use MinPin\WordPress\Rest\ErrorFactory;
use MinPin\WordPress\Rest\ResponsePipeline;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

class CustomersController extends AbstractWcStyleController
{
    /** Erase (anonymise) and hard delete cannot be undone: a right of its own, next to managing. */
    private const ERASE_CAP = 'minpin_erase_customers';

    /** The export file holds contacts, payments and the activity log, so it takes every one of them. */
    private const EXPORT_CAPS = ['minpin_read_customers_pii', 'minpin_read_payments', 'minpin_view_activity_log'];

    /** Linking a WordPress account opens the customer's bookings to it (as spec D6 for employees). */
    private const LINK_ACCOUNT_CAP = 'minpin_assign_user_to_employee';

    public function __construct(
        private readonly CustomerDirectory $repo,
        private readonly CustomersSerializer $serializer,
        private readonly CollectionParams $collectionParams,
        ResponsePipeline $pipeline,
        CapChecker $capChecker,
        private readonly ?CustomerRepository $innerRepo = null,
        private readonly ?CustomerMatchService $matchService = null,
        private readonly ?CustomerEraseServiceInterface $eraseService = null,
        private readonly ?CustomerHardDeleteServiceInterface $hardDeleteService = null,
        private readonly ?CustomerExportServiceInterface $exportService = null,
        /** Booking counters for GET /customers and GET /customers/{id} (spec F47). Null → zeros. */
        private readonly ?CustomerStatsService $statsService = null,
        /** Both serve a viewer who reads customers by location; without them such a viewer sees none. */
        private readonly ?BookingScopeSource $scope = null,
        private readonly ?ScopedCustomerRepository $scopedCustomers = null,
        private readonly ?UpcomingContacts $upcomingContacts = null,
    ) {
        parent::__construct($pipeline, $capChecker);
    }

    public function resource_name(): string
    {
        return 'customers';
    }

    public function get_item_schema(): array
    {
        return $this->serializer->schema();
    }

    public function required_cap_for(string $method, string $context): ?string
    {
        // Writes + GET collection require full manage cap.
        // GET single item is OR-gated below in permission_callback to accept
        // either minpin_manage_customers OR minpin_read_customers_pii.
        return 'minpin_manage_customers';
    }

    /**
     * Override base OR-gate for GET /customers/{id}: spec §3.3 allows readers with
     * either `minpin_manage_customers` or `minpin_read_customers_pii`. All other
     * routes fall through to the base-class single-cap chain.
     *
     * @return bool|\WP_Error
     */
    public function permission_callback(WP_REST_Request $request)
    {
        $method = strtoupper($request->get_method() ?: 'GET');
        // From the path only: get_param() would also take ?id= on the list route.
        $isItemRead = $method === 'GET' && isset($request->get_url_params()['id']);

        // Every customer on the site sits behind these capabilities: a scoped user is refused — but
        // for a branch manager reading the customers of the visible bookings — even when a combined role or a per-user grant gave them one.
        $gate   = new UnscopedSurfaceGate($this->capChecker);
        $scoped = $gate->check();
        if ($scoped !== null) {
            if ($method === 'GET' && $gate->mayReadCustomersInScope()) {
                return true;
            }
            return $scoped;
        }

        if ($isItemRead) {
            if (!function_exists('is_user_logged_in') || !is_user_logged_in()) {
                return ErrorFactory::forbidden(__('Authentication required.', 'minpin'));
            }
            if ($this->capChecker->can('minpin_manage_customers')
                || $this->capChecker->can('minpin_read_customers_pii')) {
                return true;
            }
            return ErrorFactory::insufficientCapability('minpin_manage_customers');
        }

        $allowed = parent::permission_callback($request);
        if ($allowed === true && $method === 'DELETE' && !$this->capChecker->can(self::ERASE_CAP)) {
            return ErrorFactory::insufficientCapability(self::ERASE_CAP);
        }

        return $allowed;
    }

    /** @return bool|\WP_Error */
    public function export_permission_callback(WP_REST_Request $request)
    {
        // The file is made from the whole profile: no scoped reading here.
        $allowed = (new UnscopedSurfaceGate($this->capChecker))->check() ?? $this->permission_callback($request);
        if ($allowed !== true) {
            return $allowed;
        }
        foreach (self::EXPORT_CAPS as $cap) {
            if (!$this->capChecker->can($cap)) {
                return ErrorFactory::insufficientCapability($cap);
            }
        }

        return true;
    }

    /** @param array<string, mixed> $payload */
    private function refuseAccountLink(array $payload, ?int $current): ?\WP_Error
    {
        if (!array_key_exists('wp_user_id', $payload)) {
            return null;
        }
        $requested = $payload['wp_user_id'] === null ? null : (int) $payload['wp_user_id'];
        if ($requested === $current) {
            return null;
        }
        if ($this->capChecker->can(self::LINK_ACCOUNT_CAP)) {
            // An id nobody has yet would open the bookings to whoever registers next.
            return $requested === null || get_userdata($requested) !== false
                ? null
                : ErrorFactory::custom('rest_invalid_param', 'There is no user with this id.', 400, ['params' => ['wp_user_id']]);
        }

        return ErrorFactory::insufficientCapability(self::LINK_ACCOUNT_CAP);
    }

    public function embed_providers(): array
    {
        return [new CustomersEmbedProvider()];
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

        register_rest_route($this->namespace, '/' . $this->rest_base . '/(?P<id>[\d]+)/export', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'export_item'],
            'permission_callback' => [$this, 'export_permission_callback'],
            'args'                => ['id' => ['type' => 'integer', 'sanitize_callback' => 'absint']],
        ]);
    }

    public function get_items($request): WP_REST_Response
    {
        if ((new UnscopedSurfaceGate($this->capChecker))->isScopedUser()) {
            return $this->scopedList($request);
        }

        $query = $this->collectionParams->parse(
            $request,
            filterWhitelist: ['potential_duplicate_of', 'is_erased'],
            orderbyWhitelist: ['id', 'date_created_gmt', 'last_name'],
        );

        $filters = [
            'page'     => $query->page,
            'per_page' => $query->perPage,
            'orderby'  => $query->orderby,
            'order'    => $query->order,
            'after'    => $query->after,
            'before'   => $query->before,
        ];
        foreach (['potential_duplicate_of', 'is_erased'] as $k) {
            if (isset($query->filters[$k])) {
                $raw = $query->filters[$k];
                $filters[$k] = is_array($raw) ? $raw[0] : $raw;
            }
        }

        if ($query->search !== null) {
            $rows  = $this->repo->search($query->search, $filters);
            $total = $this->repo->countSearch($query->search, $filters);
        } else {
            $rows  = $this->repo->findMany($filters);
            $total = $this->repo->count($filters);
        }

        $context = $request->get_param('context') ?: 'view';
        // Spec F47: counters for the whole page in one batched read.
        $stats = $this->statsFor(array_map(static fn (array $row): int => (int) ($row['id'] ?? 0), $rows));
        $items = array_map(
            fn(array $row) => $this->serializer->toArray(
                Customer::fromRow($row),
                $context,
                $stats[(int) ($row['id'] ?? 0)] ?? null,
            ),
            $rows,
        );
        $items = $this->pipeline($items, $request);

        $response = new WP_REST_Response($items, 200);
        $response->header('X-WP-Total', (string) $total);
        $response->header('X-WP-TotalPages', (string) max(1, (int) ceil($total / max(1, $query->perPage))));
        return $response;
    }

    /** The scope to read customers by, or null when the viewer may read none. */
    private function readingScope(): ?BookingScope
    {
        return (new UnscopedSurfaceGate($this->capChecker))->mayReadCustomersInScope() ? $this->scope?->current() : null;
    }

    private function scopedList(WP_REST_Request $request): WP_REST_Response
    {
        $query = $this->collectionParams->parse(
            $request,
            filterWhitelist: ['potential_duplicate_of', 'is_erased'],
            orderbyWhitelist: ['id', 'date_created_gmt', 'last_name'],
        );
        $scope = $this->readingScope();
        $rows  = [];
        $total = 0;
        // The profile's dates and duplicates are not shown to this viewer, so a filter by them matches nothing.
        if ($scope !== null && $this->scopedCustomers !== null
            && $query->after === null && $query->before === null && !isset($query->filters['potential_duplicate_of'])
        ) {
            $filters = [
                'search'   => $query->search,
                'orderby'  => $query->orderby === 'last_name' ? 'name' : 'id',
                'order'    => $query->order,
                'page'     => $query->page,
                'per_page' => $query->perPage,
            ];
            if (isset($query->filters['is_erased'])) {
                $filters['is_erased'] = filter_var(((array) $query->filters['is_erased'])[0], FILTER_VALIDATE_BOOLEAN);
            }
            $rows  = $this->scopedCustomers->findMany($scope, $filters);
            $total = $this->scopedCustomers->count($scope, $filters);
        }

        $response = new WP_REST_Response($rows === [] ? [] : $this->scopedItems($scope, $rows, $request), 200);
        $response->header('X-WP-Total', (string) $total);
        $response->header('X-WP-TotalPages', (string) max(1, (int) ceil($total / max(1, $query->perPage))));

        return $response;
    }

    private function scopedItem(int $id, WP_REST_Request $request): WP_REST_Response|\WP_Error
    {
        $scope = $this->readingScope();
        $row   = $scope === null ? null : $this->scopedCustomers?->find($scope, $id);
        if ($scope === null || $row === null) {
            return ErrorFactory::custom('minpin_customer_not_found', __('Customer not found.', 'minpin'), 404);
        }

        return new WP_REST_Response($this->scopedItems($scope, [$row], $request)[0] ?? [], 200);
    }

    /**
     * An allow-list, not the profile with fields removed: a field added to the serializer later
     * does not reach a scoped viewer by itself.
     *
     * @param list<array{id: int, name: string, is_erased: bool}> $rows
     * @return array<int, array<string, mixed>>
     */
    private function scopedItems(BookingScope $scope, array $rows, WP_REST_Request $request): array
    {
        $stats = $this->statsService?->statsFor(
            array_column($rows, 'id'),
            $this->scopedCustomers?->visibleBookings($scope) ?? BookingScope::denyAll()->bookingCondition(''),
        ) ?? [];

        return $this->pipeline(array_map(
            fn (array $row): array => $row + ['stats' => $this->serializer->statsBlock($stats[$row['id']] ?? null)],
            $rows,
        ), $request);
    }

    public function get_item($request): WP_REST_Response|\WP_Error
    {
        $id = (int) $request->get_param('id');
        if ((new UnscopedSurfaceGate($this->capChecker))->isScopedUser()) {
            return $this->scopedItem($id, $request);
        }
        $customer = $this->repo->findById($id);
        if ($customer === null) {
            return ErrorFactory::custom('minpin_customer_not_found', __('Customer not found.', 'minpin'), 404);
        }
        $context = $request->get_param('context') ?: 'view';
        $stats = $this->statsFor([$id]);
        $items = $this->pipeline([$this->serializer->toArray($customer, $context, $stats[$id] ?? null) + $this->removal($customer, $context)], $request);
        return new WP_REST_Response($items[0] ?? [], 200);
    }

    /**
     * For a viewer who may erase: what is in the way of deleting the customer, and what the last erase left.
     *
     * @return array{removal?: array{delete_refused: ?string, failed_addons: list<string>}}
     */
    private function removal(Customer $customer, string $context): array
    {
        if ($context !== 'edit' || $this->eraseService === null || $this->hardDeleteService === null
            || !$this->capChecker->can('minpin_manage_customers') || !$this->capChecker->can(self::ERASE_CAP)
        ) {
            return [];
        }
        $id = (int) $customer->getId();

        return ['removal' => [
            'delete_refused' => $this->hardDeleteService->precheck($id)->errorCode,
            'failed_addons'  => $customer->isErased() ? $this->eraseService->failedAddons($id) : [],
        ]];
    }

    /**
     * Stats rows keyed by customer id, or [] when the service is not wired (spec F47).
     *
     * @param int[] $customerIds
     * @return array<int, array{total_bookings:int, total_spent:string, last_booking_gmt:?string}>
     */
    private function statsFor(array $customerIds): array
    {
        return $this->statsService?->statsFor($customerIds) ?? [];
    }

    public function create_item($request): WP_REST_Response|\WP_Error
    {
        if ($this->innerRepo === null || $this->matchService === null) {
            return ErrorFactory::custom('minpin_internal_error', 'Customer write deps not wired.', 500);
        }

        $payload = $request->get_json_params() ?: $request->get_body_params() ?: [];
        $refused = $this->refuseAccountLink($payload, null);
        if ($refused !== null) {
            return $refused;
        }
        $refused = self::refuseEmail($payload);
        if ($refused !== null) {
            return $refused;
        }
        $email = isset($payload['email']) ? (string) $payload['email'] : null;
        $phone = isset($payload['phone']) ? (string) $payload['phone'] : null;

        $match = $this->matchService->match(['email' => $email, 'phone' => $phone]);
        $status = 201;

        if ($match->customerId !== null) {
            $customer = $this->repo->findById($match->customerId);
            if ($customer === null) {
                return ErrorFactory::custom('minpin_customer_not_found', __('Matched customer missing.', 'minpin'), 404);
            }
            $status = 200;
        } else {
            $row = $this->buildCreatePayload($payload, $match);
            $customer = Customer::fromRow($row);
            try {
                $this->innerRepo->save($customer);
            } catch (DuplicateKeyException) {
                return self::contactTaken();
            }
        }

        $items = $this->pipeline([$this->serializer->toArray($customer, 'edit')], $request);
        return new WP_REST_Response($items[0] ?? [], $status);
    }

    public function update_item($request): WP_REST_Response|\WP_Error
    {
        if ($this->innerRepo === null) {
            return ErrorFactory::custom('minpin_internal_error', 'Customer write deps not wired.', 500);
        }

        $id = (int) $request->get_param('id');
        $customer = $this->repo->findById($id);
        if ($customer === null) {
            return ErrorFactory::custom('minpin_customer_not_found', __('Customer not found.', 'minpin'), 404);
        }

        $payload = $request->get_json_params() ?: $request->get_body_params() ?: [];
        $refused = $this->refuseAccountLink($payload, $customer->getWpUserId());
        if ($refused !== null) {
            return $refused;
        }
        $refused = self::refuseEmail($payload, (string) $customer->getEmail());
        if ($refused !== null) {
            return $refused;
        }
        $before = clone $customer;
        $this->applyWhitelistedUpdates($customer, $payload);
        if ($customer->getPhone() !== $before->getPhone() && $this->matchService !== null) {
            // Bookings are matched by this form of the number: the old one must not stay behind.
            $customer->setPhoneE164($this->matchService->normalizePhone($customer->getPhone()));
        }
        try {
            $this->innerRepo->save($customer);
        } catch (DuplicateKeyException) {
            return self::contactTaken();
        }
        $this->upcomingContacts?->follow($before, $customer);

        $items = $this->pipeline([$this->serializer->toArray($customer, 'edit')], $request);
        return new WP_REST_Response($items[0] ?? [], 200);
    }

    public function delete_item($request): \WP_REST_Response|\WP_Error
    {
        $id = (int) $request->get_param('id');
        $customer = $this->repo->findById($id);
        if ($customer === null) {
            return ErrorFactory::custom('minpin_customer_not_found', __('Customer not found.', 'minpin'), 404);
        }

        $force = $request->get_param('force');
        $force = $force === true || $force === 'true' || $force === 1;

        if ($force) {
            if (!$this->capChecker->can(self::ERASE_CAP)) {
                return ErrorFactory::insufficientCapability(self::ERASE_CAP);
            }
            if ($this->hardDeleteService === null) {
                return ErrorFactory::custom('minpin_internal_error', 'Hard delete service not wired.', 500);
            }
            $decision = $this->hardDeleteService->precheck($customer->getId());
            if (!$decision->allowed) {
                return ErrorFactory::custom(
                    (string) $decision->errorCode,
                    (string) $decision->errorMessage,
                    $decision->status,
                );
            }
            $actorId = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
            $previous = $this->serializer->toArray($customer, 'edit');
            $failedAddons = $this->hardDeleteService->execute($customer, $actorId);
            if ($failedAddons !== []) {
                return ErrorFactory::custom(
                    'minpin_addon_erase_failed',
                    /* translators: %s: names of add-ons. */
                    sprintf(__('The customer was not deleted: these add-ons could not erase their data: %s.', 'minpin'), implode(', ', $failedAddons)),
                    409,
                );
            }
            return new \WP_REST_Response(
                ['deleted' => true, 'id' => $customer->getId(), 'force' => true, 'previous' => $previous],
                200,
            );
        }

        if ($this->eraseService === null) {
            return ErrorFactory::custom('minpin_internal_error', 'Erase service not wired.', 500);
        }

        $actorId = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        $result = $this->eraseService->erase($customer, $actorId);

        return new \WP_REST_Response([
            'deleted'       => true,
            'id'            => $result->id,
            'previous'      => $result->previous,
            'erased_at_gmt' => $result->erasedAtGmt,
            'failed_addons' => $result->failedAddons,
        ], 200);
    }

    public function export_item($request): \WP_REST_Response|\WP_Error
    {
        $id = (int) $request->get_param('id');
        $customer = $this->repo->findById($id);
        if ($customer === null) {
            return ErrorFactory::custom('minpin_customer_not_found', __('Customer not found.', 'minpin'), 404);
        }
        if ($this->exportService === null) {
            return ErrorFactory::custom('minpin_internal_error', 'Export service not wired.', 500);
        }
        $dump = $this->exportService->export($customer);
        $response = new \WP_REST_Response($dump, 200);
        $response->header('Content-Disposition', sprintf('attachment; filename="customer-%d-export.json"', $id));
        return $response;
    }

    /** @return array<string, mixed> */
    private function collection_args(): array
    {
        return [
            'page'     => ['type' => 'integer', 'default' => 1,  'minimum' => 1],
            'per_page' => ['type' => 'integer', 'default' => 10, 'minimum' => 1, 'maximum' => 100],
            'search'   => ['type' => 'string'],
            'include'  => ['type' => ['array', 'string'], 'items' => ['type' => 'integer']],
            // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Our own REST argument, not get_posts().
            'exclude'  => ['type' => ['array', 'string'], 'items' => ['type' => 'integer']],
            'orderby'  => ['type' => 'string', 'enum' => ['id', 'date_created_gmt', 'last_name']],
            'order'    => ['type' => 'string', 'enum' => ['asc', 'desc']],
            'after'    => ['type' => 'string', 'format' => 'date-time'],
            'before'   => ['type' => 'string', 'format' => 'date-time'],
            'is_erased' => ['type' => 'boolean'],
            'potential_duplicate_of' => ['type' => 'integer'],
            'context'  => ['type' => 'string', 'enum' => ['view', 'edit', 'embed']],
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function buildCreatePayload(array $payload, MatchResult $match): array
    {
        return [
            'id'                      => null,
            'first_name'              => isset($payload['first_name']) ? (string) $payload['first_name'] : '',
            'last_name'               => isset($payload['last_name']) ? (string) $payload['last_name']  : '',
            'email'                   => isset($payload['email']) ? (string) $payload['email'] : null,
            'phone'                   => isset($payload['phone']) ? (string) $payload['phone'] : null,
            'phone_e164'              => null,
            'notes'                   => isset($payload['notes']) ? (string) $payload['notes'] : null,
            'wp_user_id'              => isset($payload['wp_user_id']) ? (int) $payload['wp_user_id'] : null,
            'is_erased'               => false,
            'match_provenance'        => ['method' => $match->method],
            'potential_duplicate_of'  => null,
            'created_from_booking_id' => null,
            'created_at'              => gmdate('Y-m-d H:i:s'),
            'updated_at'              => gmdate('Y-m-d H:i:s'),
        ];
    }

    /**
     * An address nobody can write to is refused; one that was already there does not block the rest.
     *
     * @param array<string, mixed> $payload
     */
    private static function refuseEmail(array $payload, string $current = ''): ?\WP_Error
    {
        $email = trim((string) ($payload['email'] ?? ''));

        return $email === '' || $email === $current || is_email($email)
            ? null
            : ErrorFactory::custom('minpin_invalid_email', __('Enter a valid email address.', 'minpin'), 400);
    }

    private static function contactTaken(): \WP_Error
    {
        return ErrorFactory::custom(
            'minpin_customer_contact_taken',
            __('Another customer already has this email or phone number.', 'minpin'),
            409,
        );
    }

    /** @param array<string, mixed> $payload */
    private function applyWhitelistedUpdates(Customer $customer, array $payload): void
    {
        $allowed = ['first_name', 'last_name', 'email', 'phone', 'notes', 'wp_user_id'];
        foreach ($allowed as $field) {
            if (!array_key_exists($field, $payload)) {
                continue;
            }
            $value = $payload[$field];
            match ($field) {
                'first_name' => $customer->setFirstName((string) $value),
                'last_name'  => $customer->setLastName((string) $value),
                'email'      => $customer->setEmail($value === null ? null : (string) $value),
                'phone'      => $customer->setPhone($value === null ? null : (string) $value),
                'notes'      => $customer->setNotes($value === null ? null : (string) $value),
                'wp_user_id' => $customer->setWpUserId($value === null ? null : (int) $value),
            };
        }
    }
}
