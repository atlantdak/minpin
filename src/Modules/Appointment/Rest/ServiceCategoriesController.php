<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest;

use MinPin\Modules\Appointment\Entities\ServiceCategory;
use MinPin\Modules\Appointment\Repositories\ServiceCategoryRepository;
use MinPin\WordPress\Rest\AbstractWcStyleController;
use MinPin\WordPress\Rest\CapChecker;
use MinPin\WordPress\Rest\ErrorFactory;
use MinPin\WordPress\Rest\ResponsePipeline;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/** /service-categories: the back-office list of categories, for who manages services. */
class ServiceCategoriesController extends AbstractWcStyleController
{
    public function __construct(
        private readonly ServiceCategoryRepository $repo,
        ResponsePipeline $pipeline,
        CapChecker $capChecker,
    ) {
        parent::__construct($pipeline, $capChecker);
    }

    public function resource_name(): string
    {
        return 'service-categories';
    }

    public function get_item_schema(): array
    {
        $context = ['view', 'edit'];

        return [
            '$schema'    => 'http://json-schema.org/draft-04/schema#',
            'title'      => 'service-category',
            'type'       => 'object',
            'properties' => [
                'id'             => ['type' => 'integer', 'context' => $context],
                'name'           => ['type' => 'string', 'context' => $context],
                'sort_order'     => ['type' => 'integer', 'context' => $context],
                'services_count' => ['type' => 'integer', 'context' => $context],
            ],
        ];
    }

    public function required_cap_for(string $method, string $context): ?string
    {
        return 'minpin_manage_services';
    }

    public function embed_providers(): array
    {
        return [];
    }

    public function register_routes(): void
    {
        $permission = [$this, 'permission_callback'];
        $base       = '/' . $this->rest_base;

        register_rest_route($this->namespace, $base, [
            ['methods' => WP_REST_Server::READABLE, 'callback' => [$this, 'get_items'], 'permission_callback' => $permission],
            ['methods' => WP_REST_Server::CREATABLE, 'callback' => [$this, 'create_item'], 'permission_callback' => $permission],
        ]);
        register_rest_route($this->namespace, $base . '/(?P<id>[\d]+)', [
            ['methods' => WP_REST_Server::READABLE, 'callback' => [$this, 'get_item'], 'permission_callback' => $permission],
            ['methods' => WP_REST_Server::EDITABLE, 'callback' => [$this, 'update_item'], 'permission_callback' => $permission],
            ['methods' => WP_REST_Server::DELETABLE, 'callback' => [$this, 'delete_item'], 'permission_callback' => $permission],
        ]);
        // The whole order in one request, so a half-applied reorder is impossible.
        register_rest_route($this->namespace, $base . '/order', [
            'methods'             => 'PUT',
            'callback'            => [$this, 'reorder_items'],
            'permission_callback' => $permission,
        ]);
    }

    /** Every category: the list is short and the SPA needs all of it at once. */
    public function get_items($request): WP_REST_Response
    {
        $items    = $this->pipeline(array_map($this->toArray(...), $this->repo->findAll()), $request);
        $response = new WP_REST_Response($items, 200);
        $response->header('X-WP-Total', (string) count($items));
        $response->header('X-WP-TotalPages', '1');

        return $response;
    }

    public function get_item($request): WP_REST_Response|WP_Error
    {
        $category = $this->repo->findById((int) $request->get_param('id'));

        return $category === null ? $this->notFound() : $this->respond($category, $request);
    }

    public function create_item($request): WP_REST_Response|WP_Error
    {
        $name = $this->validName($request, null);

        return $name instanceof WP_Error ? $name : $this->respond($this->repo->create($name), $request, 201);
    }

    public function update_item($request): WP_REST_Response|WP_Error
    {
        $id = (int) $request->get_param('id');
        if ($this->repo->findById($id) === null) {
            return $this->notFound();
        }
        $name = $this->validName($request, $id);

        return $name instanceof WP_Error ? $name : $this->respond($this->repo->rename($id, $name), $request);
    }

    /** The services of the category stay and lose only the link to it. */
    public function delete_item($request): WP_REST_Response|WP_Error
    {
        $id = (int) $request->get_param('id');
        if ($this->repo->findById($id) === null) {
            return $this->notFound();
        }
        $this->repo->delete($id);

        return new WP_REST_Response(['deleted' => true, 'id' => $id], 200);
    }

    public function reorder_items(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $ids = $this->body($request)['ids'] ?? null;
        $ids = is_array($ids) ? array_map('intval', array_values(array_filter($ids, 'is_scalar'))) : [];
        if (!$this->repo->reorder($ids)) {
            return ErrorFactory::custom(
                'minpin_category_order_conflict',
                __('The list of categories has changed. Reload it and try again.', 'minpin'),
                409,
            );
        }

        return $this->get_items($request);
    }

    private function validName(WP_REST_Request $request, ?int $ownId): string|WP_Error
    {
        $raw  = $this->body($request)['name'] ?? null;
        $name = is_scalar($raw) ? trim(sanitize_text_field((string) $raw)) : '';
        if ($name === '') {
            return ErrorFactory::custom('minpin_category_name_required', __('Enter a category name.', 'minpin'), 400);
        }
        if (mb_strlen($name) > ServiceCategory::NAME_MAX) {
            return ErrorFactory::custom('minpin_category_name_too_long', __('The category name is too long.', 'minpin'), 400);
        }
        $same = $this->repo->findByName($name);
        if ($same !== null && $same->id !== $ownId) {
            return ErrorFactory::custom('minpin_category_name_taken', __('There is already a category with this name.', 'minpin'), 409);
        }

        return $name;
    }

    /** @return array<string, mixed> */
    private function body(WP_REST_Request $request): array
    {
        return $request->get_json_params() ?: $request->get_body_params() ?: [];
    }

    private function respond(ServiceCategory $category, WP_REST_Request $request, int $status = 200): WP_REST_Response
    {
        return new WP_REST_Response($this->pipeline([$this->toArray($category)], $request)[0] ?? [], $status);
    }

    private function notFound(): WP_Error
    {
        return ErrorFactory::custom('minpin_category_not_found', __('Category not found.', 'minpin'), 404);
    }

    /** @return array<string, mixed> */
    private function toArray(ServiceCategory $category): array
    {
        return [
            'id'             => $category->id,
            'name'           => $category->name,
            'sort_order'     => $category->sortOrder,
            'services_count' => $category->servicesCount,
        ];
    }
}
