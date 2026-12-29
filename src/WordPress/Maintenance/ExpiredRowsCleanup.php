<?php

declare(strict_types=1);

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own tables, which WordPress has no functions for; joined to the text are only names of tables and conditions from the code.

namespace MinPin\WordPress\Maintenance;

/**
 * Deletes the rows of the short-lived tables that ran out more than a day ago. Their readers already
 * treat such a row as absent, so nothing changes but the size of the tables.
 */
final class ExpiredRowsCleanup
{
    public const HOOK = 'minpin_expired_rows_cleanup_cron';

    private const TABLES = ['minpin_idempotency_keys', 'minpin_rate_limits', 'minpin_used_tokens'];
    private const PORTION = 2000;
    private const SECONDS = 15;

    public function register(): void
    {
        add_action('init', static function (): void {
            if (wp_next_scheduled(self::HOOK) === false) {
                wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::HOOK);
            }
        });
        add_action(self::HOOK, function (): void {
            global $wpdb;
            if (!$this->run($wpdb, time() + self::SECONDS)) {
                wp_schedule_single_event(time() + MINUTE_IN_SECONDS, self::HOOK);
            }
        });
    }

    public static function unschedule(): void
    {
        wp_unschedule_hook(self::HOOK);
    }

    /** @return bool false when expired rows are left for another run */
    public function run(\wpdb $wpdb, int $stopAt): bool
    {
        $before = time() - 86400;
        foreach (self::TABLES as $table) {
            do {
                // Small portions: a visitor's request never waits for the whole table. After a
                // failed statement tomorrow's run tries again.
                $deleted = $wpdb->query($wpdb->prepare(
                    "DELETE FROM `{$wpdb->prefix}{$table}` WHERE expires_at < %d ORDER BY expires_at LIMIT %d",
                    $before,
                    self::PORTION,
                ));
                if ($deleted === self::PORTION && time() >= $stopAt) {
                    return false;
                }
            } while ($deleted === self::PORTION);
        }

        return true;
    }
}
