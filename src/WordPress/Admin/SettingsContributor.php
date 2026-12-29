<?php
// src/WordPress/Admin/SettingsContributor.php
declare(strict_types=1);

namespace MinPin\WordPress\Admin;

use MinPin\Core\Contracts\AdminContext;

final class SettingsContributor extends BaseAdminContributor
{
    /** @var callable(): array<string, mixed> */
    private $summarizer;

    /** @param callable(): array<string, mixed> $summarizer */
    public function __construct(callable $summarizer)
    {
        $this->summarizer = $summarizer;
    }

    public function contributeBootPayload(AdminContext $ctx): array
    {
        $summary = ($this->summarizer)();
        return ['settingsSummary' => $summary ?: (object) []];
    }
}
