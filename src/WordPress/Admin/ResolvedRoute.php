<?php
// src/WordPress/Admin/ResolvedRoute.php
declare(strict_types=1);

namespace MinPin\WordPress\Admin;

final class ResolvedRoute extends RouteResolution
{
    public function __construct(public readonly AppRoute $route) {}

    public function toArray(): array
    {
        return ['kind' => 'resolved', 'route' => $this->route->toArray()];
    }
}
