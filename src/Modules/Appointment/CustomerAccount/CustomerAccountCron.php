<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\CustomerAccount;

use MinPin\Modules\Appointment\SettingsAdapter;

/**
 * Accounts are made after the booking request, by WP-Cron: neither the answer nor its time
 * tells the visitor whether the email is registered.
 */
final class CustomerAccountCron
{
    public const HOOK = 'minpin_customer_account_cron';

    /** @param (\Closure(int, string, array<int, int>): mixed)|null $scheduleOnce null → wp_schedule_single_event() */
    public function __construct(
        private readonly SettingsAdapter $settings,
        private readonly ?\Closure $scheduleOnce = null,
    ) {
    }

    /** @param bool $wasAsked the customer ticked "create an account" */
    public function schedule(int $bookingId, bool $wasAsked): void
    {
        $isDue = match ($this->settings->getCustomerAccountCreationMode()) {
            'create_automatically'       => true,
            'create_by_customer_request' => $wasAsked,
            default                      => false,
        };
        if ($isDue) {
            ($this->scheduleOnce ?? wp_schedule_single_event(...))(time(), self::HOOK, [$bookingId]);
        }
    }
}
