<?php

declare(strict_types=1);

namespace MinPin\Core\Addons;

/**
 * May this site use the add-on? The one place that answers; every add-on asks before it connects.
 *
 * Always yes. A hosted MinPin will answer by the plan of the site, through the filter.
 * It is not about licenses: a missing or expired license takes nothing away.
 */
final class AddonAccess
{
    public const FILTER = 'minpin_addon_allowed';

    /** Asked on plugins_loaded, so the filter has to be there earlier: from an mu-plugin. */
    public static function isAllowed(string $id): bool
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- The constant starts with minpin_.
        return apply_filters(self::FILTER, true, $id) !== false;
    }
}
