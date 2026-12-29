<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Import;

/** What another plugin offers: ids are its own, times are of the site, money is a decimal string. */
final class SourceCatalog
{
    /**
     * @param list<array{id: int, name: string}> $categories
     * @param list<array{id: int, name: string, info?: string, address?: string, phone?: string, lat?: ?string, lng?: ?string, active: bool}> $locations
     * @param list<array{id: int, title: string, description: string, category: int, minutes: int, before: int, after: int, price: string, min: int, max: int, color: string, active: bool, deposit?: array{0: string, 1: string}, group?: bool, multiply?: bool, photo?: string, notBefore?: ?int, notAfter?: ?int, notices?: array{0: string, 1: string}}> $services
     *        group: several bookings share one time; multiply: the price is for each person; notBefore and notAfter: minutes before a visit when it can be booked
     * @param list<array{id: int, name: string, email: string, phone: string, bio: string, color: string, photo: string, active: bool}> $employees
     * @param list<array{service: int, employee: int, price: ?string, minutes?: ?int, min?: ?int, max?: ?int}> $links null: as the service has it
     * @param list<array{employee: int, location: ?int, day?: int, from?: string, to?: string, start?: string, end?: string, type: string}> $hours
     *        employee 0: everyone; day: 0 is Sunday; from and to: dates; location null: the first of the employee's own
     * @param array<int, list<int>> $places employee => locations, the main one first
     */
    public function __construct(
        public readonly array $categories,
        public readonly array $locations,
        public readonly array $services,
        public readonly array $employees,
        public readonly array $links,
        public readonly array $hours,
        public readonly array $places = [],
    ) {
    }
}
