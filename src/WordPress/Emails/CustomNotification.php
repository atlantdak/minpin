<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails;

use MinPin\Modules\Appointment\Entities\Reservation;

/**
 * A notification the owner has made: what happens, who hears of it and through which channel.
 * Its texts, switch and times are options of an email like those of MinPin (EmailOptions).
 */
final class CustomNotification
{
    public const EVENTS = ['booked', 'confirmed', 'changed', 'cancelled', 'no_show', ...self::TIMED];

    /** The events at a time of their own: some hours before or after a visit. The others happen to a booking. */
    public const TIMED = ['before', 'after'];

    /** 'address': only the addresses in its settings. */
    public const AUDIENCES = ['customer', 'employee', 'admin', 'address'];

    /**
     * @param string $event one of EVENTS
     * @param string $audience one of AUDIENCES
     * @param string $channel 'email' or the id of a channel of an add-on
     * @param list<int> $services only about visits of these services; empty: of any
     * @param list<int> $employees only about visits to these employees; empty: to anyone
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $event,
        public readonly string $audience,
        public readonly string $channel = NotificationChannels::EMAIL,
        public readonly array $services = [],
        public readonly array $employees = [],
    ) {
    }

    public function key(): string
    {
        return 'custom_' . $this->id;
    }

    public function optionName(): string
    {
        return $this->key() . '_email';
    }

    /** @return 'before'|'after'|null */
    public function timed(): ?string
    {
        return in_array($this->event, self::TIMED, true) ? $this->event : null;
    }

    public function suits(Reservation $visit): bool
    {
        return ($this->services === [] || in_array($visit->getServiceId(), $this->services, true))
            && ($this->employees === [] || in_array($visit->getEmployeeId(), $this->employees, true));
    }

    /** @return array{id: int, name: string, event: string, audience: string, channel: string, services: list<int>, employees: list<int>} */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    /** @param array<string, mixed> $row from toArray() */
    public static function fromArray(array $row): self
    {
        $ids = static fn (mixed $list): array => array_values(array_map('intval', is_array($list) ? $list : []));

        return new self(
            (int) ($row['id'] ?? 0),
            (string) ($row['name'] ?? ''),
            (string) ($row['event'] ?? ''),
            (string) ($row['audience'] ?? ''),
            (string) ($row['channel'] ?? NotificationChannels::EMAIL),
            $ids($row['services'] ?? []),
            $ids($row['employees'] ?? []),
        );
    }
}
