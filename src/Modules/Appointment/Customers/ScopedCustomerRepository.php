<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Customers;

use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Core\Customers\CustomerEraseService;
use MinPin\Modules\Appointment\Scope\BookingScope;

/**
 * Customers with a booking in the viewer's scope, for a viewer who reads customers by location
 * (UnscopedSurfaceGate::mayReadCustomersInScope()). Drafts are not bookings, as in CustomerStatsService.
 *
 * It answers with an id, a name and the erased mark. The name is the one on the latest visible
 * booking; the profile's own name appears only when no visible booking carries one. A scoped writer
 * who types somebody's contact links that profile to the booking and must not learn from here whose
 * contact it was. For the same reason a search matches the name shown and nothing else.
 */
class ScopedCustomerRepository
{
    public function __construct(private readonly DataStoreInterface $store)
    {
    }

    /**
     * @param array{search?: ?string, is_erased?: bool, orderby?: string, order?: string, page?: int, per_page?: int} $query
     *        orderby `name` or `id`
     * @return list<array{id: int, name: string, is_erased: bool}>
     */
    public function findMany(BookingScope $scope, array $query): array
    {
        if ($scope->matchesNoBookings()) {
            return [];
        }

        [$name, $nameArgs]   = $this->nameOf($scope);
        [$where, $whereArgs] = $this->where($scope, $query);
        $order   = ($query['order'] ?? 'desc') === 'asc' ? 'ASC' : 'DESC';
        $sort    = ($query['orderby'] ?? 'id') === 'name' ? "shown_name {$order}, c.id {$order}" : "c.id {$order}";
        $perPage = max(1, min(100, (int) ($query['per_page'] ?? 10)));
        $offset  = (max(1, (int) ($query['page'] ?? 1)) - 1) * $perPage;

        $rows = $this->store->rawQuery(
            "SELECT c.id, c.is_erased, {$name} AS shown_name FROM `{$this->customers()}` c WHERE {$where} ORDER BY {$sort} LIMIT %d OFFSET %d",
            [...$nameArgs, ...$whereArgs, $perPage, $offset],
        );

        return array_map(self::row(...), $rows);
    }

    /** @param array{search?: ?string, is_erased?: bool} $query */
    public function count(BookingScope $scope, array $query): int
    {
        if ($scope->matchesNoBookings()) {
            return 0;
        }
        [$where, $args] = $this->where($scope, $query);

        return (int) ($this->store->rawQuery("SELECT COUNT(*) AS n FROM `{$this->customers()}` c WHERE {$where}", $args)[0]['n'] ?? 0);
    }

    /** @return array{id: int, name: string, is_erased: bool}|null null alike for a customer out of scope and for none */
    public function find(BookingScope $scope, int $id): ?array
    {
        if ($id <= 0 || $scope->matchesNoBookings()) {
            return null;
        }
        [$name, $nameArgs]   = $this->nameOf($scope);
        [$where, $whereArgs] = $this->where($scope, []);
        $rows = $this->store->rawQuery(
            "SELECT c.id, c.is_erased, {$name} AS shown_name FROM `{$this->customers()}` c WHERE c.id = %d AND {$where}",
            [...$nameArgs, $id, ...$whereArgs],
        );

        return $rows === [] ? null : self::row($rows[0]);
    }

    /**
     * The visible bookings as a condition over minpin_bookings.id, for CustomerStatsService.
     *
     * @return array{0: string, 1: list<int>}
     */
    public function visibleBookings(BookingScope $scope): array
    {
        return $scope->bookingCondition($this->reservations());
    }

    /**
     * @param array{search?: ?string, is_erased?: bool} $query
     * @return array{0: string, 1: list<int|string>}
     */
    private function where(BookingScope $scope, array $query): array
    {
        [$visible, $args] = $scope->bookingCondition($this->reservations(), 'b.id');
        $sql = "c.id IN (SELECT b.customer_id FROM `{$this->bookings()}` b WHERE b.customer_id IS NOT NULL AND b.status <> 'draft' AND {$visible})";

        if (isset($query['is_erased'])) {
            $sql   .= ' AND c.is_erased = %d';
            $args[] = $query['is_erased'] ? 1 : 0;
        }
        $search = trim((string) ($query['search'] ?? ''));
        if ($search !== '') {
            [$name, $nameArgs] = $this->nameOf($scope);
            // "!" as the escape character: MySQL and SQLite read it the same way.
            $like = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            // Which name is shown is found out customer by customer, so only for those who have a fitting one at all.
            $sql .= " AND (c.id IN (SELECT m.customer_id FROM `{$this->bookings()}` m WHERE m.customer_name LIKE %s ESCAPE '!')"
                . " OR CONCAT(c.first_name, ' ', c.last_name) LIKE %s ESCAPE '!') AND {$name} LIKE %s ESCAPE '!'";
            $args = [...$args, $like, $like, ...$nameArgs, $like];
        }

        return [$sql, $args];
    }

    /** @return array{0: string, 1: list<int>} */
    private function nameOf(BookingScope $scope): array
    {
        [$visible, $args] = $scope->bookingCondition($this->reservations(), 'n.id');

        return [
            "COALESCE((SELECT n.customer_name FROM `{$this->bookings()}` n WHERE n.customer_id = c.id AND n.status <> 'draft'"
            . " AND TRIM(n.customer_name) <> '' AND {$visible} ORDER BY n.date_created_gmt DESC, n.id DESC LIMIT 1),"
            . " TRIM(CONCAT(c.first_name, ' ', c.last_name)))",
            $args,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array{id: int, name: string, is_erased: bool}
     */
    private static function row(array $row): array
    {
        $name = trim((string) $row['shown_name']);

        return ['id' => (int) $row['id'], 'name' => $name !== '' ? CustomerEraseService::shownName($name) : __('Unknown', 'minpin'), 'is_erased' => (bool) (int) $row['is_erased']];
    }

    private function customers(): string
    {
        return $this->store->tableName('minpin_customers');
    }

    private function bookings(): string
    {
        return $this->store->tableName('minpin_bookings');
    }

    private function reservations(): string
    {
        return $this->store->tableName('minpin_reservations');
    }
}
