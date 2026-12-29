<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\GoogleCalendar;

/**
 * When the calendars are brought in line: right after a booking changes, and every five minutes for
 * the rest. Scheduled only while a calendar is connected.
 */
final class CalendarCron
{
    public const HOOK = 'minpin_google_calendar_cron';

    /** The schedule of the reminders, see AppointmentCrons. */
    private const EVERY = 'minpin_every_5_minutes';

    /** After any of these an event may have to be added, changed or deleted. */
    private const EVENTS = [
        'minpin_booking.placed_by_user', 'minpin_booking.updated', 'minpin_booking.status_changed',
        'minpin_booking.confirmed', 'minpin_booking.cancelled', 'minpin_booking.expired', 'minpin_booking.deleted',
    ];

    private static bool $awake = false;

    /** @param \Closure(): CalendarSync $sync */
    public static function register(\Closure $sync): void
    {
        add_action(self::HOOK, static function () use ($sync): void {
            if ($sync()->run()) {
                self::soon();
            }
        });
        foreach (self::EVENTS as $event) {
            add_action($event, self::wake(...));
        }
    }

    public static function schedule(bool $isOn): void
    {
        if (!$isOn) {
            wp_unschedule_hook(self::HOOK);
        } elseif (wp_next_scheduled(self::HOOK) === false) {
            wp_schedule_event(time(), self::EVERY, self::HOOK);
        }
    }

    /** The queue starts in a request of its own: nobody waits for Google. */
    public static function wake(): void
    {
        if (self::$awake || wp_next_scheduled(self::HOOK) === false) {
            return;
        }
        self::$awake = true;
        self::soon();
        if (!defined('DISABLE_WP_CRON') || !DISABLE_WP_CRON) {
            add_action('shutdown', static fn () => spawn_cron());
        }
    }

    /** The argument tells this run from the regular one, which WordPress would take for a repeat. */
    private static function soon(): void
    {
        wp_schedule_single_event(time(), self::HOOK, ['soon']);
    }
}
