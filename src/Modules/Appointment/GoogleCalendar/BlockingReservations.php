<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\GoogleCalendar;

use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Core\Contracts\EventDispatcherInterface;
use MinPin\Modules\Appointment\Repositories\ReservationRepository;

/**
 * What AvailabilityCalculator reads: the reservations that take time, and the busy time from Google.
 * The only place where Google joins the calculation of free time.
 */
final class BlockingReservations extends ReservationRepository
{
    public function __construct(
        DataStoreInterface $store,
        EventDispatcherInterface $events,
        string $currency,
        private readonly BusyTimes $busy,
    ) {
        parent::__construct($store, $events, $currency);
    }

    public function findAllBlocking(array $args): array
    {
        $employeeIds = array_map('intval', array_values((array) ($args['employee_id'] ?? [])));

        return [
            ...parent::findAllBlocking($args),
            ...(isset($args['from_date'], $args['to_date']) ? $this->busy->blocking($employeeIds, $args['from_date'], $args['to_date']) : []),
        ];
    }
}
