<?php
// src/WordPress/Admin/EnvContributor.php
declare(strict_types=1);

namespace MinPin\WordPress\Admin;

use MinPin\Core\Contracts\AdminContext;

final class EnvContributor extends BaseAdminContributor
{
    public function __construct(
        private readonly string $pluginVersion,
        private readonly string $layoutMode,
        private readonly string $restRoot,
        private readonly string $nonce,
        private readonly string $assetsUrl,
        private readonly string $adminUrl,
        private readonly string $appBaseUrl,
        private readonly string $dashboardUrl,
        private readonly string $profileUrl,
        private readonly string $logoutUrl,
        /** Answers a signed-in user with a fresh nonce for the REST API. */
        private readonly string $nonceUrl = '',
        /** The app at its own address, on the whole window; '' while that address is switched off. */
        private readonly string $standaloneUrl = '',
    ) {}

    public function contributeBootPayload(AdminContext $ctx): array
    {
        return ['env' => [
            'pluginVersion' => $this->pluginVersion,
            'layoutMode' => $this->layoutMode,
            'restRoot' => $this->restRoot,
            'nonce' => $this->nonce,
            'assetsUrl' => $this->assetsUrl,
            'adminUrl' => $this->adminUrl,
            'appBaseUrl' => $this->appBaseUrl,
            'dashboardUrl' => $this->dashboardUrl,
            'profileUrl' => $this->profileUrl,
            'logoutUrl' => $this->logoutUrl,
            'nonceUrl' => $this->nonceUrl,
            'standaloneUrl' => $this->standaloneUrl,
            'locale' => $ctx->locale,
            // BCP-47 form (e.g. 'en-US') for Intl.NumberFormat/DateTimeFormat; the WP
            // 'en_US' underscore form is preserved above for back-compat.
            'localeBcp47' => str_replace('_', '-', $ctx->locale),
            'timezone' => $ctx->timezone,
        ]];
    }
}
