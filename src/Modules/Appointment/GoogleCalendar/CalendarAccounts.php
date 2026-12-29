<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\GoogleCalendar;

use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Core\Security\StoredSecret;

/** The table of connected Google accounts. A row without access only keeps why connecting failed. */
final class CalendarAccounts
{
    public const TABLE  = 'minpin_calendar_accounts';
    /** employee_id of the calendar that gets the visits of everybody. */
    public const SHARED = 0;

    public function __construct(private readonly DataStoreInterface $store)
    {
    }

    /** @return array<string, mixed>|null */
    public function of(int $employeeId): ?array
    {
        return $this->rows('employee_id = %d', [$employeeId])[0] ?? null;
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->rows('id = %d', [$id])[0] ?? null;
    }

    /** @return list<array<string, mixed>> those Google was connected to, working or not */
    public function connected(): array
    {
        return $this->rows("access <> ''", []);
    }

    /** @return list<array<string, mixed>> those whose Google calendar closes time in the booking form */
    public function readingBusy(): array
    {
        return $this->rows("access <> '' AND read_busy = 1 AND employee_id <> %d", [self::SHARED]);
    }

    /** @param array<string, mixed> $data */
    public function save(int $employeeId, array $data): void
    {
        $row = $this->of($employeeId);
        if ($row === null) {
            $this->store->insert(self::TABLE, $data + ['employee_id' => $employeeId, 'access' => '', 'token' => '']);
        } else {
            $this->store->update(self::TABLE, $data, ['id' => (int) $row['id']]);
        }
    }

    /** @param array<string, mixed> $data written unless the account was connected anew meanwhile */
    public function note(array $account, array $data): void
    {
        $this->store->update(self::TABLE, $data, ['id' => (int) $account['id'], 'access' => (string) $account['access']]);
    }

    /** Google has just answered as it should. */
    public function works(array $account): void
    {
        $this->note($account, [
            'problem'      => $account['problem'] === 'busy_scope' ? 'busy_scope' : '',
            'next_try_gmt' => null,
            'checked_gmt'  => self::now(),
        ]);
    }

    public function remove(int $id): void
    {
        foreach ([CalendarEvents::TABLE, BusyTimes::TABLE] as $table) {
            $this->store->delete($table, ['account_id' => $id]);
        }
        $this->store->delete(self::TABLE, ['id' => $id]);
    }

    /** With other keys, what was refused may work now. */
    public function forgetProblems(): void
    {
        $this->store->rawQueryOrFail(
            "UPDATE {$this->store->tableName(self::TABLE)} SET problem = '', next_try_gmt = NULL WHERE problem IN ('no_keys', 'keys', 'off', 'api_off')",
        );
    }

    /**
     * @param array{refresh: string, client: string, person: string, email: string, scopes: list<string>} $access
     */
    public static function sealed(#[\SensitiveParameter] array $access): string
    {
        return StoredSecret::isAvailable() ? StoredSecret::encrypt((string) wp_json_encode($access)) : throw new GoogleError('no_encryption');
    }

    /**
     * @param array<string, mixed> $account
     * @return array{refresh: string, client: string, person: string, email: string, scopes: list<string>}|null null: it cannot be read
     */
    public static function access(array $account): ?array
    {
        $access = json_decode(StoredSecret::decrypt((string) $account['access']), true);

        return is_array($access) && is_string($access['refresh'] ?? null) ? $access : null;
    }

    public static function now(int $in = 0): string
    {
        return gmdate('Y-m-d H:i:s', time() + $in);
    }

    /**
     * @param list<int|string> $args
     * @return list<array<string, mixed>>
     */
    private function rows(string $where, array $args): array
    {
        return $this->store->rawQueryOrFail("SELECT * FROM {$this->store->tableName(self::TABLE)} WHERE {$where} ORDER BY employee_id", $args);
    }
}
