<?php
// src/WordPress/Admin/PreferencesContributor.php
declare(strict_types=1);

namespace MinPin\WordPress\Admin;

use MinPin\Core\Contracts\AdminContext;
use MinPin\WordPress\Preferences\UserPreferencesRepository;

final class PreferencesContributor extends BaseAdminContributor
{
    public function __construct(private readonly UserPreferencesRepository $repo) {}

    public function contributeBootPayload(AdminContext $ctx): array
    {
        // Guard like the sibling contributors (Viewer/Flags/Settings): an empty
        // PHP array would JSON-encode as `[]` and fail the strict object schema
        // for userPreferences in the boot payload. `?: (object) []` coerces it
        // to `{}`. (The repository already returns non-empty defaults; this is
        // defence-in-depth so a single bad field can never hard-fail the boot.)
        return ['userPreferences' => $this->repo->get($ctx->userId) ?: (object) []];
    }
}
