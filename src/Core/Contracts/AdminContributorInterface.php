<?php
// src/Core/Contracts/AdminContributorInterface.php
declare(strict_types=1);

namespace MinPin\Core\Contracts;

/**
 * Contract for any component that contributes to the Admin SPA boot:
 * routes, capabilities, boot-payload fragments, and asset dependencies.
 *
 * Core contributors and feature modules both implement this interface.
 * EmbeddedWpAdminHost holds one flat list and treats them uniformly.
 */
interface AdminContributorInterface
{
    /**
     * @return array<string, array{
     *   module: string,
     *   capability: string,
     *   menu: array{label: string, icon: string, position: int, group?: string, hidden?: bool},
     *   route: array{
     *     defaultView: string,
     *     supportedViews: list<string>,
     *     supportedTabs: list<string>,
     *     tabLabels?: array<string, string>,
     *     entityParam: ?string,
     *     aliases: list<string>
     *   }
     * }>
     *
     * `route.tabLabels` is optional: a display name per supported tab id
     * (e.g. `['emails' => 'Customer emails']`). Add the key only when it is
     * non-empty — an empty PHP array would reach the boot JSON as `[]`.
     *
     * `menu.hidden` is optional (default false): true means the module has a
     * route but no visible menu entry — reachable only by direct navigation
     * (e.g. the notifications bell's "See all"). MenuRegistrar and the SPA's
     * menuItems.ts both skip hidden entries; the command palette does not.
     */
    public function contributeRoutes(): array;

    /** @return list<string> */
    public function contributeCapabilities(): array;

    /** @return array<string, mixed> Top-level keys must be unique across contributors. */
    public function contributeBootPayload(AdminContext $ctx): array;

    /** @return list<string> wp_enqueue_script handles to load before minpin-admin-spa */
    public function contributeAssetDeps(): array;
}
