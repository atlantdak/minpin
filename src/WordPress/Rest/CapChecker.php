<?php

declare(strict_types=1);

namespace MinPin\WordPress\Rest;

use Closure;

/**
 * Thin wrapper around `current_user_can` (or a test double). Makes cap
 * checking injectable so controllers don't hard-depend on WP globals.
 */
final class CapChecker
{
    /** @var Closure(string):bool */
    private Closure $fn;

    /** @param Closure(string):bool|null $override Optional test override. */
    public function __construct(?Closure $override = null)
    {
        $this->fn = $override ?? static fn(string $cap): bool => function_exists('current_user_can')
            && current_user_can($cap);
    }

    public function can(string $cap): bool
    {
        return ($this->fn)($cap);
    }

    /** @return Closure(string):bool */
    public function asClosure(): Closure
    {
        return $this->fn;
    }
}
