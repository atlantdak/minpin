<?php
// src/WordPress/Admin/EmbeddedWpAdminHost.php
declare(strict_types=1);

namespace MinPin\WordPress\Admin;

use MinPin\Core\Contracts\AdminContributorInterface;

final class EmbeddedWpAdminHost
{
    /** @param list<AdminContributorInterface> $contributors */
    public function __construct(
        private readonly RouteRegistry $registry,
        private readonly array $contributors,
        private readonly MenuRegistrar $menuRegistrar,
        private readonly AdminPageController $controller,
        private readonly ?ThemeAttribute $themeAttribute = null,
        private readonly ?EmbeddedScreen $embeddedScreen = null,
        private readonly ?BrandIcons $brandIcons = null,
    ) {}

    public function getMode(): string
    {
        return 'embedded-wp-admin';
    }

    public function register(): void
    {
        // Before the menu: the theme attribute rides the `language_attributes`
        // filter, which fires while admin-header.php prints the <html> tag.
        $this->themeAttribute?->register();
        $this->embeddedScreen?->register();
        $this->brandIcons?->register();

        \add_action('admin_menu', function (): void {
            $this->menuRegistrar->register(
                $this->registry,
                [$this->controller, 'renderPage']
            );
        }, 20);
    }
}
