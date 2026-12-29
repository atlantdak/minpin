<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\CustomerPages;

use MinPin\Core\ActivityLog\ActivityLogger;
use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Core\Contracts\EventDispatcherInterface;
use MinPin\Core\Customers\CustomerRepository;
use MinPin\Core\Database\TransactionRunner;
use MinPin\Core\Payments\PaymentAggregationService;
use MinPin\Core\Payments\PaymentRepository;
use MinPin\Core\Payments\RefundRepository;
use MinPin\Core\Payments\RefundRepositoryRefundSource;
use MinPin\Modules\Appointment\CustomerAccount\CustomerBookings;
use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Entities\Cancellation;
use MinPin\Modules\Appointment\Entities\Employee;
use MinPin\Modules\Appointment\Entities\Location;
use MinPin\Modules\Appointment\Entities\Service;
use MinPin\Modules\Appointment\Enums\CancelReason;
use MinPin\Modules\Appointment\Repositories\BookingRepository;
use MinPin\Modules\Appointment\Repositories\ReservationRepository;
use MinPin\Modules\Appointment\SettingsAdapter;
use MinPin\WordPress\Admin\SiteTimezone;

/** Pages for customers: the links of the emails, the shortcodes and the account. */
final class CustomerPages
{
    private ?ReservationRepository $reservations = null;
    private ?BookingRepository $bookings = null;
    private ?BookingView $view = null;
    private readonly LinkedBooking $linked;
    private readonly CancelPolicy $policy;
    private readonly AccountAddresses $addresses;

    /**
     * @param \Closure(): TransactionRunner $transactions
     * @param \Closure(): PaymentRepository $payments
     * @param \Closure(int): ?Service       $findService
     * @param \Closure(int): ?Employee      $findEmployee
     * @param \Closure(int): ?Location      $findLocation
     */
    public function __construct(
        private readonly DataStoreInterface $store,
        private readonly EventDispatcherInterface $events,
        private readonly ActivityLogger $activity,
        private readonly CustomerRepository $customers,
        private readonly SettingsAdapter $settings,
        private readonly \Closure $transactions,
        private readonly \Closure $payments,
        private readonly \Closure $findService,
        private readonly \Closure $findEmployee,
        private readonly \Closure $findLocation,
    ) {
        $this->linked    = new LinkedBooking(function (int $id): ?Booking {
            $booking = $this->bookings()->findById($id);

            return $booking instanceof Booking ? $booking : null;
        });
        $this->policy    = new CancelPolicy($settings);
        $this->addresses = new AccountAddresses($settings->getCustomerAccountPageId(...));
    }

    public function register(): void
    {
        add_action('init', static function (): void {
            wp_register_style('minpin-customer-pages', plugins_url('assets/css/customer-pages.css', \MinPin\PLUGIN_FILE), [], \MinPin\VERSION);
        });
        add_action('init', (new Shortcodes($this->linked, $this->policy, $this->view(...), $this->account(...)))->register(...));
        add_action('template_redirect', $this->answerLink(...), 0);
        LinkPageVisibility::register();
        $this->addresses->register();
    }

    private function answerLink(): void
    {
        // phpcs:disable WordPress.Security.NonceVerification -- A link from an email has no nonce: DirectLink checks the token of the booking, and only a POST changes anything.
        $link = DirectLink::fromQuery(wp_unslash($_GET));
        if ($link === null) {
            return;
        }

        LinkPageRenderer::protect();
        $visit = is_scalar($_GET['visit'] ?? 0) ? absint($_GET['visit'] ?? 0) : 0;
        // phpcs:enable WordPress.Security.NonceVerification
        LinkPageRenderer::send(
            (new DirectLinks($this->linked, $this->policy, $this->cancel(...), $this->settings, $this->view()))
                ->answer($link, sanitize_key(wp_unslash($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'post' ? 'POST' : 'GET', $visit),
        );
    }

    private function cancel(int $id, string $uid): bool
    {
        // phpcs:ignore WordPress.Security.NonceVerification -- The token of the booking was checked before: DirectLinks calls this for its own customer only.
        $sent   = wp_unslash($_POST);
        $reason = CancelReason::tryFrom(is_string($sent['reason'] ?? null) ? $sent['reason'] : '');
        $note   = is_string($sent['note'] ?? null) ? $sent['note'] : '';

        return (new BookingCanceller($this->bookings(), ($this->transactions)(), $this->events, $this->activity, $this->policy))
            ->cancel($id, $uid, in_array($reason, CancelReason::forCustomer(), true) ? $reason : null, Cancellation::cleanNote($note));
    }

    private function account(): AccountContent
    {
        return new AccountContent(
            new CustomerBookings($this->customers, $this->bookings(), $this->reservations(), static fn (): \DateTimeImmutable => new \DateTimeImmutable('now')),
            $this->view(),
            $this->policy,
            $this->addresses,
        );
    }

    private function view(): BookingView
    {
        return $this->view ??= new BookingView(
            serviceName:  fn (int $id): string => $id > 0 ? (string) ($this->findService)($id)?->getTitle() : '',
            employeeName: fn (int $id): string => $id > 0 ? (string) ($this->findEmployee)($id)?->getName() : '',
            locationName: fn (int $id): string => $id > 0 ? (string) ($this->findLocation)($id)?->getName() : '',
            netPaid:      fn (int $id): float => (float) (new PaymentAggregationService(
                ($this->payments)(),
                new RefundRepositoryRefundSource(new RefundRepository($this->store)),
                $this->bookings(),
            ))->aggregate($id)->netPaid,
            siteTimezone: static fn (): \DateTimeZone => new \DateTimeZone(SiteTimezone::name()),
            locationAddress: fn (int $id): string => $id > 0 ? (string) ($this->findLocation)($id)?->getAddress() : '',
        );
    }

    /** Unscoped, unlike the repositories of the admin: each page checks whose booking it is. */
    private function bookings(): BookingRepository
    {
        return $this->bookings ??= new BookingRepository($this->store, $this->events, $this->reservations(), $this->settings->getCurrency());
    }

    private function reservations(): ReservationRepository
    {
        return $this->reservations ??= new ReservationRepository($this->store, $this->events, $this->settings->getCurrency());
    }
}
