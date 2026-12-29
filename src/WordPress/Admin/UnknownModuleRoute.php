<?php
// src/WordPress/Admin/UnknownModuleRoute.php
declare(strict_types=1);

namespace MinPin\WordPress\Admin;

final class UnknownModuleRoute extends RouteResolution
{
    public function __construct(public readonly string $attemptedSlug) {}

    public function toArray(): array
    {
        return ['kind' => 'unknown-module', 'attemptedSlug' => $this->attemptedSlug];
    }
}
