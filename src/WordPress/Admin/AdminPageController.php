<?php
// src/WordPress/Admin/AdminPageController.php
declare(strict_types=1);

namespace MinPin\WordPress\Admin;

use MinPin\Core\Contracts\AdminContext;
use MinPin\Core\Contracts\AdminContributorInterface;

final class AdminPageController
{
    /** @param list<AdminContributorInterface> $contributors */
    public function __construct(
        private readonly RouteResolver $resolver,
        private readonly BootPayloadBuilder $builder,
        private readonly AssetEnqueuer $enqueuer,
        private readonly array $contributors,
        private readonly RouteRegistry $registry,
        private readonly AdminContext $ctx,
    ) {}

    /**
     * Single render callback for the top-level `minpin` admin page.
     * ALWAYS mounts the SPA — never bails out at HTTP level, even on
     * forbidden / unknown-module / unknown-view. JS reads
     * routing.resolution from boot payload and renders the correct state.
     */
    public function renderPage(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification -- Reads which screen this is, changes nothing.
        $resolution = $this->resolver->resolve($_GET);
        $payload = $this->builder->build(
            contributors: $this->contributors,
            resolution: $resolution,
            registry: $this->registry,
            ctx: $this->ctx,
        );

        // Collect extra script deps from contributors.
        $extraDeps = [];
        foreach ($this->contributors as $contributor) {
            foreach ($contributor->contributeAssetDeps() as $dep) {
                $extraDeps[] = $dep;
            }
        }
        // The Media Library window, for pictures in the settings.
        if (current_user_can('upload_files') && current_user_can('minpin_manage_settings')) {
            wp_enqueue_media();
            $extraDeps[] = 'media-editor';
        }
        $extraDeps = array_values(array_unique($extraDeps));

        $bootTag = $this->enqueuer->enqueue($payload, $extraDeps);
        // Boot JSON tag MUST appear in the page body before footer scripts execute,
        // otherwise the IIFE runs readBootPayload() before the tag exists in the DOM.
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON in a script tag, built by BootPayloadBuilder.
        echo $bootTag;
        echo '<div id="minpin-admin-root"></div>';
    }
}
