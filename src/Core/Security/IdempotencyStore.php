<?php

declare(strict_types=1);

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Our own tables, which WordPress has no functions for; joined to the text are only names of tables and conditions from the code.
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Values go through prepare(); what is joined to the text is names of tables and columns from the code.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.

namespace MinPin\Core\Security;

use Closure;
use MinPin\Core\Log;

class IdempotencyStore
{
    /**
     * How long a claim lasts without an answer. A request that died (fatal error, killed
     * worker) blocks its key only this long. A request that lives longer proves with extend()
     * that nobody has taken its claim over before it commits.
     */
    public const LEASE_SECONDS = 300;

    /** @var Closure():int */
    private Closure $now;

    public function __construct(?Closure $nowProvider = null)
    {
        $this->now = $nowProvider ?? static fn(): int => time();
    }

    /**
     * Build a canonical fingerprint that uniquely identifies a request by:
     *   method | '|' | route | '|' | canonical_payload
     *
     * canonical_payload: if body is valid JSON, keys are sorted recursively and
     * re-encoded to eliminate ordering differences. Non-JSON bodies are used as-is.
     *
     * @param string $method HTTP method (e.g. 'POST', 'PUT').
     * @param string $route  The route path (e.g. '/minpin/v1/bookings/42').
     * @param string $body   Raw request body.
     * @return string sha256 hex fingerprint.
     */
    public static function buildFingerprint(string $method, string $route, string $body): string
    {
        if ($body !== '') {
            $decoded = json_decode($body, associative: true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $body = (string) json_encode(self::sortKeysRecursive($decoded), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }
        return hash('sha256', strtoupper($method) . '|' . $route . '|' . $body);
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function sortKeysRecursive(array $data): array
    {
        ksort($data);
        foreach ($data as $k => $v) {
            if (is_array($v)) {
                $data[$k] = self::sortKeysRecursive($v);
            }
        }
        return $data;
    }

    /**
     * Atomically claim an idempotency key. First-writer-wins semantics.
     *
     * - ACQUIRED    — INSERT IGNORE won; caller proceeds and must invoke finalize() post-commit.
     * - HIT         — row exists, hash matches, status > 0; return cachedStatus + cachedBody.
     * - IN_PROGRESS — row exists, hash matches, status == 0; concurrent caller holds the claim.
     * - CONFLICT    — row exists, hash mismatches.
     *
     * Expired rows are treated as fresh — the placeholder overwrites them.
     *
     * @see /wp-content/plugins/minpin/src/Core/Security/IdempotencyClaim.php
     */
    public function claim(string $key, string $requestHash, int $ttlSeconds): IdempotencyClaim
    {
        return $this->tryClaim(self::storedKey($key), $requestHash, $ttlSeconds, retries: 1);
    }

    /**
     * The key as stored: as given while it fits `idempotency_key varchar(64)`, its sha256
     * hex digest (exactly 64 chars) otherwise. Without this a longer client key is
     * silently truncated by INSERT IGNORE, the follow-up SELECT / finalize() never find
     * the row again, and every retry answers 409 in-progress until the key expires.
     * claim(), release() and finalize() all map through it, so callers pass the raw key.
     */
    public static function storedKey(string $key): string
    {
        return strlen($key) <= self::KEY_COLUMN_WIDTH ? $key : hash('sha256', $key);
    }

    private const KEY_COLUMN_WIDTH = 64;

    /**
     * Internal bounded-retry implementation of claim().
     *
     * On either null-row branch (row vanished between INSERT IGNORE and SELECT, or between
     * CAS UPDATE and re-SELECT), retry once. If the row still does not exist after the retry,
     * defensively return IN_PROGRESS so the client receives 409 and retries rather than
     * silently losing work. ACQUIRED is ONLY returned when INSERT IGNORE (or CAS UPDATE)
     * succeeds — never when the row is simply absent.
     *
     * @param int $retries Remaining retry budget (starts at 1, decrements to 0 on retry).
     */
    private function tryClaim(string $key, string $requestHash, int $ttlSeconds, int $retries): IdempotencyClaim
    {
        /** @var \wpdb $wpdb */
        global $wpdb;
        $table   = $wpdb->prefix . 'minpin_idempotency_keys';
        $now     = ($this->now)();
        $expires = $now + $ttlSeconds;

        $affected = $wpdb->query(
            $wpdb->prepare(
                "INSERT IGNORE INTO {$table} "
                . "(idempotency_key, request_hash, response_status, response_body, expires_at) "
                . "VALUES (%s, %s, %d, %s, %d)",
                $key,
                $requestHash,
                0,      // placeholder status
                '',     // placeholder body
                $expires
            )
        );

        if ($affected === 1) {
            return new IdempotencyClaim(IdempotencyClaim::ACQUIRED, lease: $expires);
        }

        // Row existed (or INSERT IGNORE was a no-op). Read it.
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT request_hash, response_status, response_body, expires_at "
                . "FROM {$table} WHERE idempotency_key = %s",
                $key
            ),
            \ARRAY_A
        );

        if ($row === null) {
            // Race: row was deleted between INSERT IGNORE and SELECT.
            // Retry once — the INSERT IGNORE on retry will succeed if the row is truly gone.
            if ($retries > 0) {
                return $this->tryClaim($key, $requestHash, $ttlSeconds, $retries - 1);
            }
            // Row keeps vanishing after retry. Defensively return IN_PROGRESS so the client
            // gets 409 and can retry. Never return ACQUIRED here — nothing was inserted.
            return new IdempotencyClaim(IdempotencyClaim::IN_PROGRESS);
        }

        // Expired row → attempt a compare-and-swap reclaim.
        // CAS invariant: the UPDATE only writes if the row is STILL expired at the moment
        // of the write (AND expires_at < %d). This prevents two concurrent reclaimers from
        // both returning ACQUIRED and causing duplicate side effects (booking creates, coupon
        // increments, etc.). The loser gets rows_affected=0 and must re-classify via re-SELECT.
        if ((int) $row['expires_at'] < $now) {
            $wpdb->query(
                $wpdb->prepare(
                    "UPDATE {$table} "
                    . "SET request_hash=%s, response_status=%d, response_body=%s, expires_at=%d "
                    . "WHERE idempotency_key = %s AND expires_at < %d",
                    $requestHash,
                    0,
                    '',
                    $expires,
                    $key,
                    $now
                )
            );

            if ($wpdb->rows_affected === 1) {
                // We won the CAS race — we own the claim.
                return new IdempotencyClaim(IdempotencyClaim::ACQUIRED, lease: $expires);
            }

            // Another caller beat us to the reclaim. Re-read the now-fresh row and
            // classify normally.
            $row = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT request_hash, response_status, response_body, expires_at "
                    . "FROM {$table} WHERE idempotency_key = %s",
                    $key
                ),
                \ARRAY_A
            );

            if ($row === null) {
                // Row vanished between CAS UPDATE and re-SELECT.
                // Retry once — INSERT IGNORE on retry will succeed if the row is truly gone.
                if ($retries > 0) {
                    return $this->tryClaim($key, $requestHash, $ttlSeconds, $retries - 1);
                }
                // Row keeps vanishing after retry. Defensively return IN_PROGRESS.
                return new IdempotencyClaim(IdempotencyClaim::IN_PROGRESS);
            }

            // Fall through to the normal fresh-row classification below.
        }

        // Hash mismatch → CONFLICT.
        if (!hash_equals((string) $row['request_hash'], $requestHash)) {
            return new IdempotencyClaim(IdempotencyClaim::CONFLICT);
        }

        // Hash matches. Placeholder? IN_PROGRESS : HIT.
        if ((int) $row['response_status'] === 0) {
            return new IdempotencyClaim(IdempotencyClaim::IN_PROGRESS);
        }

        return new IdempotencyClaim(
            IdempotencyClaim::HIT,
            (int) $row['response_status'],
            (string) $row['response_body']
        );
    }

    /**
     * Prove that the hold $lease is still ours and prolong it. False: the lease ran out and a
     * retry has taken the key over (or the row is gone), so the caller must not commit.
     *
     * Call it as the last statement of the write's transaction: the row stays locked until
     * COMMIT, so no retry can take the key over between this check and the commit, and a
     * rollback restores the short lease. A takeover always stores a later expires_at, which
     * is why that column identifies the hold.
     *
     * @throws \RuntimeException when the query fails
     */
    public function extend(string $key, string $requestHash, int $lease, int $ttlSeconds): bool
    {
        /** @var \wpdb $wpdb */
        global $wpdb;
        $table = $wpdb->prefix . 'minpin_idempotency_keys';

        $affected = $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$table} SET expires_at=%d "
                . "WHERE idempotency_key = %s AND request_hash = %s AND response_status = %d AND expires_at = %d",
                ($this->now)() + $ttlSeconds,
                self::storedKey($key),
                $requestHash,
                0,
                $lease
            )
        );
        if ($affected === false) {
            throw new \RuntimeException('Failed to prolong an idempotency claim: ' . $wpdb->last_error);
        }

        return $affected > 0;
    }

    /**
     * Release a claim whose write did not commit, so a retry with the same key runs again
     * instead of answering IN_PROGRESS until the key expires.
     *
     * Deletes only the placeholder (response_status = 0) of this key AND request hash:
     * a finalized response is never removed, and a claim made with another body is kept.
     * With $lease only that hold is released: not one taken over by a retry meanwhile.
     */
    public function release(string $key, string $requestHash, ?int $lease = null): void
    {
        $key = self::storedKey($key);
        /** @var \wpdb $wpdb */
        global $wpdb;
        $table = $wpdb->prefix . 'minpin_idempotency_keys';

        $deleted = $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$table} WHERE idempotency_key = %s AND request_hash = %s AND response_status = %d"
                . ($lease !== null ? ' AND expires_at = %d' : ''),
                ...($lease !== null ? [$key, $requestHash, 0, $lease] : [$key, $requestHash, 0])
            )
        );

        // wpdb reports a failed query by returning false, not by throwing.
        if ($deleted === false) {
            Log::error('MinPin idempotency release failed: ' . $wpdb->last_error);
        }
    }

    /**
     * Finalize a claim by upgrading the placeholder row with the real response.
     * Only updates if the stored request_hash matches (paranoia safeguard against
     * finalize-after-conflict or finalize-after-expiry-replaced-claim).
     */
    public function finalize(string $key, string $requestHash, int $status, string $body, int $ttlSeconds): bool
    {
        $key = self::storedKey($key);
        /** @var \wpdb $wpdb */
        global $wpdb;
        $table   = $wpdb->prefix . 'minpin_idempotency_keys';
        $expires = ($this->now)() + $ttlSeconds;

        $affected = $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$table} "
                . "SET response_status=%d, response_body=%s, expires_at=%d "
                . "WHERE idempotency_key = %s AND request_hash = %s",
                $status,
                $body,
                $expires,
                $key,
                $requestHash
            )
        );

        return is_int($affected) && $affected > 0;
    }
}
