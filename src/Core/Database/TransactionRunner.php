<?php

declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.

namespace MinPin\Core\Database;

use Closure;

/**
 * The only owner of START TRANSACTION / COMMIT / ROLLBACK in src/ (spec F28, D17).
 *
 * MySQL does not nest transactions: a second START TRANSACTION silently commits the
 * first. So one runner exists per request (Plugin::transactionRunner()), and it counts
 * depth. The outermost call opens and closes the transaction; inner calls join it
 * without issuing SQL.
 *
 * One transaction is one database session. wpdb::query() reconnects
 * on a lost connection and re-runs the statement on the new session, where it autocommits and the
 * row locks taken earlier — the ones a scoped write is authorized under — are gone. So while a
 * transaction is open, wpdb's reconnect is switched off (a lost connection fails the statement),
 * and the session id read right after START TRANSACTION must still be the one in use before
 * COMMIT and wherever assertSameSession() is called; a change or an unreadable id rolls back and
 * throws. A caller that wants to retry retries the whole transaction.
 */
final class TransactionRunner
{
    private int $depth = 0;

    /** @var list<callable> */
    private array $afterCommit = [];

    /** @var Closure(): ?int */
    private readonly Closure $sessionId;

    private ?int $sessionAtStart = null;

    /**
     * @param (Closure(): ?int)|null $sessionId the current database session id, null when it
     *        cannot be read; defaults to the mysqli handle's thread_id, the server's
     *        CONNECTION_ID() of that connection (read client-side, so no query of its own can be
     *        suppressed or answered from a stale result). A reconnect makes a new handle.
     */
    public function __construct(private readonly \wpdb $wpdb, ?Closure $sessionId = null)
    {
        $this->sessionId = $sessionId ?? fn (): ?int => self::threadIdOf($this->wpdb);
    }

    /**
     * Throws unless a transaction is open and its database session is still the one it started
     * on: locks taken on another session are not held by this transaction. Called right after a
     * scope's locking reads.
     *
     * @throws \RuntimeException
     */
    public function assertSameSession(): void
    {
        if ($this->depth === 0 || $this->sessionAtStart === null) {
            throw new \RuntimeException('No open transaction: the database session cannot be verified.');
        }
        if (($this->sessionId)() !== $this->sessionAtStart) {
            throw new \RuntimeException('The database session changed inside the transaction; its locks are gone.');
        }
    }

    /**
     * Depth 0: START TRANSACTION → $fn() → COMMIT → run after-commit queue → return result.
     *          $fn() throws → ROLLBACK, discard after-commit queue, rethrow.
     *          A queued callback throws after COMMIT → the rest of the queue still runs, then
     *          AfterCommitException carrying the committed result and the first failure;
     *          the data stays committed.
     * Depth >0: call $fn() inside the current transaction (no SQL issued). Throwables propagate.
     *
     * @template T
     * @param callable():T $fn
     * @return T
     */
    public function run(callable $fn): mixed
    {
        if ($this->depth > 0) {
            return $this->joinCurrent($fn);
        }

        return $this->runOutermost($fn, false);
    }

    /**
     * Like run(), but a returned \WP_Error means failure:
     * Depth 0: $fn() returns WP_Error → ROLLBACK, discard queue, return the WP_Error.
     *          $fn() throws TransactionAbortedException → ROLLBACK, return $e->error.
     *          Otherwise as run(): COMMIT, and a failing after-commit callback throws
     *          AfterCommitException with the committed result.
     * Depth >0: $fn() returns WP_Error → throw new TransactionAbortedException($error)
     *           (the outermost runUnlessError()/run() rolls back).
     *
     * @template T
     * @param callable():(T|\WP_Error) $fn
     * @return T|\WP_Error
     */
    public function runUnlessError(callable $fn): mixed
    {
        if ($this->depth > 0) {
            $result = $this->joinCurrent($fn);
            if ($result instanceof \WP_Error) {
                throw new TransactionAbortedException($result);
            }
            return $result;
        }

        return $this->runOutermost($fn, true);
    }

    /**
     * Depth 0: run $fn now. Depth >0: queue until the outermost COMMIT; dropped on ROLLBACK.
     *
     * Queued callbacks run in registration order at depth 0, so a callback may open its
     * own transaction. If a queued callback throws, the remaining callbacks still run, and
     * the first throwable is thrown after the last one, wrapped in AfterCommitException
     * (the data is already committed). At depth 0 a throwing $fn propagates unwrapped.
     */
    public function afterCommit(callable $fn): void
    {
        if ($this->depth === 0) {
            $fn();
            return;
        }

        $this->afterCommit[] = $fn;
    }

    public function depth(): int
    {
        return $this->depth;
    }

    public function isActive(): bool
    {
        return $this->depth > 0;
    }

    private function joinCurrent(callable $fn): mixed
    {
        $this->depth++;
        try {
            return $fn();
        } finally {
            $this->depth--;
        }
    }

    /**
     * A failed START TRANSACTION throws before $fn runs (nothing is open). A failed COMMIT is not
     * a committed write: ROLLBACK is attempted, the after-commit queue is dropped and a
     * RuntimeException (not AfterCommitException) is thrown. wpdb::query() answers 0 for these
     * statements on success, so only `false` is a failure.
     */
    private function runOutermost(callable $fn, bool $errorResultAborts): mixed
    {
        $retries = $this->wpdb->reconnect_retries;
        $this->wpdb->reconnect_retries = 0;
        try {
            [$result, $committed] = $this->runOnOneSession($fn, $errorResultAborts);
        } finally {
            $this->wpdb->reconnect_retries = $retries;
            $this->sessionAtStart = null;
        }
        if ($committed) {
            $this->flushAfterCommit($result);
        }

        return $result;
    }

    /**
     * Runs $fn between START TRANSACTION and COMMIT on one session.
     *
     * @return array{mixed, bool} the result, and whether it was committed (not rolled back)
     */
    private function runOnOneSession(callable $fn, bool $errorResultAborts): array
    {
        if ($this->wpdb->query('START TRANSACTION') === false) {
            throw new \RuntimeException('START TRANSACTION failed: ' . $this->wpdb->last_error);
        }
        $this->depth = 1;
        $this->sessionAtStart = ($this->sessionId)();
        if ($this->sessionAtStart === null) {
            $this->rollback();
            throw new \RuntimeException('The database session id could not be read; nothing was written.');
        }

        try {
            $result = $fn();
        } catch (TransactionAbortedException $e) {
            $this->rollback();
            if ($errorResultAborts) {
                return [$e->error, false];
            }
            throw $e;
        } catch (\Throwable $e) {
            $this->rollback();
            throw $e;
        }

        if ($errorResultAborts && $result instanceof \WP_Error) {
            $this->rollback();
            return [$result, false];
        }

        try {
            $this->assertSameSession();
        } catch (\RuntimeException $e) {
            $this->rollback();
            throw $e;
        }

        $this->depth = 0;
        if ($this->wpdb->query('COMMIT') === false) {
            // Never treat it as committed: no after-commit callback, no finalize by the caller.
            $error = $this->wpdb->last_error;
            $this->rollback();
            throw new \RuntimeException('COMMIT failed: ' . $error);
        }

        return [$result, true];
    }

    /**
     * The connection's thread id (= CONNECTION_ID()), or null without a live mysqli handle. The SQLite
     * driver of WordPress (Playground) opens one file and never reconnects: there the handle is the session.
     */
    private static function threadIdOf(\wpdb $wpdb): ?int
    {
        try {
            $dbh = $wpdb->dbh;
            if (is_object($dbh) && defined('DB_ENGINE') && DB_ENGINE === 'sqlite') {
                return spl_object_id($dbh);
            }
            $id  = is_object($dbh) ? $dbh->thread_id : null;
        } catch (\Throwable) {
            return null;
        }

        return is_int($id) && $id > 0 ? $id : null;
    }

    private function rollback(): void
    {
        $this->depth       = 0;
        $this->afterCommit = [];
        $this->wpdb->query('ROLLBACK');
    }

    /**
     * Run the queue after COMMIT. Every callback runs; the first failure is thrown last as
     * AfterCommitException carrying $result, the value the committed transaction returned.
     */
    private function flushAfterCommit(mixed $result): void
    {
        $queue             = $this->afterCommit;
        $this->afterCommit = [];
        $first             = null;

        foreach ($queue as $callback) {
            try {
                $callback();
            } catch (\Throwable $e) {
                $first ??= $e;
            }
        }

        if ($first !== null) {
            throw new AfterCommitException($result, $first);
        }
    }
}
