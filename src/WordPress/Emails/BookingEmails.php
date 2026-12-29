<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails;

use MinPin\Core\Log;
use MinPin\Modules\Appointment\CustomerPages\BookingCanceller;
use MinPin\Core\Contracts\EventDispatcherInterface;
use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Enums\BookingStatus;

/**
 * Which emails the customer and the administrator get on which event of a booking. The status of
 * the booking decides, not the confirmation mode: staff may confirm a booking at once in any mode.
 * A failed email never fails the booking.
 */
final class BookingEmails
{
    /** @param \Closure(Email): ?bool $send */
    public function __construct(
        private readonly \Closure $send,
        private readonly EmailCatalog $catalog = new EmailCatalog(),
    ) {
    }

    public function register(EventDispatcherInterface $events): void
    {
        $events->listen('booking.placed_by_user', $this->placed(...));
        $events->listen('booking.pays_later', $this->placed(...));
        $events->listen('booking.status_changed', $this->statusChanged(...));
        $events->listen('booking.cancelled', $this->cancelled(...));
    }

    public function placed(object $event): void
    {
        $this->announce($event->booking);
    }

    public function statusChanged(object $event): void
    {
        $booking = $event->booking;
        $from    = BookingStatus::tryFrom((string) $event->from);
        if ($from === BookingStatus::Draft) {
            // Nobody was told about the draft.
            $this->announce($booking);
        } elseif ($booking->getStatus() === BookingStatus::Confirmed && in_array($from, [BookingStatus::Pending, BookingStatus::OnHold], true)) {
            $this->sendAll($booking, match (true) {
                $booking->isAdminBooking()            => ['customer_approved_booking'],
                $booking->getDatePaidGmt() !== null   => ['admin_approved_booking', 'customer_approved_payment'],
                // Certain, but not paid: the money is held on the card, and nobody was told of the booking yet.
                ($event->money_held ?? false) === true => ['admin_new_booking', 'customer_new_booking'],
                default                               => ['customer_approved_booking'],
            });
        }
    }

    public function cancelled(object $event): void
    {
        if (($event->from_status ?? '') === BookingStatus::Draft->value) {
            return;
        }
        $byLink = ($event->source ?? '') === BookingCanceller::EVENT_SOURCE;
        $this->sendAll($event->booking, ['customer_cancelled_booking', ...($byLink ? ['admin_cancelled_booking'] : [])]);
    }

    /** The first emails about a booking. One that waits for an online payment gets them with the payment. */
    private function announce(Booking $booking): void
    {
        $this->sendAll($booking, match (true) {
            $booking->getStatus() === BookingStatus::Confirmed => ['admin_new_booking', 'customer_new_booking'],
            self::isRequest($booking)                          => ['admin_pending_booking', 'customer_pending_booking'],
            default                                            => [],
        });
    }

    /** What "Send the confirmation again" sends; null: the booking has nothing to confirm to the customer. */
    public static function confirmationOf(Booking $booking): ?string
    {
        return match (true) {
            $booking->getStatus() === BookingStatus::Confirmed => $booking->getDatePaidGmt() !== null && !$booking->isAdminBooking()
                ? 'customer_approved_payment'
                : 'customer_new_booking',
            self::isRequest($booking)                          => 'customer_pending_booking',
            default                                            => null,
        };
    }

    /** Whether a customer who has just booked gets an email about it: the form promises one only then. */
    public static function reachCustomer(Booking $booking): bool
    {
        $key        = $booking->isPending() && $booking->getPaymentDueGmt() !== null ? 'customer_approved_payment' : self::confirmationOf($booking);
        $definition = $key !== null ? (new EmailCatalog())->get($key) : null;

        return $definition !== null && EmailSender::isOn($definition) && !apply_filters('minpin_prevent_emails', false);
    }

    /** Every visit has ended. */
    private static function isOver(Booking $booking): bool
    {
        $visits = $booking->getReservations();
        foreach ($visits as $visit) {
            if ($visit->getEnd()->getUtc() > new \DateTimeImmutable('now')) {
                return false;
            }
        }

        return $visits !== [];
    }

    private static function isRequest(Booking $booking): bool
    {
        return in_array($booking->getStatus(), [BookingStatus::Pending, BookingStatus::OnHold], true)
            && $booking->getPaymentDueGmt() === null;
    }

    /** @param list<string> $keys */
    private function sendAll(Booking $booking, array $keys): void
    {
        if ($keys === [] || apply_filters('minpin_prevent_emails', false)) {
            return;
        }
        $over = self::isOver($booking);
        foreach ($keys as $key) {
            try {
                $definition = $this->catalog->get($key);
                // "See you soon" about a visit that staff wrote down afterwards would only puzzle the customer.
                if ($definition !== null && !($over && $definition->audience === 'customer')) {
                    ($this->send)(Email::aboutBooking($definition, $booking));
                }
            } catch (\Throwable $e) {
                Log::error('MinPin: the email ' . $key . ' of booking ' . $booking->getId() . ' failed: ' . $e->getMessage());
            }
        }
    }
}
