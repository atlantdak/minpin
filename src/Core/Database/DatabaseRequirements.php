<?php

declare(strict_types=1);

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Our own tables, or the database server itself: WordPress has no functions for them.

namespace MinPin\Core\Database;

use MinPin\WordPress\Brand\Brand;

/**
 * Database server requirements of the booking write path.
 *
 * EmployeeBookingLock holds one MySQL named lock per employee of a booking at the
 * same time. Before MySQL 5.7.5 and MariaDB 10.0.2 a second GET_LOCK() silently
 * released the lock the connection already held, so bookings with several
 * employees would lose their double-booking protection.
 */
final class DatabaseRequirements
{
    public const ERROR_OPTION = 'minpin_db_requirements_error';

    private const MYSQL_MIN = '5.7.5';
    private const MARIADB_MIN = '10.0.2';

    /** 'X.Y.Z' or '10.x.y-MariaDB...' → true if MySQL >= 5.7.5 or MariaDB >= 10.0.2 */
    public static function supportsMultipleNamedLocks(string $serverVersion): bool
    {
        $version = trim($serverVersion);
        $isMariaDb = stripos($version, 'mariadb') !== false;

        if ($isMariaDb) {
            // Replication-compatible MariaDB servers report "5.5.5-10.4.32-MariaDB".
            $version = (string) preg_replace('/^5\.5\.5-/', '', $version);
        }

        if (preg_match('/^(\d+)\.(\d+)\.(\d+)/', $version, $m) !== 1) {
            return false;
        }

        return version_compare(
            $m[1] . '.' . $m[2] . '.' . $m[3],
            $isMariaDb ? self::MARIADB_MIN : self::MYSQL_MIN,
            '>=',
        );
    }

    /**
     * Activation check. Supported server → delete ERROR_OPTION, return true.
     * Unsupported or unreadable version → store a human-readable message in
     * ERROR_OPTION (shown by renderAdminNotice()), return false. Never throws.
     */
    public static function recordActivationCheck(\wpdb $wpdb): bool
    {
        try {
            $version = (string) $wpdb->get_var('SELECT VERSION()');
        } catch (\Throwable) {
            $version = '';
        }

        if (self::supportsMultipleNamedLocks($version)) {
            delete_option(self::ERROR_OPTION);
            return true;
        }

        update_option(self::ERROR_OPTION, sprintf(
            /* translators: 1: name of the product, 2: database server version */
            __('%1$s: the database server (%2$s) cannot hold several named locks at once, so bookings with more than one employee are not protected against double booking. Upgrade to MySQL 5.7.5+ or MariaDB 10.0.2+.', 'minpin'),
            Brand::name(),
            $version !== '' ? $version : __('unknown version', 'minpin'),
        ));

        return false;
    }

    /** `admin_notices` callback: prints the stored message to users who can activate plugins. */
    public static function renderAdminNotice(): void
    {
        if (!current_user_can('activate_plugins')) {
            return;
        }

        $message = get_option(self::ERROR_OPTION, '');
        if (!is_string($message) || $message === '') {
            return;
        }

        printf('<div class="notice notice-error minpin-notice"><p>%s</p></div>', esc_html($message));
    }
}
