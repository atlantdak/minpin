<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\GoogleCalendar;

use MinPin\Core\Customers\CustomerEraseService;
use MinPin\WordPress\Brand\Brand;

/** What Google gets about a visit: the least by default, more only if the owner turns it on. */
final class EventText
{
    /** The three options hold 1 or 0. */
    public const NAME_OPTION  = 'minpin_google_calendar_name';
    public const PHONE_OPTION = 'minpin_google_calendar_phone';
    public const EMAIL_OPTION = 'minpin_google_calendar_email';

    /**
     * @param array<string, mixed> $event a row of CalendarEvents::withVisits()
     * @param bool $shared the calendar has visits of several employees
     * @return array<string, mixed>|null the event in Google; null: there must be none
     */
    public static function of(array $event, bool $shared): ?array
    {
        if ($event['visits'] === []) {
            return null;
        }
        $people = array_sum(array_map(static fn (array $visit): int => max(1, (int) $visit['capacity']), $event['visits']));
        $title  = self::plain((string) $event['service_title']) ?: __('Appointment', 'minpin');
        $names  = array_filter(array_map(self::name(...), $event['visits']));
        if (count($event['visits']) === 1 && $names !== []) {
            $title .= ' – ' . reset($names);
        }
        if ($people > 1) {
            $title .= " ({$people})";
        }
        if ($shared && (string) $event['employee_name'] !== '') {
            $title .= ' · ' . self::plain((string) $event['employee_name']);
        }

        return [
            // Also brings back an event deleted in Google.
            'status'      => 'confirmed',
            'summary'     => mb_substr($title, 0, 250),
            'description' => implode("\n", [
                ...array_map(self::line(...), $event['visits']),
                '',
                sprintf(/* translators: %s: name of the product. */ __('Kept by %s. Change the visit there: changes made here are not sent back.', 'minpin'), Brand::name()),
            ]),
            'location'    => self::plain((string) $event['location_name']),
            'start'       => ['dateTime' => self::moment((string) $event['start_utc'])],
            'end'         => ['dateTime' => self::moment((string) $event['end_utc'])],
        ];
    }

    /** @param array<string, mixed> $visit */
    private static function line(array $visit): string
    {
        $people = (int) $visit['capacity'];

        return implode(', ', array_filter([
            /* translators: %d: number of a booking. */
            trim(sprintf(__('Booking #%d', 'minpin'), (int) $visit['booking_id']) . ' ' . self::name($visit)),
            /* translators: %d: how many people come. */
            $people > 1 ? sprintf(_n('%d person', '%d people', $people, 'minpin'), $people) : '',
            get_option(self::PHONE_OPTION, 0) ? self::plain((string) $visit['customer_phone']) : '',
            get_option(self::EMAIL_OPTION, 0) ? self::plain((string) $visit['customer_email']) : '',
        ]));
    }

    /** @param array<string, mixed> $visit */
    private static function name(array $visit): string
    {
        $name = (string) $visit['customer_name'];

        return get_option(self::NAME_OPTION, 1) && $name !== CustomerEraseService::ERASED_BOOKING_CONTACTS['customer_name'] ? self::plain($name) : '';
    }

    /** Google shows HTML in descriptions, and customers type their names themselves. */
    private static function plain(string $text): string
    {
        return trim((string) preg_replace('/[<>\s]+/u', ' ', $text));
    }

    private static function moment(string $utc): string
    {
        return str_replace(' ', 'T', $utc) . 'Z';
    }
}
