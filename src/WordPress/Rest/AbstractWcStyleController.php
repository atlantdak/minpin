<?php

declare(strict_types=1);

namespace MinPin\WordPress\Rest;

use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;

/**
 * WC-style REST base class for minpin/v1/*.
 *
 * Concrete controllers (BookingsController, CustomersController, ...) extend
 * this and implement the four abstract methods. The base enforces:
 *  - Namespace = 'minpin/v1'
 *  - Permission chain with unauth-forced-view + cap check
 *  - ResponsePipeline application (FieldGate → Embed → FieldsTrim) via pipeline()
 */
abstract class AbstractWcStyleController extends WP_REST_Controller
{
    public function __construct(
        protected readonly ResponsePipeline $pipeline,
        protected readonly CapChecker $capChecker,
    ) {
        $this->namespace = 'minpin/v1';
        $this->rest_base = $this->resource_name();
    }

    abstract public function resource_name(): string;

    /**
     * Concrete controllers MUST override this (WP_REST_Controller already
     * declares it non-abstract so we can't force it with `abstract` here).
     *
     * @return array<string, mixed> JSON-Schema fragment.
     */
    public function get_item_schema(): array
    {
        return [];
    }

    /**
     * Return the required cap for a (method, context) tuple, or null if the
     * endpoint is public (controller must still enforce uid / public checks).
     */
    abstract public function required_cap_for(string $method, string $context): ?string;

    /** @return EmbedProvider[] */
    abstract public function embed_providers(): array;

    /**
     * WP_REST_Controller permission entry point. Centralised auth logic.
     *
     * @return bool|WP_Error
     */
    public function permission_callback(WP_REST_Request $request)
    {
        $method = strtoupper($request->get_method() ?: 'GET');
        $context = $this->resolveContext($request, $method);

        if (!$this->isUserLoggedIn()) {
            if ($context !== 'view') {
                return ErrorFactory::forbidden(__('Authentication required for this context.', 'minpin'));
            }
        }

        $requiredCap = $this->required_cap_for($method, $context);
        if ($requiredCap !== null && !$this->capChecker->can($requiredCap)) {
            return ErrorFactory::insufficientCapability($requiredCap);
        }

        return true;
    }

    /**
     * Apply the canonical response pipeline: FieldGate → Embed (if requested) → FieldsTrim.
     *
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array<string, mixed>>
     */
    public function pipeline(array $items, WP_REST_Request $request): array
    {
        return $this->pipelineWithSchema($items, $request, $this->get_item_schema());
    }

    /**
     * pipeline() with an explicit field-gate schema, for a controller whose gate depends on the row.
     *
     * @param array<int, array<string, mixed>> $items
     * @param array<string, mixed>             $schema
     * @return array<int, array<string, mixed>>
     */
    protected function pipelineWithSchema(array $items, WP_REST_Request $request, array $schema): array
    {
        $ctx = new PipelineContext(
            capChecker: $this->capChecker->asClosure(),
            providers: $this->embed_providers(),
        );
        return $this->pipeline->apply($items, $schema, $request, $ctx);
    }

    private function resolveContext(WP_REST_Request $request, string $method): string
    {
        $raw = $request->get_param('context');
        if (is_string($raw) && $raw !== '') {
            return $raw;
        }
        return $method === 'GET' ? 'view' : 'edit';
    }

    private function isUserLoggedIn(): bool
    {
        return function_exists('is_user_logged_in') && is_user_logged_in();
    }
}
