<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Reminders;

use MinPin\WordPress\Emails\CustomNotification;
use MinPin\WordPress\Emails\CustomNotifications;
use MinPin\WordPress\Emails\EmailCatalog;
use MinPin\WordPress\Emails\EmailOptions;
use MinPin\WordPress\Emails\NotificationSender;

/** The notifications before and after visits as the owner has set them. */
final class TimedEmails
{
    public function __construct(private readonly NotificationSender $emails)
    {
    }

    /** Remembers when each of them was switched on: a visit whose moment has passed by then gets nothing. */
    public static function register(): void
    {
        // Every own one, or it would write about the past when its event becomes a time.
        $own = array_map(static fn (CustomNotification $one): string => $one->key(), (new CustomNotifications())->all());
        foreach ([...EmailCatalog::TIMED, ...$own] as $key) {
            $option = EmailOptions::name($key . '_email', 'enable');
            $since  = static fn () => update_option(EmailOptions::name($key . '_email', 'since'), time());
            add_action("add_option_{$option}", static function (mixed $name, mixed $value) use ($since): void {
                if ($value) {
                    $since();
                }
            }, 10, 2);
            add_action("update_option_{$option}", static function (mixed $old, mixed $value) use ($since): void {
                if ($value && !$old) {
                    $since();
                }
            }, 10, 2);
        }
    }

    public static function isAnyOn(): bool
    {
        $own = array_filter((new CustomNotifications())->all(), static fn (CustomNotification $one): bool => $one->timed() !== null);
        foreach ([...EmailCatalog::TIMED, ...array_map(static fn (CustomNotification $one): string => $one->key(), $own)] as $key) {
            if (get_option(EmailOptions::name($key . '_email', 'enable'), false)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<TimedEmail> those switched on */
    public function on(): array
    {
        if (!self::isAnyOn() || apply_filters('minpin_prevent_emails', false)) {
            return [];
        }
        $out = [];
        foreach ((new EmailCatalog())->all() as $email) {
            if ($email->timed === null || !$this->emails->isOn($email)) {
                continue;
            }
            $sendAt = (string) get_option(EmailOptions::name($email->optionName, 'send_at'), '');
            $since  = (int) get_option(EmailOptions::name($email->optionName, 'since'), 0);
            $out[]  = new TimedEmail(
                $email->key,
                new ReminderTiming(
                    (int) get_option(EmailOptions::name($email->optionName, 'lead_hours'), $email->hours),
                    wp_timezone(),
                    preg_match('/^\d\d:\d\d$/', $sendAt) === 1 ? $sendAt : null,
                    $email->timed === 'after',
                ),
                $since > 0 ? new \DateTimeImmutable('@' . $since) : null,
                $email->custom,
            );
        }

        return $out;
    }
}
