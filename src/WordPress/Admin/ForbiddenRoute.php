<?php
// src/WordPress/Admin/ForbiddenRoute.php
declare(strict_types=1);

namespace MinPin\WordPress\Admin;

final class ForbiddenRoute extends RouteResolution
{
    public function __construct(
        public readonly string $attemptedModule,
        public readonly string $requiredCapability,
    ) {}

    public function toArray(): array
    {
        return [
            'kind' => 'forbidden',
            'attemptedModule' => $this->attemptedModule,
            'requiredCapability' => $this->requiredCapability,
        ];
    }
}
