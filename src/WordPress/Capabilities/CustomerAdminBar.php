<?php

declare(strict_types=1);

namespace MinPin\WordPress\Capabilities;

use MinPin\Core\Capabilities\CapabilityRegistry;

/** A customer has nothing to do in wp-admin, so the site shows them no admin bar. */
final class CustomerAdminBar
{
    public static function register(): void
    {
        add_filter('show_admin_bar', static fn (mixed $show): mixed => self::filter($show, (array) wp_get_current_user()->roles));
    }

    /** @param array<array-key, string> $roles of the current user; a visitor has none */
    public static function filter(mixed $show, array $roles): mixed
    {
        return in_array(CapabilityRegistry::ROLE_CUSTOMER, $roles, true) ? false : $show;
    }
}
