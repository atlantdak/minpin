<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails;

use MinPin\Core\Contracts\EventDispatcherInterface;
use MinPin\Core\Log;
use MinPin\Modules\Appointment\BookingService\BookingBefore;
use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Entities\Reservation;
use MinPin\Modules\Appointment\Enums\BookingStatus;

/**
 * Sends the owner's own notifications, and tells the customer of a change, when something happens to a booking. The booking before and
 * after the change tells what happened; those with a time are sent by ReminderRunner.
 */
final class CustomNotificationEvents
{
    /** @var \Closure(): \DateTimeImmutable */
    private readonly \Closure $now;

    /**
     * @param \Closure(Email): ?bool $send
     * @param \Closure(int): string $address of an employee, '' when there is none
     * @param (\Closure(): \DateTimeImmutable)|null $now
     */
    public function __construct(
        private readonly \Closure $send,
        private readonly \Closure $address,
        private readonly EmailCatalog $catalog = new EmailCatalog(),
        ?\Closure $now = null,
    ) {
        $this->now = $now ?? static fn (): \DateTimeImmutable => new \DateTimeImmutable('now');
    }

    public function register(EventDispatcherInterface $events): void
    {
        $events->listen('booking.placed_by_user', fn (object $event) => $this->tell(null, $event->booking));
        $changed = function (object $event): void {
            // Several events tell of one change; one of them has "before".
            if (($event->before ?? null) instanceof BookingBefore) {
                $this->tell($event->before, $event->booking);
            }
        };
        foreach (['booking.updated', 'booking.status_changed', 'booking.cancelled'] as $name) {
            $events->listen($name, $changed);
        }
    }

    private function tell(?BookingBefore $before, Booking $booking): void
    {
        $happened = self::happened($before, $booking);
        if ($happened === [] || apply_filters('minpin_prevent_emails', false)) {
            return;
        }
        foreach ($this->catalog->all() as $definition) {
            // A confirmation of the same moment already has the new time.
            $event = $definition->key === EmailCatalog::CHANGED && !in_array('confirmed', $happened, true) ? 'changed' : $definition->custom?->event;
            if ($event === null || !in_array($event, $happened, true)) {
                continue;
            }
            $visits = array_values(array_filter(
                $booking->getReservations(),
                static fn (Reservation $visit): bool => $definition->custom?->suits($visit) ?? true,
            ));
            // Of the past only a customer who did not come is news.
            if ($visits === [] || ($event !== 'no_show' && !$this->isAhead($visits))) {
                continue;
            }
            foreach ($definition->audience === 'employee' ? self::byEmployee($visits) : [$visits] as $about) {
                $this->send($definition, $booking, $about);
            }
        }
    }

    /** @return list<string> CustomNotification::EVENTS */
    private static function happened(?BookingBefore $before, Booking $booking): array
    {
        $status = $booking->getStatus();
        $was    = $before?->status;
        // Nobody hears of a draft or of a booking that waits for its online payment.
        $wasKnown = $before !== null && $was !== BookingStatus::Draft && !$before->awaitsPayment;
        $over     = in_array($was, [BookingStatus::Completed, BookingStatus::NoShow], true);

        if (!$status->isActive()) {
            return match (true) {
                !$wasKnown || $was === $status       => [],
                $status === BookingStatus::Cancelled => ['cancelled'],
                $status === BookingStatus::NoShow    => ['no_show'],
                default                              => [],
            };
        }
        if ($booking->getPaymentDueGmt() !== null || $over) {
            return [];
        }

        return array_keys(array_filter([
            'booked'    => !$wasKnown,
            'confirmed' => $status === BookingStatus::Confirmed && (!$wasKnown || $was !== BookingStatus::Confirmed),
            'changed'   => $wasKnown && $was->isActive() && self::facts($before->visits) !== self::facts($booking->getReservations()),
        ]));
    }

    /**
     * @param iterable<Reservation> $visits
     * @return list<string> what people need to know, in an order of its own
     */
    private static function facts(iterable $visits): array
    {
        $facts = [];
        foreach ($visits as $visit) {
            $facts[] = implode('|', [
                $visit->getStart()->getUtc()->getTimestamp(),
                $visit->getEnd()->getUtc()->getTimestamp(),
                $visit->getServiceId(),
                $visit->getEmployeeId(),
                (int) $visit->getLocationId(),
            ]);
        }
        sort($facts);

        return $facts;
    }

    /**
     * @param list<Reservation> $visits
     * @return array<int, list<Reservation>>
     */
    private static function byEmployee(array $visits): array
    {
        $out = [];
        foreach ($visits as $visit) {
            $out[$visit->getEmployeeId()][] = $visit;
        }

        return $out;
    }

    /** @param list<Reservation> $visits */
    private function isAhead(array $visits): bool
    {
        $now = ($this->now)();
        foreach ($visits as $visit) {
            if ($visit->getStart()->getUtc() > $now) {
                return true;
            }
        }

        return false;
    }

    /** @param non-empty-list<Reservation> $visits */
    private function send(EmailDefinition $definition, Booking $booking, array $visits): void
    {
        try {
            ($this->send)($definition->audience === 'employee'
                ? Email::toEmployee($definition, $booking, $visits, ($this->address)($visits[0]->getEmployeeId()))
                : Email::aboutVisits($definition, $booking, $visits));
        } catch (\Throwable $e) {
            Log::error('MinPin: the notification ' . $definition->key . ' of booking ' . $booking->getId() . ' failed: ' . $e->getMessage());
        }
    }
}
