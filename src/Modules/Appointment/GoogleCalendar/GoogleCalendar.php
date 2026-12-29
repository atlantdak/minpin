<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\GoogleCalendar;

use MinPin\Core\ActivityLog\ActivityLogger;
use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Core\Contracts\EventDispatcherInterface;
use MinPin\Core\Customers\CustomerDataParticipants;
use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Rest\Bookings\AddonBookingActions;
use MinPin\Modules\Appointment\Rest\Settings\OptionStoreInterface;
use MinPin\Modules\Appointment\Rest\Settings\SettingsEnvironmentInterface;
use MinPin\Modules\Appointment\Scope\BookingScopeSource;
use MinPin\WordPress\Audit\AuditTrail;
use MinPin\WordPress\Rest\AuditPipelineStage;
use MinPin\WordPress\Rest\CapChecker;

/** Puts Google Calendar together and joins it to the plugin. */
final class GoogleCalendar
{
    private readonly CalendarAccounts $accounts;
    private readonly CalendarEvents $events;
    private readonly CalendarApi $api;
    /** One for the request: it remembers what has been asked. */
    private readonly BusyTimes $busy;

    /** @param \Closure(): BookingScopeSource $scope */
    public function __construct(
        private readonly DataStoreInterface $store,
        private readonly ActivityLogger $log,
        private readonly CapChecker $caps,
        private readonly \Closure $scope,
    ) {
        $this->accounts = new CalendarAccounts($store);
        $this->events   = new CalendarEvents($store);
        $this->api      = new CalendarApi($this->accounts);
        $this->busy     = new BusyTimes($store, $this->accounts, $this->api);
    }

    public function register(): void
    {
        CalendarCron::register($this->sync(...));
        add_action('admin_post_' . GoogleSignIn::ACTION, fn () => $this->controller()->back());
        add_action(AuditTrail::SETTINGS_CHANGED, function (mixed $group): void {
            if ($group === CalendarSettingsHandler::GROUP) {
                $this->accounts->forgetProblems();
                CalendarCron::wake();
            }
        });
        add_filter(
            GoogleClient::IN_USE_FILTER,
            fn (mixed $is, string $client, string $person): bool => $is || (new CalendarConnection($this->accounts, $this->api))->uses($client, $person),
            10,
            3,
        );
        add_filter(AddonBookingActions::FILTER, function (mixed $cards): array {
            return (is_array($cards) ? $cards : []) + ['google_calendar' => [
                'title' => __('Google Calendar', 'minpin'),
                'items' => fn (Booking $booking): array => (new BookingCard($this->events, $this->controller()))->items($booking),
            ]];
        });
        add_filter(CustomerDataParticipants::FILTER, function (mixed $participants): array {
            return (is_array($participants) ? $participants : []) + ['google_calendar' => [
                'label'  => __('Google Calendar', 'minpin'),
                // Nothing of its own: the events repeat the bookings, which are exported already.
                'export' => static fn (): array => [],
                'erase'  => function (object $customer): void {
                    $this->events->rewriteOf((int) $customer->getId());
                    CalendarCron::wake();
                },
            ]];
        });
    }

    public function activate(): void
    {
        CalendarCron::schedule($this->accounts->connected() !== []);
    }

    public function busy(): BusyTimes
    {
        return $this->busy;
    }

    /** What the calculation of free time reads instead of the reservations alone. */
    public function blockingReservations(EventDispatcherInterface $events, string $currency): BlockingReservations
    {
        return new BlockingReservations($this->store, $events, $currency, $this->busy);
    }

    public function controller(): CalendarController
    {
        return new CalendarController(
            $this->store,
            $this->accounts,
            $this->events,
            new CalendarConnection($this->accounts, $this->api),
            $this->status(),
            $this->busy,
            ($this->scope)(),
            $this->caps,
            new AuditPipelineStage($this->log),
        );
    }

    public function settings(OptionStoreInterface $options, SettingsEnvironmentInterface $env): CalendarSettingsHandler
    {
        return new CalendarSettingsHandler($options, $env, $this->status(...));
    }

    private function status(): CalendarStatus
    {
        return new CalendarStatus($this->accounts, $this->events, $this->busy);
    }

    private function sync(): CalendarSync
    {
        global $wpdb;

        return new CalendarSync(
            $this->store,
            $this->accounts,
            $this->events,
            $this->api,
            $this->busy,
            new CalendarConnection($this->accounts, $this->api),
            CalendarSync::lockName((string) $wpdb->prefix),
        );
    }
}
