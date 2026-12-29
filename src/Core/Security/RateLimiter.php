<?php

declare(strict_types=1);

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own tables, which WordPress has no functions for; joined to the text are only names of tables and conditions from the code.
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Values go through prepare(); what is joined to the text is names of tables and columns from the code.

namespace MinPin\Core\Security;

use Closure;

class RateLimiter
{
    /** @var Closure():int */
    private Closure $now;

    public function __construct(?Closure $nowProvider = null)
    {
        $this->now = $nowProvider ?? static fn(): int => time();
    }

    public function check(string $bucket, int $limit, int $windowSeconds): RateLimitDecision
    {
        /** @var \wpdb $wpdb */
        global $wpdb;
        $table = $wpdb->prefix . 'minpin_rate_limits';
        $key = self::key($bucket);
        $now = ($this->now)();

        // Upsert: increment if row exists and window active; otherwise start fresh.
        $sql = $wpdb->prepare(
            "INSERT INTO {$table} (bucket_key, count, expires_at) VALUES ({$key}, 1, %d) "
            . "ON DUPLICATE KEY UPDATE "
            . "count = IF(expires_at < %d, 1, count + 1), "
            . "expires_at = IF(expires_at < %d, %d, expires_at)",
            $now + $windowSeconds,
            $now,
            $now,
            $now + $windowSeconds
        );

        $result = $wpdb->query($sql);
        if ($result === false) {
            return new RateLimitDecision(false, 0, $windowSeconds, 'minpin_rate_limited');
        }

        // Read back current count + expires_at.
        $row = $wpdb->get_row(
            "SELECT count, expires_at FROM {$table} WHERE bucket_key = {$key}",
            \ARRAY_A
        );

        if ($row === null) {
            // Post-upsert row should exist; defensive fail-closed.
            return new RateLimitDecision(false, 0, $windowSeconds, 'minpin_rate_limited');
        }

        $count = (int) $row['count'];
        $expiresAt = (int) $row['expires_at'];
        $retryAfter = max(1, $expiresAt - $now);

        if ($count > $limit) {
            return new RateLimitDecision(false, $count, $retryAfter, 'minpin_rate_limited');
        }

        return new RateLimitDecision(true, $count, $retryAfter);
    }

    /** What check() would answer to one more, without counting it. */
    public function peek(string $bucket, int $limit): RateLimitDecision
    {
        /** @var \wpdb $wpdb */
        global $wpdb;
        $now = ($this->now)();
        $row = $wpdb->get_row(
            "SELECT count, expires_at FROM {$wpdb->prefix}minpin_rate_limits WHERE bucket_key = " . self::key($bucket),
            \ARRAY_A
        );
        $left  = (int) ($row['expires_at'] ?? 0) - $now;
        $count = $left >= 0 ? (int) ($row['count'] ?? 0) : 0;

        return $count >= $limit
            ? new RateLimitDecision(false, $count, max(1, $left), 'minpin_rate_limited')
            : new RateLimitDecision(true, $count, max(1, $left));
    }

    /** Takes one check() back: what it counted has not happened. */
    public function giveBack(string $bucket): void
    {
        /** @var \wpdb $wpdb */
        global $wpdb;
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}minpin_rate_limits SET count = count - 1 WHERE bucket_key = " . self::key($bucket) . " AND count > 0 AND expires_at >= %d",
            ($this->now)(),
        ));
    }

    /**
     * The key as a binary literal, like its column: SQLite, which WordPress Playground runs on, never
     * finds a binary value by a text one, and every visitor would be refused.
     */
    private static function key(string $bucket): string
    {
        return "x'" . bin2hex(hash('sha256', $bucket)) . "'";
    }
}
