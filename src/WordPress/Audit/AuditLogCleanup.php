<?php

declare(strict_types=1);

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own tables, which WordPress has no functions for; joined to the text are only names of tables and conditions from the code.
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Values go through prepare(); what is joined to the text is names of tables and columns from the code.

namespace MinPin\WordPress\Audit;

use MinPin\Core\ActivityLog\AuditFields;
use MinPin\Modules\Appointment\Support\OverviewReportService;

/** Deletes activity log rows older than the owner keeps them. The bell and the Activity page read bookings, not this table. */
final class AuditLogCleanup
{
    public const HOOK = 'minpin_audit_log_cleanup_cron';
    public const OPTION = 'minpin_audit_retention_days';
    public const DEFAULT_DAYS = 365;
    public const MIN_DAYS = 30;
    public const MAX_DAYS = 3650;

    /**
     * Never deleted, whatever their age: BookingPaymentConfirmation looks for its own two notes to
     * tell staff about a payment only once.
     */
    private const KEPT_ACTIONS = ['payment_for_closed_booking', 'payment_exceeds_total'];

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
            if (!$this->run($wpdb, get_option(self::OPTION, self::DEFAULT_DAYS))) {
                wp_schedule_single_event(time() + MINUTE_IN_SECONDS, self::HOOK);
            }
        });
    }

    public static function unschedule(): void
    {
        wp_unschedule_hook(self::HOOK);
    }

    /** @return bool false when old rows are left for another run */
    public function run(\wpdb $wpdb, mixed $days): bool
    {
        $days    = is_numeric($days) ? max(self::MIN_DAYS, min(self::MAX_DAYS, (int) $days)) : self::DEFAULT_DAYS;
        $table   = $wpdb->prefix . 'minpin_activity_log';
        $cutoff  = gmdate('Y-m-d H:i:s', time() - $days * 86400);
        $ids     = static fn (string $sql, mixed ...$args): array => array_map(
            'intval',
            array_column($wpdb->get_results($wpdb->prepare($sql, ...$args), ARRAY_A) ?: [], 'id'),
        );
        // The Overview widget shows the newest rows even on a site where nothing happened for a year.
        $shown   = $ids(
            "SELECT id FROM `{$table}` WHERE module_type <> %s ORDER BY created_at DESC, id DESC LIMIT %d",
            AuditFields::MODULE,
            OverviewReportService::ACTIVITIES,
        ) ?: [0];
        $actions = implode(', ', array_fill(0, count(self::KEPT_ACTIONS), '%s'));
        $marks   = implode(', ', array_fill(0, count($shown), '%d'));

        $stopAt = microtime(true) + self::SECONDS;
        do {
            $old = $ids(
                "SELECT id FROM `{$table}` WHERE created_at < %s AND action NOT IN ({$actions}) AND id NOT IN ({$marks}) ORDER BY created_at LIMIT %d",
                ...[$cutoff, ...self::KEPT_ACTIONS, ...$shown, self::PORTION],
            );
            // After a failed statement tomorrow's run tries again.
            if ($old === [] || $wpdb->query("DELETE FROM `{$table}` WHERE id IN (" . implode(', ', $old) . ')') === false) {
                return true;
            }
        } while (microtime(true) < $stopAt);

        return false;
    }
}
