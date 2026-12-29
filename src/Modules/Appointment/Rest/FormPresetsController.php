<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest;

use MinPin\Modules\Appointment\Entities\FormPreset;
use MinPin\Modules\Appointment\FormLayout\PresetNormalizer;
use MinPin\Modules\Appointment\Repositories\FormPresetRepository;
use MinPin\Modules\Appointment\Rest\Shared\ResourceDeleteResult;
use MinPin\WordPress\Rest\AbstractWcStyleController;
use MinPin\WordPress\Rest\CapChecker;
use MinPin\WordPress\Rest\CollectionParams;
use MinPin\WordPress\Rest\ErrorFactory;
use MinPin\WordPress\Rest\ResponsePipeline;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

class FormPresetsController extends AbstractWcStyleController
{
    public function __construct(
        private readonly FormPresetRepository $repo,
        private readonly PresetNormalizer $normalizer,
        private readonly FormPresetsSerializer $serializer,
        private readonly CollectionParams $collectionParams,
        ResponsePipeline $pipeline,
        CapChecker $capChecker,
    ) {
        parent::__construct($pipeline, $capChecker);
    }

    public function resource_name(): string
    {
        return 'form_presets';
    }

    public function get_item_schema(): array
    {
        return $this->serializer->schema();
    }

    /**
     * Form presets use a custom OR-gate for read, so required_cap_for is not
     * used by the base class for this controller (permission_callback is overridden).
     */
    public function required_cap_for(string $method, string $context): ?string
    {
        return 'minpin_manage_services';
    }

    public function embed_providers(): array
    {
        return [];
    }

    /**
     * Custom permission callback: GET allows minpin_read_bookings OR minpin_manage_services.
     * Writes require minpin_manage_services.
     *
     * @return bool|\WP_Error
     */
    public function permission_callback(WP_REST_Request $request)
    {
        $method = strtoupper($request->get_method() ?: 'GET');

        if (!function_exists('is_user_logged_in') || !is_user_logged_in()) {
            return ErrorFactory::forbidden(__('Authentication required.', 'minpin'));
        }

        if ($method === 'GET') {
            if ($this->capChecker->can('minpin_read_bookings') || $this->capChecker->can('minpin_manage_services')) {
                return true;
            }
            return ErrorFactory::insufficientCapability('minpin_manage_services');
        }

        if (!$this->capChecker->can('minpin_manage_services')) {
            return ErrorFactory::insufficientCapability('minpin_manage_services');
        }

        return true;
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
        // No batch route for form_presets.
    }

    public function get_items($request): WP_REST_Response
    {
        $query = $this->collectionParams->parse(
            $request,
            filterWhitelist: ['search'],
            orderbyWhitelist: ['id', 'date_created_gmt', 'name'],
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

        $presets = $this->repo->findAll($filters);
        $total   = $this->repo->count($filters);

        $context = $request->get_param('context') ?: 'view';
        $items   = array_map(
            fn(FormPreset $p) => $this->serializer->toArray($p, $context),
            $presets,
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
        /** @var FormPreset|null $preset */
        $preset = $this->repo->findById($id);
        if ($preset === null) {
            return ErrorFactory::custom('minpin_form_preset_not_found', __('Form preset not found.', 'minpin'), 404);
        }

        $context = $request->get_param('context') ?: 'view';
        $items   = $this->pipeline([$this->serializer->toArray($preset, $context)], $request);
        return new WP_REST_Response($items[0] ?? [], 200);
    }

    public function create_item($request): WP_REST_Response|\WP_Error
    {
        $payload = $request->get_json_params() ?: $request->get_body_params() ?: [];

        $slug = trim((string) ($payload['slug'] ?? ''));
        if ($slug === '') {
            return ErrorFactory::custom('minpin_invalid_slug', 'Slug is required.', 422);
        }

        if ($this->repo->findBySlug($slug) !== null) {
            return ErrorFactory::custom('minpin_duplicate_slug', 'A preset with this slug already exists.', 422);
        }

        $config = $payload['config'] ?? [];

        try {
            $config = $this->normalizer->normalize(is_array($config) ? $config : [])->toArray();
        } catch (\InvalidArgumentException $e) {
            return ErrorFactory::custom('minpin_invalid_config', $e->getMessage(), 422);
        }

        $preset = new FormPreset();
        $preset->setSlug($slug);
        $preset->setTitle((string) ($payload['name'] ?? $payload['title'] ?? ''));
        $preset->setConfig($config);
        $this->repo->save($preset);

        $items = $this->pipeline([$this->serializer->toArray($preset, 'edit')], $request);
        return new WP_REST_Response($items[0] ?? [], 201);
    }

    public function update_item($request): WP_REST_Response|\WP_Error
    {
        $id = (int) $request->get_param('id');
        /** @var FormPreset|null $preset */
        $preset = $this->repo->findById($id);
        if ($preset === null) {
            return ErrorFactory::custom('minpin_form_preset_not_found', __('Form preset not found.', 'minpin'), 404);
        }

        $payload = $request->get_json_params() ?: $request->get_body_params() ?: [];

        if (array_key_exists('config', $payload)) {
            $config = $payload['config'];
            try {
                $config = $this->normalizer->normalize(is_array($config) ? $config : [])->toArray();
            } catch (\InvalidArgumentException $e) {
                return ErrorFactory::custom('minpin_invalid_config', $e->getMessage(), 422);
            }
            $preset->setConfig($config);
        }

        if (array_key_exists('slug', $payload)) {
            $newSlug = trim((string) $payload['slug']);
            if ($newSlug === '') {
                return ErrorFactory::custom('minpin_invalid_slug', 'Slug is required.', 422);
            }
            if ($newSlug !== $preset->getSlug()) {
                if ($this->repo->findBySlug($newSlug) !== null) {
                    return ErrorFactory::custom('minpin_duplicate_slug', 'A preset with this slug already exists.', 422);
                }
            }
            $preset->setSlug($newSlug);
        }

        if (array_key_exists('name', $payload)) {
            $preset->setTitle((string) $payload['name']);
        } elseif (array_key_exists('title', $payload)) {
            $preset->setTitle((string) $payload['title']);
        }

        $this->repo->save($preset);

        $items = $this->pipeline([$this->serializer->toArray($preset, 'edit')], $request);
        return new WP_REST_Response($items[0] ?? [], 200);
    }

    public function delete_item($request): WP_REST_Response|\WP_Error
    {
        $id = (int) $request->get_param('id');
        /** @var FormPreset|null $preset */
        $preset = $this->repo->findById($id);
        if ($preset === null) {
            return ErrorFactory::custom('minpin_form_preset_not_found', __('Form preset not found.', 'minpin'), 404);
        }

        $force = $request->get_param('force');
        $force = $force === true || $force === 'true' || $force === 1;

        if (!$force) {
            return ErrorFactory::custom(
                'minpin_delete_requires_force',
                'Form presets support only force delete; pass ?force=true.',
                400,
            );
        }

        if ($this->isDefaultPreset($preset)) {
            return ErrorFactory::custom(
                'minpin_cannot_delete_default_preset',
                __('Cannot delete the default form preset; reassign default first.', 'minpin'),
                409,
            );
        }

        $previous = $this->serializer->toArray($preset, 'edit');
        $this->repo->delete($preset);

        return new WP_REST_Response(
            ResourceDeleteResult::force($id, $previous)->toArray(),
            200,
        );
    }

    /** @return array<string, mixed> */
    private function collection_args(): array
    {
        return [
            'page'     => ['type' => 'integer', 'default' => 1,  'minimum' => 1],
            'per_page' => ['type' => 'integer', 'default' => 10, 'minimum' => 1, 'maximum' => 100],
            'search'   => ['type' => 'string'],
            'orderby'  => ['type' => 'string', 'enum' => ['id', 'date_created_gmt', 'name']],
            'order'    => ['type' => 'string', 'enum' => ['asc', 'desc']],
            'context'  => ['type' => 'string', 'enum' => ['view', 'edit', 'embed']],
        ];
    }

    private function isDefaultPreset(FormPreset $preset): bool
    {
        if ($preset->getId() === null) {
            return false;
        }
        if (!function_exists('get_option')) {
            return false;
        }
        $defaultId = (int) get_option('minpin_default_form_preset_id', 0);
        return $defaultId > 0 && $defaultId === $preset->getId();
    }
}
