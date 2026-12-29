<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Payments;

use MinPin\Core\ActivityLog\ActivityLogger;
use MinPin\Core\ActivityLog\ActivityNote;
use MinPin\Core\Contracts\HoldsMoney;
use MinPin\Core\Database\TransactionRunner;
use MinPin\Core\Enums\PaymentStatus;
use MinPin\Core\Log;
use MinPin\Core\Payments\GatewayRegistry;
use MinPin\Core\Payments\GatewayRejectedException;
use MinPin\Core\Payments\Payment;
use MinPin\Core\Payments\PaymentEvent;
use MinPin\Core\Payments\PaymentRepository;
use MinPin\Core\Payments\PaymentService;
use MinPin\Core\ValueObjects\Money;
use MinPin\Modules\Appointment\Repositories\BookingRepository;
use MinPin\WordPress\Rest\ErrorFactory;
use WP_Error;

/**
 * Money held on a customer's card (HoldsMoney): staff takes it, in full or in part, or gives it back.
 *
 * What staff asked for is noted on the payment, under the locks of spec D17, before the gateway is
 * called: two people cannot take and release the same hold at once. The status changes only by a
 * verified event, as with every other payment.
 */
class HeldPayments
{
    /** Staff is warned once, this long before a hold ends by itself. */
    public const WARN_SECONDS = 2 * 86400;

    /** A request without an answer keeps another one away this long. */
    private const ANSWER_SECONDS = 900;

    private const REQUEST = 'hold_request';
    private const WARNED  = 'hold_warned';

    /** @param \Closure(Payment, string): mixed $warn sends the warning; gets the end of the hold, UTC */
    public function __construct(
        private readonly TransactionRunner $tx,
        private readonly BookingRepository $bookings,
        private readonly PaymentRepository $payments,
        private readonly GatewayRegistry $gateways,
        private readonly PaymentService $service,
        private readonly ActivityLogger $log,
        private readonly \Closure $warn,
    ) {
    }

    /** @param string $amount decimal string, at most what is held */
    public function capture(int $paymentId, string $amount): Payment|WP_Error
    {
        if (preg_match('/^\d{1,8}(\.\d{1,2})?$/D', $amount) !== 1 || bccomp($amount, '0', 2) <= 0) {
            return ErrorFactory::custom('minpin_invalid_payment_amount', __('Enter an amount greater than zero.', 'minpin'), 400);
        }
        $amount = bcadd($amount, '0', 2);

        return $this->settle($paymentId, "capture:{$amount}", static fn (HoldsMoney $gateway, Payment $payment): ?PaymentEvent
            => $gateway->captureHeld($payment, Money::from($amount, $payment->getAmount()->getCurrency())), $amount);
    }

    public function release(int $paymentId): Payment|WP_Error
    {
        return $this->settle($paymentId, 'release', static fn (HoldsMoney $gateway, Payment $payment): ?PaymentEvent => $gateway->releaseHeld($payment));
    }

    /** Whether staff has asked to take or release the hold and the gateway has not finished. */
    public static function isWaiting(Payment $payment): bool
    {
        return $payment->getStatus() === PaymentStatus::Authorized && self::request($payment) !== null;
    }

    /** Warns about holds that end soon. Runs from WP-Cron. */
    public function warn(): void
    {
        foreach ($this->payments->findAll(['module_type' => 'appointment', 'status' => PaymentStatus::Authorized->value, 'limit' => 200]) as $payment) {
            $until = $payment->getHeldUntilGmt();
            if ($until === null || strtotime($until . ' UTC') - time() > self::WARN_SECONDS || $payment->getGatewayNote(self::WARNED) !== null) {
                continue;
            }
            try {
                $fresh = $this->tx->run(function () use ($payment): ?Payment {
                    $fresh = $this->lock($payment);
                    if ($fresh?->getStatus() !== PaymentStatus::Authorized || $fresh->getGatewayNote(self::WARNED) !== null) {
                        return null;
                    }
                    $fresh->addGatewayNotes([self::WARNED => gmdate('Y-m-d H:i:s')]);
                    $this->payments->save($fresh);
                    $this->tell($fresh, 'payment_hold_ending');

                    return $fresh;
                });
                if ($fresh !== null) {
                    ($this->warn)($fresh, $until);
                }
            } catch (\Throwable $e) {
                Log::error(sprintf('MinPin: could not warn about the hold of payment %d: %s', (int) $payment->getId(), $e->getMessage()));
            }
        }
    }

    /** A hold is over: whoever ended it, the history of the booking says so. */
    public function ended(Payment $payment, PaymentEvent $event): void
    {
        if ($event->getStatusFrom() === PaymentStatus::Authorized->value && $payment->getStatus() !== PaymentStatus::Authorized) {
            $this->tell($payment, $payment->getStatus() === PaymentStatus::Completed ? 'payment_hold_captured' : 'payment_hold_released');
        }
    }

    /** @param \Closure(HoldsMoney, Payment): ?PaymentEvent $call */
    private function settle(int $paymentId, string $request, \Closure $call, ?string $amount = null): Payment|WP_Error
    {
        $known   = $this->payments->findById($paymentId);
        $gateway = $known !== null ? $this->gateways->get($known->getGateway()) : null;
        if ($known === null || $known->getModuleType() !== 'appointment') {
            return ErrorFactory::custom('minpin_payment_not_found', __('Payment not found.', 'minpin'), 404);
        }
        if (!$gateway instanceof HoldsMoney) {
            return ErrorFactory::custom('minpin_payment_not_held', __('The payment method of this hold is not available. Turn its add-on on again.', 'minpin'), 409);
        }

        $payment = $this->tx->runUnlessError(function () use ($known, $request, $amount): Payment|WP_Error {
            $payment = $this->lock($known);
            if ($payment?->getStatus() !== PaymentStatus::Authorized) {
                return ErrorFactory::custom('minpin_payment_not_held', __('The money is no longer on hold. Refresh the page.', 'minpin'), 409);
            }
            if ($amount !== null && bccomp($amount, $payment->getAmount()->getAmount(), 2) > 0) {
                return ErrorFactory::custom('minpin_payment_exceeds_hold', __('The amount is more than is held.', 'minpin'), 422, ['held' => $payment->getAmount()->getAmount()]);
            }
            $waiting = self::request($payment);
            if ($waiting !== null && $waiting !== $request) {
                return ErrorFactory::custom('minpin_payment_in_progress', __('The bank is still working on the previous request for this money. Try again in 15 minutes.', 'minpin'), 409);
            }
            $payment->addGatewayNotes([self::REQUEST => $request . '|' . time()]);
            $this->payments->save($payment);

            return $payment;
        });
        if ($payment instanceof WP_Error) {
            return $payment;
        }

        try {
            $event = $call($gateway, $payment);
        } catch (GatewayRejectedException $e) {
            Log::error(sprintf('MinPin: the hold of payment %d was not changed: %s', $paymentId, $e->getMessage()));
            $this->forgetRequest($payment);

            return ErrorFactory::custom(
                'minpin_hold_refused',
                $e->forCustomer !== '' ? $e->forCustomer : __('The bank refused. The money is still on hold.', 'minpin'),
                502,
            );
        } catch (\Throwable $e) {
            Log::error(sprintf('MinPin: no answer about the hold of payment %d: %s', $paymentId, $e->getMessage()));

            return ErrorFactory::custom('minpin_hold_unknown', __('The bank did not answer. Check this payment again in a few minutes before you repeat.', 'minpin'), 502, ['outcome_unknown' => true]);
        }
        if ($event !== null) {
            $event->setPaymentId($paymentId);
            $this->service->recordEvent($event);
        }

        return $this->tx->run(fn (): Payment => $this->lock($payment) ?? $payment);
    }

    private function forgetRequest(Payment $payment): void
    {
        $this->tx->run(function () use ($payment): void {
            $fresh = $this->lock($payment);
            if ($fresh !== null) {
                $fresh->addGatewayNotes([self::REQUEST => '']);
                $this->payments->save($fresh);
            }
        });
    }

    private static function request(Payment $payment): ?string
    {
        [$request, $time] = explode('|', (string) $payment->getGatewayNote(self::REQUEST)) + ['', '0'];

        return $request !== '' && time() - (int) $time < self::ANSWER_SECONDS ? $request : null;
    }

    private function lock(Payment $payment): ?Payment
    {
        $this->bookings->lockById($payment->getModuleBookingId());

        return $this->payments->lockByBooking('appointment', $payment->getModuleBookingId())[(int) $payment->getId()] ?? null;
    }

    private function tell(Payment $payment, string $code): void
    {
        $this->log->log('booking', $payment->getModuleBookingId(), $code, new ActivityNote($code, [
            'payment' => (int) $payment->getId(),
            'amount'  => $payment->getAmount()->format(),
            'held'    => Money::from($payment->getGatewayNote('held_amount') ?? '0', $payment->getAmount()->getCurrency())->format(),
            'ends'    => (string) $payment->getHeldUntilGmt(),
        ]), moduleType: 'appointment');
    }
}
