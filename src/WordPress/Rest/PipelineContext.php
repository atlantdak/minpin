<?php

declare(strict_types=1);

namespace MinPin\WordPress\Rest;

use Closure;

final class PipelineContext
{
    /**
     * @param Closure(string):bool $capChecker
     * @param EmbedProvider[]      $providers
     */
    public function __construct(
        public readonly Closure $capChecker,
        public readonly array $providers,
    ) {
    }
}
