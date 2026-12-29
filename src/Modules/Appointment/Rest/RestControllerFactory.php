<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest;

use MinPin\Modules\Appointment\Scope\BookingScope;
use MinPin\Modules\Appointment\Scope\BookingScopeSource;
use MinPin\Modules\Appointment\Scope\FixedBookingScope;
use MinPin\WordPress\Rest\CapChecker;
use MinPin\WordPress\Rest\ResponsePipeline;
use WP_REST_Controller;

/**
 * Returns the minpin/v1 controllers to register; each resource adds its own through `build()`.
 */
class RestControllerFactory
{
    /** @var array<callable(self): WP_REST_Controller> */
    private array $builders = [];

    private readonly BookingScopeSource $bookingScope;

    /**
     * @param BookingScopeSource|null $bookingScope The viewer's booking scope (capability spec D5).
     *        Deny-all by default: a factory built without a scope source must not serve staff
     *        reads unscoped.
     */
    public function __construct(
        private readonly ResponsePipeline $pipeline,
        private readonly CapChecker $capChecker,
        ?BookingScopeSource $bookingScope = null,
    ) {
        $this->bookingScope = $bookingScope ?? new FixedBookingScope(BookingScope::denyAll());
    }

    /** The scope staff booking and reservation reads go through; deny-all unless one was given. */
    public function bookingScope(): BookingScopeSource
    {
        return $this->bookingScope;
    }

    public function pipeline(): ResponsePipeline
    {
        return $this->pipeline;
    }

    public function capChecker(): CapChecker
    {
        return $this->capChecker;
    }

    /**
     * Register a builder callable that constructs a controller given this factory.
     *
     * @param callable(self): WP_REST_Controller $builder
     */
    public function addBuilder(callable $builder): void
    {
        $this->builders[] = $builder;
    }

    /** @return list<WP_REST_Controller> */
    public function build(): array
    {
        $out = [];
        foreach ($this->builders as $builder) {
            $out[] = $builder($this);
        }
        return $out;
    }

    /**
     * Check whether the factory has a registered builder that produces an instance
     * of the given controller class.
     *
     * Calls build() internally — intended for test assertions only.
     */
    public function hasControllerOf(string $class): bool
    {
        foreach ($this->build() as $controller) {
            if ($controller instanceof $class) {
                return true;
            }
        }
        return false;
    }
}
