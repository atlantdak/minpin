<?php

declare(strict_types=1);

// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Values go through prepare(); what is joined to the text is names of tables and columns from the code.

namespace MinPin\Modules\Appointment\BookingService;

use MinPin\Core\Database\NamedLock;
use MinPin\Core\Database\TransactionRunner;

/**
 * MySQL named locks per employee for booking writes that occupy capacity.
 *
 * Lock order is step 1 of spec D17: employee locks in ascending id order, taken
 * BEFORE the write transaction opens, released in reverse order after COMMIT or
 * ROLLBACK. A named lock belongs to the connection, so MySQL frees it if PHP dies.
 * Holding several named locks at once needs MySQL >= 5.7.5 or MariaDB >= 10.0.2
 * (checked on activation by DatabaseRequirements).
 *
 * Named locks are server-wide: two sites on one MySQL server (different databases, or one
 * database with different table prefixes) would otherwise wait on each other's employees
 * with the same id. The name therefore carries a 12-hex scope of `DB_NAME|table_prefix`
 *. SQL can compute the same name as
 * `CONCAT('minpin_booking_employee_', LEFT(MD5(CONCAT(DATABASE(), '|', '<prefix>')), 12), '_', <id>)`
 * because WordPress connects to DB_NAME.
 */
final class EmployeeBookingLock
{
    public const TIMEOUT_SECONDS = 5;

    private const NAME_PREFIX = 'minpin_booking_employee_';

    private readonly string $scope;

    public function __construct(
        private readonly \wpdb $wpdb,
        private readonly TransactionRunner $tx,
        /** 12-hex site scope of the lock names; null → derived from DB_NAME and the table prefix. */
        ?string $scope = null,
    ) {
        $this->scope = $scope
            ?? substr(md5((defined('DB_NAME') ? (string) DB_NAME : '') . '|' . $wpdb->prefix), 0, 12);
    }

    /** `minpin_booking_employee_{scope}_{id}`: at most 23 + 12 + 1 + 20 = 56 characters, under MySQL's 64. */
    public function lockName(int $employeeId): string
    {
        return self::NAME_PREFIX . $this->scope . '_' . $employeeId;
    }

    /**
     * @template T
     * @param int[] $employeeIds
     * @param callable():T $fn
     * @return T
     * @throws EmployeeLockTimeoutException
     */
    public function withLocks(array $employeeIds, callable $fn): mixed
    {
        $ids = array_values(array_unique(array_map('intval', $employeeIds)));
        if ($ids === []) {
            return $fn();
        }

        if ($this->tx->isActive()) {
            throw new \LogicException('Employee booking locks must be taken before a transaction is opened.');
        }

        sort($ids, SORT_NUMERIC);
        $acquired = [];

        try {
            foreach ($ids as $id) {
                $result = $this->wpdb->get_var(
                    $this->wpdb->prepare('SELECT GET_LOCK(%s, %d)', $this->lockName($id), self::TIMEOUT_SECONDS)
                );
                // '0' timed out, NULL error.
                if (!NamedLock::isTaken($result)) {
                    throw new EmployeeLockTimeoutException($id);
                }
                $acquired[] = $id;
            }

            return $fn();
        } finally {
            foreach (array_reverse($acquired) as $id) {
                $this->wpdb->get_var(
                    $this->wpdb->prepare('SELECT RELEASE_LOCK(%s)', $this->lockName($id))
                );
            }
        }
    }
}
