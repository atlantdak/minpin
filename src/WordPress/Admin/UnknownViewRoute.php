<?php
// src/WordPress/Admin/UnknownViewRoute.php
declare(strict_types=1);

namespace MinPin\WordPress\Admin;

final class UnknownViewRoute extends RouteResolution
{
    /** @param list<string> $supportedViews */
    public function __construct(
        public readonly string $module,
        public readonly string $attemptedView,
        public readonly array $supportedViews,
    ) {}

    public function toArray(): array
    {
        return [
            'kind' => 'unknown-view',
            'module' => $this->module,
            'attemptedView' => $this->attemptedView,
            'supportedViews' => $this->supportedViews,
        ];
    }
}
