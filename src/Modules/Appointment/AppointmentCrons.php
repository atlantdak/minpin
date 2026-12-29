<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment;

use MinPin\Core\ActivityLog\ActivityLogger;
use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Core\Contracts\EventDispatcherInterface;
use MinPin\Core\Customers\Customer;
use MinPin\Modules\Appointment\CustomerAccount\CustomerAccountCreator;
use MinPin\Modules\Appointment\CustomerAccount\CustomerAccountCron;
use MinPin\Modules\Appointment\CustomerAccount\WpCustomerAccounts;
use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Reminders\ReminderRunner;
use MinPin\Modules\Appointment\Reminders\TimedEmail;
use MinPin\Modules\Appointment\Reminders\TimedEmails;
use MinPin\Modules\Appointment\Reminders\VisitReminders;
use MinPin\Modules\Appointment\Repositories\BookingRepository;
use MinPin\Modules\Appointment\Repositories\ReservationRepository;
use MinPin\WordPress\Brand\Brand;
use MinPin\WordPress\Emails\Email;
use MinPin\WordPress\Emails\EmailCatalog;
use MinPin\WordPress\Emails\NewAccount;
use MinPin\WordPress\Emails\NotificationSender;

/** The WP-Cron jobs of bookings: emails before and after visits, and accounts of new customers. */
final class AppointmentCrons
{
    /** WP-Cron job of the emails before and after visits; while all are switched off it is not scheduled. */
    public const HOOK = 'minpin_send_reminders_cron';

    private const INTERVAL = 'minpin_every_5_minutes';

    /** @param \Closure(int): string $employeeAddress '' when there is none */
    public function __construct(
        private readonly DataStoreInterface $dataStore,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly ActivityLogger $activityLogger,
        private readonly SettingsAdapter $settings,
        private readonly NotificationSender $emails,
        private readonly \Closure $employeeAddress,
    ) {
    }

    public function register(): void
    {
        add_filter('cron_schedules', static function (mixed $schedules): array {
            return (is_array($schedules) ? $schedules : []) + [
                self::INTERVAL => ['interval' => 300, 'display' => Brand::name() . ': every 5 minutes'],
            ];
        });
        TimedEmails::register();
        add_action('init', $this->scheduleReminders(...));
        add_action(self::HOOK, function (): void {
            $this->reminderRunner()->run();
        });
        add_action(CustomerAccountCron::HOOK, function (mixed $bookingId): void {
            $this->accountCreator()->create((int) $bookingId);
        });
    }

    /** On deactivation. */
    public static function unschedule(): void
    {
        wp_unschedule_hook(self::HOOK);
        wp_unschedule_hook(CustomerAccountCron::HOOK);
    }

    private function scheduleReminders(): void
    {
        $isScheduled = wp_next_scheduled(self::HOOK) !== false;
        if ($isScheduled && !TimedEmails::isAnyOn()) {
            wp_unschedule_hook(self::HOOK);
        } elseif (!$isScheduled && TimedEmails::isAnyOn()) {
            wp_schedule_event(time(), self::INTERVAL, self::HOOK);
        }
    }

    private function reminderRunner(): ReminderRunner
    {
        return new ReminderRunner(
            reminders: new VisitReminders($this->dataStore),
            emails: (new TimedEmails($this->emails))->on(...),
            send: $this->sendTimed(...),
            now: static fn (): \DateTimeImmutable => new \DateTimeImmutable('now'),
        );
    }

    private function sendTimed(TimedEmail $email, int $bookingId, int $reservationId): ?bool
    {
        $definition = (new EmailCatalog())->get($email->key);
        $booking    = $this->booking($bookingId);
        $visits     = $booking === null ? [] : $email->about($booking->getReservations(), $reservationId);
        if ($definition === null || $booking === null || $visits === []) {
            return null;
        }

        return $this->emails->send($email->isPerEmployee()
            ? Email::toEmployee($definition, $booking, $visits, ($this->employeeAddress)($visits[0]->getEmployeeId()))
            : Email::aboutVisits($definition, $booking, $visits));
    }

    private function accountCreator(): CustomerAccountCreator
    {
        return new CustomerAccountCreator(
            $this->settings,
            $this->dataStore,
            new WpCustomerAccounts(),
            $this->activityLogger,
            $this->sendAccountEmail(...),
        );
    }

    private function sendAccountEmail(int $bookingId, Customer $customer, int $userId, string $setupUrl): void
    {
        $booking    = $this->booking($bookingId);
        $definition = (new EmailCatalog())->get(EmailCatalog::ACCOUNT);
        $user       = get_userdata($userId);
        if ($booking === null || $definition === null || $user === false) {
            return;
        }
        $this->emails->send(Email::aboutAccount($definition, $booking, new NewAccount(
            name: $customer->getDisplayName(),
            email: (string) $user->user_email,
            phone: (string) ($customer->getPhone() ?: $customer->getPhoneE164()),
            setupUrl: $setupUrl,
        )));
    }

    /** Unscoped: WP-Cron works for the site, not for a person. */
    private function booking(int $id): ?Booking
    {
        $currency = $this->settings->getCurrency();

        return (new BookingRepository(
            $this->dataStore,
            $this->eventDispatcher,
            new ReservationRepository($this->dataStore, $this->eventDispatcher, $currency),
            $currency,
        ))->findByIdFresh($id);
    }
}
