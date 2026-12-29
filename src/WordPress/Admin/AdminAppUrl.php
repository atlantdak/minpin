<?php

declare(strict_types=1);

namespace MinPin\WordPress\Admin;

use MinPin\WordPress\Admin\Standalone\AppAddress;

/**
 * Deep links into the admin SPA, in the query format RouteResolver reads (module/view/id): at the
 * app's own address, or in wp-admin (page=minpin) while that address is switched off.
 */
final class AdminAppUrl
{
    /** …?module=bookings&view=detail&id=N */
    public static function bookingDetail(int $bookingId): string
    {
        return self::bookings(['view' => 'detail', 'id' => $bookingId]);
    }

    /** …?module=bookings&view=list */
    public static function bookingList(): string
    {
        return self::bookings(['view' => 'list']);
    }

    /** @param array<string, string|int> $params */
    private static function bookings(array $params): string
    {
        return self::module('bookings', $params);
    }

    /** @param array<string, string|int> $params */
    public static function module(string $module, array $params): string
    {
        if (AppAddress::isEnabled()) {
            return AppAddress::url(['module' => $module] + $params);
        }

        return add_query_arg(
            ['page' => MenuRegistrar::PARENT_SLUG, 'module' => $module] + $params,
            admin_url('admin.php'),
        );
    }
}
