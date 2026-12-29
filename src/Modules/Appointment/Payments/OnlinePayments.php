<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Payments;

use MinPin\Core\Payments\GatewayRegistry;
use MinPin\Core\Payments\PaymentAggregationService;
use MinPin\Core\Payments\PublicGatewayPolicy;
use MinPin\Core\Payments\RefundRepository;
use MinPin\Core\Payments\RefundRepositoryRefundSource;
use MinPin\Modules\Appointment\Payments\Methods\PaymentMethods;
use MinPin\Modules\Appointment\Repositories\BookingRepository;
use MinPin\Modules\Appointment\Repositories\CouponRepository;
use MinPin\Modules\Appointment\Repositories\ReservationRepository;
use MinPin\Modules\Appointment\SettingsAdapter;
use MinPin\Plugin;
use MinPin\WordPress\Emails\HoldEndingEmail;

/**
 * Builds the services of online payments and hooks them into WordPress.
 *
 * Its booking repository is unscoped on purpose: webhooks and the cron act for the site, not for
 * the current user, and the public routes check a signed token.
 */
final class OnlinePayments
{
    private ?BookingRepository $bookings = null;
    private ?PaymentAggregationService $aggregation = null;

    public function __construct(
        private readonly Plugin $plugin,
        private readonly SettingsAdapter $settings,
    ) {
    }

    public function register(): void
    {
        add_action('minpin_register_gateways', function (GatewayRegistry $gateways): void {
            foreach (PaymentMethods::core() as $method) {
                $gateways->register($method->gateway($this->plugin), $method);
            }
        }, 5); // before add-ons: the booking form offers the first gateway first

        // After the COMMIT of the webhook; opens its own transaction.
        $this->plugin->eventDispatcher()->listen('payment.captured', function (object $event): void {
            $payment = $event->payment;
            if ($payment->getModuleType() === 'appointment') {
                $this->confirmation()->confirmIfPaid($payment->getModuleBookingId(), $payment->getId());
            }
        });

        $this->plugin->eventDispatcher()->listen('payment.authorized', function (object $event): void {
            $payment = $event->payment;
            if ($payment->getModuleType() === 'appointment') {
                $this->confirmation()->confirmIfPaid($payment->getModuleBookingId(), $payment->getId());
            }
        });
        foreach (['payment.captured', 'payment.voided', 'payment.failed'] as $name) {
            $this->plugin->eventDispatcher()->listen($name, function (object $event): void {
                if ($event->payment->getModuleType() === 'appointment') {
                    $this->held()->ended($event->payment, $event->event);
                }
            });
        }

        add_filter('cron_schedules', static fn (array $schedules): array => $schedules + [
            UnpaidBookingExpiry::INTERVAL => ['interval' => 300, 'display' => 'Every 5 minutes.'],
        ]);
        // First, so that a payment whose answer was lost confirms its booking before it expires.
        add_action(UnpaidBookingExpiry::HOOK, fn () => $this->capture()->resumeAll(), 5);
        add_action(UnpaidBookingExpiry::HOOK, fn () => $this->expiry()->run());
        add_action(UnpaidBookingExpiry::HOOK, fn () => $this->held()->warn(), 20);
        // After the gateways have registered (init, 15). Stays scheduled when the last gateway is
        // switched off: bookings made before that still have to be settled.
        add_action('init', function (): void {
            if ($this->publicGateways()->hasAny() && wp_next_scheduled(UnpaidBookingExpiry::HOOK) === false) {
                wp_schedule_event(time(), UnpaidBookingExpiry::INTERVAL, UnpaidBookingExpiry::HOOK);
            }
        }, 20);
    }

    /** Plugin deactivation: WordPress would keep calling a hook nobody answers. */
    public static function unschedule(): void
    {
        wp_clear_scheduled_hook(UnpaidBookingExpiry::HOOK);
    }

    public function confirmation(): BookingPaymentConfirmation
    {
        return new BookingPaymentConfirmation(
            $this->plugin->transactionRunner(),
            $this->bookings(),
            $this->plugin->paymentRepository(),
            $this->aggregation(),
            new CouponRepository($this->plugin->dataStore(), $this->plugin->transactionRunner()),
            $this->plugin->eventDispatcher(),
            $this->plugin->activityLogger(),
        );
    }

    public function capture(): ApprovedPaymentCapture
    {
        return new ApprovedPaymentCapture(
            $this->plugin->transactionRunner(),
            $this->bookings(),
            $this->plugin->paymentRepository(),
            $this->payability(),
            $this->plugin->gateways(),
            $this->plugin->payments(),
            $this->confirmation(),
        );
    }

    public function expiry(): UnpaidBookingExpiry
    {
        return new UnpaidBookingExpiry(
            $this->plugin->transactionRunner(),
            $this->bookings(),
            $this->plugin->paymentRepository(),
            $this->aggregation(),
            $this->confirmation(),
            $this->plugin->eventDispatcher(),
            $this->plugin->activityLogger(),
            $this->plugin->gateways(),
        );
    }

    public function manual(): ManualPayments
    {
        return new ManualPayments(
            $this->plugin->transactionRunner(),
            $this->bookings(),
            $this->plugin->paymentRepository(),
            new RefundRepository($this->plugin->dataStore()),
            $this->aggregation(),
            $this->plugin->eventDispatcher(),
            $this->plugin->activityLogger(),
        );
    }

    public function held(): HeldPayments
    {
        return new HeldPayments(
            $this->plugin->transactionRunner(),
            $this->bookings(),
            $this->plugin->paymentRepository(),
            $this->plugin->gateways(),
            $this->plugin->payments(),
            $this->plugin->activityLogger(),
            HoldEndingEmail::send(...),
        );
    }

    public function publicGateways(): PublicGatewayPolicy
    {
        return new PublicGatewayPolicy($this->plugin->gateways(), $this->settings->getCurrency());
    }

    public function payability(): BookingPayability
    {
        return new BookingPayability($this->aggregation());
    }

    private function aggregation(): PaymentAggregationService
    {
        return $this->aggregation ??= new PaymentAggregationService(
            $this->plugin->paymentRepository(),
            new RefundRepositoryRefundSource(new RefundRepository($this->plugin->dataStore())),
            $this->bookings(),
        );
    }

    /** Unscoped: see the class description. */
    public function bookings(): BookingRepository
    {
        if ($this->bookings === null) {
            $currency       = $this->settings->getCurrency();
            $store          = $this->plugin->dataStore();
            $events         = $this->plugin->eventDispatcher();
            $this->bookings = new BookingRepository(
                $store,
                $events,
                new ReservationRepository($store, $events, $currency),
                $currency,
            );
        }

        return $this->bookings;
    }
}
