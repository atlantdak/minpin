<?php

declare(strict_types=1);

namespace MinPin\Core\Payments;

use MinPin\Core\Enums\PaymentStatus;
use MinPin\Modules\Appointment\Repositories\BookingRepository;

/**
 * Aggregates payment amounts for a booking into a single PaymentStatusAggregate.
 *
 * Decimal arithmetic uses bcmath (scale=2) — never floats.
 *
 * Status resolution logic:
 *   1. Sum all completed-payment amounts → totalPaid
 *   2. Sum all refund amounts (from refund source) → totalRefunded
 *   3. netPaid = totalPaid − totalRefunded
 *   4. Fetch booking totalPrice for paid/partial comparison
 *   5. Derive status (in precedence order):
 *      - totalPaid == 0 → unpaid
 *      - totalRefunded >= totalPaid → refunded (allows over-refund)
 *      - totalRefunded > 0 AND totalRefunded < totalPaid → partially_refunded
 *      - totalPaid >= bookingTotal → paid
 *      - otherwise → partial
 */
class PaymentAggregationService
{
    private const SCALE = 2;

    public function __construct(
        private readonly PaymentRepository $paymentRepository,
        private readonly PaymentAggregationRefundSource $refundSource,
        private readonly BookingRepository $bookingRepository,
        private readonly string $moduleType = 'appointment',
    ) {}

    /**
     * Aggregate payment status for a single booking.
     */
    public function aggregate(int $bookingId): PaymentStatusAggregate
    {
        $payments = $this->paymentRepository->findByModuleBooking($this->moduleType, $bookingId);

        $totalPaid = '0.00';
        $totalHeld = '0.00';
        foreach ($payments as $payment) {
            if ($payment->getStatus() === PaymentStatus::Completed) {
                $totalPaid = bcadd($totalPaid, $payment->getAmount()->getAmount(), self::SCALE);
            } elseif ($payment->getStatus() === PaymentStatus::Authorized) {
                $totalHeld = bcadd($totalHeld, $payment->getAmount()->getAmount(), self::SCALE);
            }
        }

        $refundAmounts = $this->refundSource->getRefundAmounts($bookingId, $this->moduleType);
        $totalRefunded = '0.00';
        foreach ($refundAmounts as $amount) {
            $totalRefunded = bcadd($totalRefunded, $amount, self::SCALE);
        }

        $netPaid = bcsub($totalPaid, $totalRefunded, self::SCALE);

        $status = $this->resolveStatus($bookingId, $totalPaid, $totalRefunded, $netPaid);

        return new PaymentStatusAggregate(
            status: $status,
            totalPaid: $totalPaid,
            totalRefunded: $totalRefunded,
            netPaid: $netPaid,
            totalHeld: $totalHeld,
        );
    }

    /**
     * Aggregate payment status for multiple bookings in a single batch query.
     *
     * Implements spec §3.5 N+1 avoidance:
     *   1. One SQL to fetch ALL payments for all booking_ids (via findByModuleBookingIds)
     *   2. One bulk call to refund source (via getBulkRefundAmounts)
     *   3. One bulk call to fetch booking totals (via findTotalsByIds) — closes N+1
     *   4. In-memory fold per booking_id (no further DB calls)
     *
     * @param int[] $bookingIds
     * @return array<int, PaymentStatusAggregate>  Keyed by booking ID.
     */
    public function aggregateMany(array $bookingIds): array
    {
        if (empty($bookingIds)) {
            return [];
        }

        // Step 1: single batch query for all payments
        $paymentsByBooking = $this->paymentRepository->findByModuleBookingIds(
            $this->moduleType,
            $bookingIds,
        );

        // Step 2: single bulk call for all refund amounts
        $refundsByBooking = $this->refundSource->getBulkRefundAmounts($bookingIds, $this->moduleType);

        // Step 3: single bulk fetch of booking totals (eliminates N+1 in resolveStatus)
        $bookingTotals = $this->bookingRepository->findTotalsByIds($bookingIds);

        // Step 4: in-memory fold per booking (zero additional DB calls)
        $result = [];
        foreach ($bookingIds as $bookingId) {
            $payments = $paymentsByBooking[$bookingId] ?? [];
            $refundAmounts = $refundsByBooking[$bookingId] ?? [];

            $totalPaid = '0.00';
            $totalHeld = '0.00';
            foreach ($payments as $payment) {
                if ($payment->getStatus() === PaymentStatus::Completed) {
                    $totalPaid = bcadd($totalPaid, $payment->getAmount()->getAmount(), self::SCALE);
                } elseif ($payment->getStatus() === PaymentStatus::Authorized) {
                    $totalHeld = bcadd($totalHeld, $payment->getAmount()->getAmount(), self::SCALE);
                }
            }

            $totalRefunded = '0.00';
            foreach ($refundAmounts as $amount) {
                $totalRefunded = bcadd($totalRefunded, $amount, self::SCALE);
            }

            $netPaid      = bcsub($totalPaid, $totalRefunded, self::SCALE);
            $bookingTotal = $bookingTotals[$bookingId] ?? null;
            $status       = $this->resolveStatusFromTotal($totalPaid, $totalRefunded, $netPaid, $bookingTotal);

            $result[$bookingId] = new PaymentStatusAggregate(
                status: $status,
                totalPaid: $totalPaid,
                totalRefunded: $totalRefunded,
                netPaid: $netPaid,
                totalHeld: $totalHeld,
            );
        }

        return $result;
    }

    /**
     * Resolve payment status for a single booking (used by aggregate()).
     *
     * Fetches the booking total via findById (single-item path — acceptable for
     * one-off lookups; aggregateMany() uses the batch path instead).
     */
    private function resolveStatus(
        int $bookingId,
        string $totalPaid,
        string $totalRefunded,
        string $netPaid,
    ): string {
        $bookingTotal = $this->getBookingTotal($bookingId);
        return $this->resolveStatusFromTotal($totalPaid, $totalRefunded, $netPaid, $bookingTotal);
    }

    /**
     * Core status resolution logic, decoupled from the booking-fetch strategy.
     *
     * Used by both the single-item path (resolveStatus → getBookingTotal → findById)
     * and the batch path (aggregateMany → findTotalsByIds pre-load).
     *
     * Precedence order:
     *   1. totalPaid == 0 → unpaid
     *   2. totalRefunded >= totalPaid → refunded (allows over-refund)
     *   3. totalRefunded > 0 AND totalRefunded < totalPaid → partially_refunded
     *   4. totalPaid >= bookingTotal → paid
     *   5. otherwise → partial (or paid when bookingTotal unavailable)
     */
    private function resolveStatusFromTotal(
        string $totalPaid,
        string $totalRefunded,
        string $netPaid,
        ?string $bookingTotal,
    ): string {
        // Nothing paid yet (includes zero-total bookings with zero refund)
        if (bccomp($totalPaid, '0.00', self::SCALE) === 0) {
            return 'unpaid';
        }

        // Fully refunded: total_refunded >= total_paid
        if (bccomp($totalRefunded, $totalPaid, self::SCALE) >= 0) {
            return 'refunded';
        }

        // Partially refunded: some refund but total_refunded < total_paid
        if (bccomp($totalRefunded, '0.00', self::SCALE) > 0) {
            return 'partially_refunded';
        }

        // No refunds issued — compare against booking total to determine paid vs partial
        if ($bookingTotal !== null && bccomp($totalPaid, $bookingTotal, self::SCALE) >= 0) {
            return 'paid';
        }

        // Paid something but not enough, or no booking total available
        return $bookingTotal !== null ? 'partial' : 'paid';
    }

    private function getBookingTotal(int $bookingId): ?string
    {
        $booking = $this->bookingRepository->findById($bookingId);
        if ($booking === null) {
            return null;
        }

        /** @var \MinPin\Modules\Appointment\Entities\Booking $booking */
        return $booking->getTotal()->getAmount();
    }
}
