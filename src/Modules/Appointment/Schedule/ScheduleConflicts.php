<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Schedule;

use MinPin\Core\Customers\CustomerEraseService;
use MinPin\Modules\Appointment\Entities\ScheduleEntry;
use MinPin\Modules\Appointment\Repositories\ReservationRepository;
use MinPin\Modules\Appointment\Repositories\ScheduleRepository;
use MinPin\Modules\Appointment\Scope\BookingScope;
use MinPin\Modules\Appointment\Support\EntityLabelResolver;

/** Expected visits that a day off or other hours on some dates would leave without working time. */
final class ScheduleConflicts
{
    /** @param \DateTimeZone|null $siteTimezone null → wp_timezone_string() */
    public function __construct(
        private readonly ReservationRepository $reservations,
        private readonly EntityLabelResolver $labels,
        private readonly ?\DateTimeZone $siteTimezone = null,
        private readonly ?\Closure $now = null,
    ) {
    }

    /**
     * @param int             $employeeId ScheduleRepository::EVERYONE for the whole business
     * @param int|null        $locationId only visits there
     * @param string          $from       first site day, Y-m-d
     * @param string          $to         last site day, Y-m-d
     * @param ScheduleEntry[] $entries    the rows of the dates; a day off leaves nothing
     * @return list<array<string, mixed>> in order of time; who comes only when the scope opens the visit
     */
    public function of(int $employeeId, ?int $locationId, string $from, string $to, array $entries, BookingScope $scope): array
    {
        $tz    = $this->siteTimezone ?? new \DateTimeZone(wp_timezone_string());
        $first = new \DateTimeImmutable($from, $tz);
        $now   = $this->now !== null ? ($this->now)() : new \DateTimeImmutable('now');
        $rows  = $this->reservations->findExpectedRows(
            max($first, $now),
            (new \DateTimeImmutable($to, $tz))->modify('+1 day'),
            $employeeId === ScheduleRepository::EVERYONE ? null : $employeeId,
            $locationId,
        );

        $day   = DaySchedule::fromEntries($entries);
        $open  = $day->isDayOff() ? [] : $day->workingIntervals();
        $utc   = new \DateTimeZone('UTC');
        $rows  = array_values(array_filter($rows, static function (array $row) use ($open, $tz, $utc): bool {
            $start = (new \DateTimeImmutable((string) $row['start_gmt'], $utc))->setTimezone($tz);
            $end   = (new \DateTimeImmutable((string) $row['end_gmt'], $utc))->setTimezone($tz);
            $from  = (int) $start->format('G') * 60 + (int) $start->format('i');
            $to    = $end->format('Y-m-d') === $start->format('Y-m-d')
                ? (int) $end->format('G') * 60 + (int) $end->format('i')
                : $from + intdiv($end->getTimestamp() - $start->getTimestamp(), 60);
            foreach ($open as $interval) {
                $here = $interval->locationId === null || $row['location_id'] === null || $interval->locationId === (int) $row['location_id'];
                if ($here && $from >= $interval->startMin && $to <= $interval->endMin) {
                    return false;
                }
            }

            return true;
        }));

        return $this->present($rows, $scope);
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function present(array $rows, BookingScope $scope): array
    {
        $ids       = static fn (string $column): array => array_values(array_unique(array_filter(array_map('intval', array_column($rows, $column)))));
        $services  = $this->labels->serviceLabels($ids('service_id'));
        $employees = $this->labels->employeeLabels($ids('employee_id'));
        $customers = $this->labels->customerLabels($ids('customer_id'));

        return array_map(static function (array $row) use ($services, $employees, $customers, $scope): array {
            $seen = $scope->allowsReservation((int) $row['employee_id'], $row['location_id'] === null ? null : (int) $row['location_id']);
            $name = trim((string) $row['customer_name']);
            $name = $name !== '' ? CustomerEraseService::shownName($name) : trim($customers[(int) $row['customer_id']] ?? '');

            return [
                'booking_id' => $seen ? (int) $row['booking_id'] : null,
                'start_gmt'  => str_replace(' ', 'T', (string) $row['start_gmt']) . 'Z',
                'service'    => $services[(int) $row['service_id']] ?? '',
                'employee'   => $employees[(int) $row['employee_id']] ?? '',
                'customer'   => $seen ? ($name !== '' ? $name : __('Guest', 'minpin')) : null,
            ];
        }, $rows);
    }
}
