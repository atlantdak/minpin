<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Catalog;

use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Core\DateTime\SiteClock;

/**
 * What the public catalogue shows: only published records a customer can book. Like the booking
 * form (VisitorEmployees), a service needs a published employee and an employee a published service.
 * One query per list.
 */
final class CatalogQuery
{
    public function __construct(
        private readonly DataStoreInterface $store,
        private readonly SiteClock $clock = new SiteClock(),
    ) {
    }

    /**
     * Price and duration come as a range: an employee may have their own.
     *
     * @param array{ids?: list<int>, categories?: list<int>, employee?: int, orderby?: string, order?: string, limit?: int} $filter
     * @return list<array<string, mixed>>
     */
    public function services(array $filter = []): array
    {
        $where = ["s.status = 'published'"];
        $args  = [];
        $this->in('s.id', $filter['ids'] ?? [], $where, $args);
        $this->in('s.category_id', $filter['categories'] ?? [], $where, $args);
        $this->in('l.employee_id', array_filter([$filter['employee'] ?? 0]), $where, $args);
        $order = $this->order($filter, 's', ['name' => 's.title', 'price' => 'price_from', 'duration' => 'duration_from']);
        $args[] = $this->limit($filter);

        // s.*: a column of a newer version (image_url) is used when the table has it.
        return $this->store->rawQuery(
            "SELECT s.*, c.name AS category_name,
                MIN(COALESCE(l.price_override, s.price)) AS price_from, MAX(COALESCE(l.price_override, s.price)) AS price_to,
                MIN(COALESCE(l.duration_override, s.duration)) AS duration_from, MAX(COALESCE(l.duration_override, s.duration)) AS duration_to
            FROM `{$this->table('services')}` s
            INNER JOIN `{$this->table('service_employees')}` l ON l.service_id = s.id
            INNER JOIN `{$this->table('employees')}` e ON e.id = l.employee_id AND e.status = 'published'
            LEFT JOIN `{$this->table('service_categories')}` c ON c.id = s.category_id
            WHERE " . implode(' AND ', $where) . " GROUP BY s.id ORDER BY {$order} LIMIT %d",
            $args,
        );
    }

    /**
     * Categories with at least one service to book.
     *
     * @param array{ids?: list<int>, orderby?: string, order?: string, limit?: int} $filter
     * @return list<array<string, mixed>>
     */
    public function categories(array $filter = []): array
    {
        $where = ["s.status = 'published'"];
        $args  = [];
        $this->in('c.id', $filter['ids'] ?? [], $where, $args);
        $order  = $this->order($filter, 'c', ['name' => 'c.name']);
        $args[] = $this->limit($filter);

        return $this->store->rawQuery(
            "SELECT c.id, c.name, COUNT(DISTINCT s.id) AS services
            FROM `{$this->table('service_categories')}` c
            INNER JOIN `{$this->table('services')}` s ON s.category_id = c.id
            INNER JOIN `{$this->table('service_employees')}` l ON l.service_id = s.id
            INNER JOIN `{$this->table('employees')}` e ON e.id = l.employee_id AND e.status = 'published'
            WHERE " . implode(' AND ', $where) . " GROUP BY c.id, c.name, c.sort_order ORDER BY {$order} LIMIT %d",
            $args,
        );
    }

    /**
     * Email and phone leave the database only when they are asked for.
     *
     * @param array{ids?: list<int>, service?: int, location?: int, orderby?: string, order?: string, limit?: int} $filter
     * @return list<array<string, mixed>>
     */
    public function employees(array $filter = [], bool $withContacts = false): array
    {
        $args    = [];
        $service = '';
        if (($filter['service'] ?? 0) > 0) {
            $service = ' AND s.id = %d';
            $args[]  = $filter['service'];
        }
        $where = [$this->isBookable($service)];
        $this->in('e.id', $filter['ids'] ?? [], $where, $args);
        if (($filter['location'] ?? 0) > 0) {
            $places  = $this->placesOf('e.id');
            $where[] = "(EXISTS ({$places} AND w.location_id = %d) OR NOT EXISTS ({$places}))";
            array_push($args, $this->clock->today(), $filter['location'], $this->clock->today());
        }
        $order  = $this->order($filter, 'e', ['name' => 'e.name']);
        $args[] = $this->limit($filter);

        return $this->store->rawQuery(
            'SELECT e.id, e.name, e.bio, e.avatar_url' . ($withContacts ? ', e.email, e.phone' : '')
            . " FROM `{$this->table('employees')}` e WHERE " . implode(' AND ', $where) . " ORDER BY {$order} LIMIT %d",
            $args,
        );
    }

    /**
     * Names of the services these employees do, in the order of the catalogue.
     *
     * @param list<int> $employees
     * @return array<int, list<string>> by employee id
     */
    public function serviceNames(array $employees): array
    {
        if ($employees === []) {
            return [];
        }
        $where = ["s.status = 'published'"];
        $args  = [];
        $this->in('l.employee_id', $employees, $where, $args);
        $rows = $this->store->rawQuery(
            "SELECT l.employee_id, s.title FROM `{$this->table('service_employees')}` l
            INNER JOIN `{$this->table('services')}` s ON s.id = l.service_id
            WHERE " . implode(' AND ', $where) . ' ORDER BY s.sort_order ASC, s.id ASC',
            $args,
        );
        $names = [];
        foreach ($rows as $row) {
            $names[(int) $row['employee_id']][] = (string) $row['title'];
        }

        return $names;
    }

    /**
     * Locations where somebody who can be booked works. An employee without places in the schedule
     * works at any of them, as in the booking form.
     *
     * @param array{ids?: list<int>, orderby?: string, order?: string, limit?: int} $filter
     * @return list<array<string, mixed>>
     */
    public function locations(array $filter = []): array
    {
        $bookable = $this->isBookable();
        $places   = $this->placesOf('e.id');
        $today    = $this->clock->today();
        $where    = [
            "p.status = 'published'",
            "EXISTS (SELECT 1 FROM `{$this->table('employees')}` e WHERE {$bookable}
                AND (EXISTS ({$places} AND w.location_id = p.id) OR NOT EXISTS ({$places})))",
        ];
        $args = [$today, $today];
        $this->in('p.id', $filter['ids'] ?? [], $where, $args);
        $order  = $this->order($filter, 'p', ['name' => 'p.name']);
        $args[] = $this->limit($filter);

        return $this->store->rawQuery(
            "SELECT p.id, p.name, p.info, p.address, p.city, p.country, p.postcode, p.phone, p.email, p.lat, p.lng
            FROM `{$this->table('locations')}` p WHERE " . implode(' AND ', $where) . " ORDER BY {$order} LIMIT %d",
            $args,
        );
    }

    /** A condition on "e". */
    private function isBookable(string $andService = ''): string
    {
        return "e.status = 'published' AND EXISTS (SELECT 1 FROM `{$this->table('service_employees')}` l
            INNER JOIN `{$this->table('services')}` s ON s.id = l.service_id
            WHERE l.employee_id = e.id AND s.status = 'published'{$andService})";
    }

    /** Places of the weekly schedule and of work on dates still ahead (EmployeeLocationsController). Takes today. */
    private function placesOf(string $employee): string
    {
        return "SELECT 1 FROM `{$this->table('schedules')}` w WHERE w.employee_id = {$employee} AND w.location_id IS NOT NULL
            AND (w.start_date IS NULL OR (w.type = 'work' AND w.end_date >= %s))";
    }

    private function table(string $name): string
    {
        return $this->store->tableName('minpin_' . $name);
    }

    /**
     * @param array<int, int> $ids   nothing → no limit
     * @param list<string>    $where
     * @param list<mixed>     $args
     */
    private function in(string $column, array $ids, array &$where, array &$args): void
    {
        if ($ids !== []) {
            $where[] = "{$column} IN (" . implode(', ', array_fill(0, count($ids), '%d')) . ')';
            array_push($args, ...array_values($ids));
        }
    }

    /**
     * @param array<string, mixed>  $filter
     * @param array<string, string> $columns
     */
    private function order(array $filter, string $alias, array $columns): string
    {
        $direction = ($filter['order'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';

        return ($columns[$filter['orderby'] ?? ''] ?? "{$alias}.sort_order") . " {$direction}, {$alias}.id {$direction}";
    }

    /** @param array<string, mixed> $filter */
    private function limit(array $filter): int
    {
        return $filter['limit'] ?? 100;
    }
}
