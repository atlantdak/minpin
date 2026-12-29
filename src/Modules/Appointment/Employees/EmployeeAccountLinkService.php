<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Employees;

use MinPin\Core\ActivityLog\ActivityLogger;
use MinPin\Core\ActivityLog\ActivityNote;
use MinPin\Core\Database\TransactionRunner;
use MinPin\Modules\Appointment\Entities\Employee;
use MinPin\Modules\Appointment\Repositories\EmployeeRepository;
use MinPin\Modules\Appointment\Team\SiteUsers;
use MinPin\WordPress\Rest\ErrorFactory;
use Closure;
use WP_Error;

/**
 * The employee↔WordPress account link (capability spec D6).
 *
 * The link is a grant of access — the linked account inherits the employee's booking
 * scope — so it is written only here: validated (the user exists, backs no other
 * employee, the employee is not re-pointed silently), written as a compare-and-set
 * (EmployeeRepository::swapWpUserId) and committed in one transaction with its
 * minpin_activity_log row. The UNIQUE index on wp_user_id (schema 2.2.1) is the last line.
 */
final class EmployeeAccountLinkService
{
    /** @var Closure(int): bool */
    private readonly Closure $userExists;
    private readonly AccountLinkReadiness $readiness;

    /** @param (Closure(int): bool)|null $userExists defaults to the users of this site */
    public function __construct(
        private readonly EmployeeRepository $employees,
        private readonly ActivityLogger $log,
        private readonly TransactionRunner $tx,
        ?Closure $userExists = null,
        ?AccountLinkReadiness $readiness = null,
    ) {
        $this->readiness = $readiness ?? new AccountLinkReadiness();
        $this->userExists = $userExists
            ?? static fn (int $id): bool => (new SiteUsers())->find($id) !== null;
    }

    public function link(int $employeeId, int $userId): Employee|WP_Error
    {
        // Until schema 2.2.2 is recorded the unique index and the InnoDB engine (rollback with the
        // audit row) are not guaranteed: write no link.
        if (!$this->readiness->isReady()) {
            return ErrorFactory::custom(
                'minpin_account_link_unavailable',
                __('Account linking is unavailable until the database upgrade completes.', 'minpin'),
                503,
            );
        }

        $employee = $this->employees->findById($employeeId);
        if (!$employee instanceof Employee || $employee->getStatus() === 'trashed') {
            return $this->employeeNotFound();
        }
        if ($userId <= 0 || !($this->userExists)($userId)) {
            return ErrorFactory::custom('minpin_wp_user_not_found', __('WordPress user not found.', 'minpin'), 400);
        }

        $current = $employee->getWpUserId();
        if ($current === $userId) {
            return $employee;
        }
        if ($current !== null) {
            return $this->employeeAlreadyLinked();
        }

        $other = $this->employees->findByUserId($userId);
        if ($other !== null && $other->getId() !== $employeeId) {
            return $this->userAlreadyLinked();
        }

        $error = $this->write(
            $employeeId,
            null,
            $userId,
            'employee_account_linked',
            'user',
            new ActivityNote('account_linked', ['user' => $userId, 'employee' => $employeeId]),
            $this->employeeAlreadyLinked(),
        );

        return $error ?? $this->reload($employeeId);
    }

    public function unlink(int $employeeId): Employee|WP_Error
    {
        $employee = $this->employees->findById($employeeId);
        if (!$employee instanceof Employee) {
            return $this->employeeNotFound();
        }

        $current = $employee->getWpUserId();
        if ($current === null) {
            return $employee;
        }

        $error = $this->write(
            $employeeId,
            $current,
            null,
            'employee_account_unlinked',
            'user',
            new ActivityNote('account_unlinked', ['user' => $current, 'employee' => $employeeId]),
            $this->linkChanged(),
        );

        return $error ?? $this->reload($employeeId);
    }

    /** delete_user: a deleted WordPress user backs no employee. */
    public function unlinkUser(int $userId): void
    {
        $employee = $this->employees->findByUserId($userId);
        if ($employee === null || $employee->getId() === null) {
            return;
        }
        $employeeId = (int) $employee->getId();

        $this->write(
            $employeeId,
            $userId,
            null,
            'employee_account_unlinked',
            'system',
            new ActivityNote('account_user_deleted', ['user' => $userId, 'employee' => $employeeId]),
            $this->linkChanged(),
        );
    }

    /**
     * Compare-and-set plus audit row, in one transaction. Null on success; otherwise the error
     * to answer, and the transaction is rolled back:
     *  - $lostRace when the row no longer holds $expected (0 rows affected);
     *  - 409 minpin_wp_user_already_linked when the UNIQUE index on wp_user_id refuses the write;
     *  - 500 minpin_account_link_failed on any other database failure, including the audit row
     *    (the link must not stand without it).
     * The two exception sources are told apart by where they are thrown, not by message.
     */
    private function write(
        int $employeeId,
        ?int $expected,
        ?int $new,
        string $action,
        string $actorType,
        ActivityNote $note,
        WP_Error $lostRace,
    ): ?WP_Error {
        try {
            $outcome = $this->tx->runUnlessError(function () use ($employeeId, $expected, $new, $action, $actorType, $note, $lostRace): ?WP_Error {
                try {
                    $swapped = $this->employees->swapWpUserId($employeeId, $expected, $new);
                } catch (\RuntimeException $e) {
                    return self::isDuplicateKey($e) ? $this->userAlreadyLinked() : $this->linkFailed();
                }
                if (!$swapped) {
                    return $lostRace;
                }

                try {
                    $this->log->log(
                        entityType: 'employee',
                        entityId: $employeeId,
                        action: $action,
                        description: $note,
                        oldValues: ['wp_user_id' => $expected],
                        newValues: ['wp_user_id' => $new],
                        moduleType: 'appointment',
                        actorType: $actorType,
                    );
                } catch (\Throwable) {
                    return $this->linkFailed();
                }

                return null;
            });
        } catch (\RuntimeException) {
            // The runner could not open or commit the transaction: nothing is committed.
            return $this->linkFailed();
        }

        return $outcome instanceof WP_Error ? $outcome : null;
    }

    /** WpDataStore::update() carries wpdb's last_error; MySQL 1062 is "Duplicate entry". */
    private static function isDuplicateKey(\RuntimeException $e): bool
    {
        $message = $e->getMessage();
        return str_contains($message, 'Duplicate entry') || str_contains($message, '1062');
    }

    private function reload(int $employeeId): Employee|WP_Error
    {
        return $this->employees->findById($employeeId) ?? $this->employeeNotFound();
    }

    private function employeeNotFound(): WP_Error
    {
        return ErrorFactory::custom('minpin_employee_not_found', __('Employee not found.', 'minpin'), 404);
    }

    private function employeeAlreadyLinked(): WP_Error
    {
        return ErrorFactory::custom('minpin_employee_already_linked', __('This employee is linked to another account. Unlink it first.', 'minpin'), 409);
    }

    private function userAlreadyLinked(): WP_Error
    {
        return ErrorFactory::custom('minpin_wp_user_already_linked', __('This WordPress user is already linked to another employee.', 'minpin'), 409);
    }

    private function linkChanged(): WP_Error
    {
        return ErrorFactory::custom('minpin_employee_link_changed', __('The account link changed meanwhile. Reload and retry.', 'minpin'), 409);
    }

    private function linkFailed(): WP_Error
    {
        return ErrorFactory::custom('minpin_account_link_failed', __('The account link could not be recorded.', 'minpin'), 500);
    }
}
