<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Payments;

use MinPin\Core\Contracts\CapturesOnServer;
use MinPin\Core\Database\TransactionRunner;
use MinPin\Core\Enums\PaymentStatus;
use MinPin\Core\Log;
use MinPin\Core\Payments\GatewayRegistry;
use MinPin\Core\Payments\GatewayRejectedException;
use MinPin\Core\Payments\Payment;
use MinPin\Core\Payments\PaymentEvent;
use MinPin\Core\Payments\PaymentNotApprovedException;
use MinPin\Core\Payments\PaymentRepository;
use MinPin\Core\Payments\PaymentService;
use MinPin\Modules\Appointment\Repositories\BookingRepository;

/**
 * Takes the money the customer approved, for gateways where the server captures.
 *
 * Read at the gateway → claim (pending → processing) under the locks of the booking and its
 * payments → capture outside the locks → PaymentService::recordEvent(), the way a webhook goes.
 * Safe to repeat and to run in parallel with itself, the webhook and the cron. An unknown outcome
 * leaves the payment processing; the next run reads at the gateway what happened.
 */
class ApprovedPaymentCapture
{
    /**
     * A booking keeps its time for an attempt BookingPayability::FRESH_ATTEMPT_SECONDS long. A
     * capture started later could take money for a time already given away; it also has to finish.
     */
    private const CAPTURE_WITHIN = BookingPayability::FRESH_ATTEMPT_SECONDS - 120;

    /** After three hours only the webhook decides, for example about a payment under review. */
    private const RESUME_WITHIN = 3 * 3600;
    private const BATCH         = 20;

    public function __construct(
        private readonly TransactionRunner $tx,
        private readonly BookingRepository $bookings,
        private readonly PaymentRepository $payments,
        private readonly BookingPayability $payability,
        private readonly GatewayRegistry $gateways,
        private readonly PaymentService $service,
        private readonly BookingPaymentConfirmation $confirmation,
    ) {
    }

    public function run(Payment $payment, string $bookingUid): CaptureOutcome
    {
        $gateway = $this->gateways->get($payment->getGateway());
        if (!$gateway instanceof CapturesOnServer) {
            return CaptureOutcome::Unavailable;
        }
        if ($payment->getStatus() === PaymentStatus::Completed) {
            // Perhaps the first answer was lost before the booking was confirmed.
            $this->confirmation->confirmIfPaid($payment->getModuleBookingId(), $payment->getId());
            return CaptureOutcome::Completed;
        }
        if (!in_array($payment->getStatus(), [PaymentStatus::Pending, PaymentStatus::Processing], true)) {
            return CaptureOutcome::Failed;
        }

        try {
            $event = $gateway->checkApproved($payment, $bookingUid);
        } catch (PaymentNotApprovedException) {
            return CaptureOutcome::NotApproved;
        } catch (GatewayRejectedException $e) {
            return $this->failed($payment, $e);
        } catch (\Throwable $e) {
            self::note($payment, $e);
            return $payment->getStatus() === PaymentStatus::Processing ? CaptureOutcome::Processing : CaptureOutcome::Unavailable;
        }
        if ($event !== null) {
            return $this->record($event, $payment);
        }

        $refused = $this->tx->run(fn (): ?CaptureOutcome => $this->claim($payment));
        if ($refused !== null) {
            return $refused;
        }

        try {
            $event = $gateway->capture($payment, $bookingUid);
        } catch (GatewayRejectedException $e) {
            return $this->failed($payment, $e);
        } catch (\Throwable $e) {
            self::note($payment, $e);
            return CaptureOutcome::Processing;
        }

        return $this->record($event, $payment);
    }

    /** Payments whose answer and webhook were both lost. Runs from WP-Cron. */
    public function resumeAll(): void
    {
        foreach ($this->gateways->getAll() as $id => $gateway) {
            if (!$gateway instanceof CapturesOnServer) {
                continue;
            }
            foreach ($this->payments->findAll([
                'gateway' => $id, 'module_type' => 'appointment', 'status' => PaymentStatus::Processing->value,
                'orderby' => 'id DESC', 'limit' => self::BATCH,
            ]) as $payment) {
                $booking = $this->bookings->findById($payment->getModuleBookingId());
                if ($booking === null || (BookingPayability::ageSeconds($payment) ?? PHP_INT_MAX) > self::RESUME_WITHIN) {
                    continue;
                }
                try {
                    $this->run($payment, $booking->getUid());
                } catch (\Throwable $e) {
                    self::note($payment, $e); // one stuck payment must not keep the others
                }
            }
        }
    }

    /** Under the locks of spec D17. Null: go on and capture. */
    private function claim(Payment $payment): ?CaptureOutcome
    {
        $bookingId = $payment->getModuleBookingId();
        $booking   = $this->bookings->lockById($bookingId);
        $all       = $this->payments->lockByBooking('appointment', $bookingId);
        $stored    = $all[(int) $payment->getId()] ?? null;
        if ($booking === null || $stored === null) {
            return CaptureOutcome::NotPayable;
        }
        if ($stored->getStatus() === PaymentStatus::Completed) {
            return CaptureOutcome::Completed; // the webhook was faster
        }
        if (!in_array($stored->getStatus(), [PaymentStatus::Pending, PaymentStatus::Processing], true)) {
            return CaptureOutcome::Failed;
        }

        $age     = BookingPayability::ageSeconds($stored) ?? PHP_INT_MAX;
        $payable = $this->payability->payableAmount($booking)?->equals($stored->getAmount()) === true
            || $this->payability->payableAmount($booking, inFull: true)?->equals($stored->getAmount()) === true;
        if (!$payable || $age >= self::CAPTURE_WITHIN) {
            // Not captured until now, so it never will be. A capture that has just been sent may
            // still be on its way; such a payment is closed by a later run.
            if ($stored->getStatus() === PaymentStatus::Pending || $age >= BookingPayability::FRESH_ATTEMPT_SECONDS) {
                $stored->transitionTo(PaymentStatus::Failed);
                $this->payments->save($stored);
            }
            return CaptureOutcome::NotPayable;
        }

        unset($all[(int) $stored->getId()]);
        $others = array_filter($all, static fn (Payment $other): bool => $other->getStatus() === PaymentStatus::Processing);
        if (BookingPayability::freshAttemptSeconds($others) > 0) {
            return CaptureOutcome::Busy;
        }

        if ($stored->getStatus() === PaymentStatus::Pending) {
            $stored->transitionTo(PaymentStatus::Processing);
            $this->payments->save($stored);
        }

        return null;
    }

    private function record(PaymentEvent $event, Payment $payment): CaptureOutcome
    {
        try {
            $this->service->recordEvent($event);
        } catch (\Throwable $e) {
            self::note($payment, $e); // the money moved; the webhook or the next run records it
        }

        return match ($this->stored($payment)?->getStatus()) {
            PaymentStatus::Completed => CaptureOutcome::Completed,
            PaymentStatus::Failed, PaymentStatus::Cancelled => CaptureOutcome::Failed,
            default => CaptureOutcome::Processing,
        };
    }

    /** A webhook that got there first wins. */
    private function failed(Payment $payment, GatewayRejectedException $reason): CaptureOutcome
    {
        self::note($payment, $reason);

        return $this->tx->run(function () use ($payment): CaptureOutcome {
            $this->bookings->lockById($payment->getModuleBookingId());
            $stored = $this->payments->lockByBooking('appointment', $payment->getModuleBookingId())[(int) $payment->getId()] ?? null;
            if ($stored?->getStatus() === PaymentStatus::Completed) {
                return CaptureOutcome::Completed;
            }
            if ($stored !== null && $stored->getStatus()->canTransitionTo(PaymentStatus::Failed)) {
                $stored->transitionTo(PaymentStatus::Failed);
                $this->payments->save($stored);
            }

            return CaptureOutcome::Failed;
        });
    }

    private function stored(Payment $payment): ?Payment
    {
        return $this->payments->findByGatewayPaymentId($payment->getGateway(), (string) $payment->getGatewayPaymentId());
    }

    private static function note(Payment $payment, \Throwable $e): void
    {
        Log::error(sprintf('MinPin: capture of payment %d: %s', (int) $payment->getId(), $e->getMessage()));
    }
}
