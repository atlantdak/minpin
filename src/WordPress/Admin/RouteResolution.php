<?php
// src/WordPress/Admin/RouteResolution.php
declare(strict_types=1);

namespace MinPin\WordPress\Admin;

abstract class RouteResolution
{
    /** @return array<string, mixed> */
    abstract public function toArray(): array;
}
