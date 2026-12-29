<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Import;

/** Another booking plugin whose records are in the tables of this site. It is only read. */
interface ImportSource
{
    /** Stays the same for good: the table of moved records keeps it. */
    public function key(): string;

    /** The name of the plugin, for people. */
    public function name(): string;

    /** Whether its tables are on this site; the plugin itself may be switched off. */
    public function isHere(): bool;

    /** Three letters; null when it does not say. */
    public function currency(): ?string;

    /** @return array{services: int, employees: int, customers: int, bookings: int} */
    public function counts(): array;

    public function catalog(): SourceCatalog;

    /** @return list<SourceCustomer> the next ones by id */
    public function customers(int $after, int $limit): array;

    /** @return list<SourceBooking> the next ones by id; one that cannot be moved is there too, without a status */
    public function bookings(int $after, int $limit): array;
}
