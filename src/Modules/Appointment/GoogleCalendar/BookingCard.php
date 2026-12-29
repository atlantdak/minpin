<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\GoogleCalendar;

use MinPin\Modules\Appointment\Entities\Booking;

/** What the page of a booking says about its events in Google. */
final class BookingCard
{
    public function __construct(
        private readonly CalendarEvents $events,
        private readonly CalendarController $access,
    ) {
    }

    /** @return list<array<string, mixed>> see AddonBookingActions */
    public function items(Booking $booking): array
    {
        $items = [];
        foreach ($this->events->ofBooking((int) $booking->getId()) as $event) {
            // A booking may also have visits to other employees.
            if (!$this->access->mayRetry($event)) {
                continue;
            }
            $isFailed = $event['status'] === CalendarEvents::FAILED;
            $reason   = (string) $event['error'] === '' ? '' : GoogleError::describe((string) $event['error']);
            $items[]  = [
                'label'   => implode(', ', array_filter([
                    (string) $event['service_title'],
                    CalendarStatus::moment((string) $event['start_utc']),
                    (int) $event['owner'] === CalendarAccounts::SHARED ? __('the shared calendar', 'minpin') : (string) $event['employee_name'],
                ])),
                'status'  => match (true) {
                    $event['status'] === CalendarEvents::READY => __('In the calendar.', 'minpin'),
                    $isFailed || $reason === ''                => $isFailed ? $reason : __('Being sent to the calendar.', 'minpin'),
                    /* translators: 1: the reason, a sentence, 2: a date and time. */
                    default                                    => sprintf(__('%1$s The next try: %2$s.', 'minpin'), $reason, CalendarStatus::moment((string) $event['next_try_gmt'])),
                },
                'tone'    => match (true) {
                    $event['status'] === CalendarEvents::READY => 'success',
                    $isFailed                                  => 'error',
                    $reason !== ''                             => 'warning',
                    default                                    => 'info',
                },
                'buttons' => $reason === '' ? [] : [[
                    'label' => __('Try again', 'minpin'),
                    'path'  => "/google-calendar/events/{$event['id']}/retry",
                ]],
            ];
        }

        return $items;
    }
}
