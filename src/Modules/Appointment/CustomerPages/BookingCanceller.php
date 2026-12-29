<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\CustomerPages;

use MinPin\Core\ActivityLog\ActivityLogger;
use MinPin\Core\ActivityLog\ActivityNote;
use MinPin\Core\Contracts\EventDispatcherInterface;
use MinPin\Core\Database\TransactionRunner;
use MinPin\Core\Log;
use MinPin\Modules\Appointment\BookingService\BookingBefore;
use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Entities\Cancellation;
use MinPin\Modules\Appointment\Enums\BookingStatus;
use MinPin\Modules\Appointment\Enums\CancelledBy;
use MinPin\Modules\Appointment\Enums\CancelReason;
use MinPin\Modules\Appointment\Repositories\BookingRepository;

/**
 * Cancels a booking for the customer who pressed the button.
 *
 * The booking is read again under a row lock: the page may have been open for a while, and two
 * clicks at once must send one set of emails. booking.cancelled goes out after COMMIT; its source
 * "cancel_link" tells the emails that the customer did it.
 */
final class BookingCanceller
{
    public const EVENT_SOURCE = 'cancel_link';

    public function __construct(
        private readonly BookingRepository $bookings,
        private readonly TransactionRunner $tx,
        private readonly EventDispatcherInterface $events,
        private readonly ActivityLogger $activity,
        private readonly CancelPolicy $policy,
    ) {
    }

    /** @return bool whether this call cancelled it; false also when it already was cancelled */
    public function cancel(int $id, string $uid, ?CancelReason $reason = null, string $note = ''): bool
    {
        try {
            $cancelled = $this->tx->run(fn (): ?array => $this->cancelLocked($id, $uid, new Cancellation(CancelledBy::Customer, reason: $reason, note: $note)));
        } catch (\Throwable $e) {
            Log::error('MinPin cancel link: cancelling booking ' . $id . ' failed: ' . $e->getMessage());

            return false;
        }
        if ($cancelled === null) {
            return false;
        }

        [$booking, $before] = $cancelled;
        try {
            $this->events->dispatch('booking.cancelled', (object) [
                'booking'     => $booking,
                'booking_id'  => $booking->getId(),
                'uid'         => $booking->getUid(),
                'from_status' => $before->status->value,
                'before'      => $before,
                'to_status'   => BookingStatus::Cancelled->value,
                'source'      => self::EVENT_SOURCE,
            ]);
        } catch (\Throwable $e) {
            // The booking is cancelled: a failed email is not an error page for the customer.
            Log::error('MinPin cancel link: booking.cancelled listeners failed: ' . $e->getMessage());
        }

        return true;
    }

    /** @return array{Booking, BookingBefore}|null */
    private function cancelLocked(int $id, string $uid, Cancellation $cancellation): ?array
    {
        $booking = $this->bookings->lockById($id);
        if ($booking === null || $uid === '' || !hash_equals($booking->getUid(), $uid) || !$this->policy->allows($booking)) {
            return null;
        }

        $before = BookingBefore::of($booking);
        $booking->transitionTo(BookingStatus::Cancelled);
        $booking->setCancellation($cancellation);
        $this->bookings->save($booking);
        $this->activity->log(
            entityType: 'booking',
            entityId: $id,
            action: 'cancelled',
            description: new ActivityNote('booking_cancelled_by_customer'),
            moduleType: 'appointment',
            actorType: 'customer',
        );

        return [$booking, $before];
    }
}
