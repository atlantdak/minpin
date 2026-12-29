<?php
// src/WordPress/Admin/FlagsContributor.php
declare(strict_types=1);

namespace MinPin\WordPress\Admin;

use MinPin\Core\Contracts\AdminContext;

final class FlagsContributor extends BaseAdminContributor
{
    public function __construct(private readonly FeatureFlagProvider $flags) {}

    public function contributeBootPayload(AdminContext $ctx): array
    {
        return ['featureFlags' => $this->flags->all() ?: (object) []];
    }
}
