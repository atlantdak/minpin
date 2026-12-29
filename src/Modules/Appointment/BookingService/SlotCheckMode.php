<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\BookingService;

/**
 * How a booking write checks that a reservation may take its time.
 */
enum SlotCheckMode: string
{
    /** Public form: the reservation must equal a slot that getAvailableSlots() offers. */
    case OfferedSlot = 'offered_slot';

    /** Admin: fits the employee's working period and free capacity; no grid, no booking-window rules. */
    case WorkingPeriod = 'working_period';
}
