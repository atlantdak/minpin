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
 * Tells every employee of a booking about their own visits: which are new, changed or no longer
 * theirs. The visits before and after the change decide, so one change is one email, whatever
 * else happens to the booking.
 */
final class EmployeeEmails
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
        $status = $booking->getStatus();
        // The visit is over: what changes now is only the records.
        $over = [BookingStatus::Completed, BookingStatus::NoShow];
        if (in_array($status, $over, true) || in_array($before?->status, $over, true) || apply_filters('minpin_prevent_emails', false)) {
            return;
        }

        $was = $before !== null && self::isKnown($before->status, $before->awaitsPayment) ? self::byEmployee($before->visits) : [];
        $is  = self::isKnown($status, $booking->getPaymentDueGmt() !== null) ? self::byEmployee($booking->getReservations()) : [];
        foreach (array_keys($was + $is) as $employeeId) {
            $old = $was[$employeeId] ?? [];
            $new = $is[$employeeId] ?? [];
            if (!$this->isAhead([...$old, ...$new])) {
                continue;
            }
            if ($old === []) {
                $this->send('employee_new_booking', $booking, $new, $employeeId);
            } elseif ($new === []) {
                $this->send('employee_cancelled_booking', $booking, $old, $employeeId);
            } elseif (
                $before?->status !== $status
                || $before->customerName !== $booking->getCustomerName()
                || self::facts($old) !== self::facts($new)
            ) {
                $this->send('employee_changed_booking', $booking, $new, $employeeId);
            }
        }
    }

    /** Employees hear of a booking when it stops being a draft and does not wait for an online payment. */
    private static function isKnown(BookingStatus $status, bool $awaitsPayment): bool
    {
        return $status->isActive() && !$awaitsPayment;
    }

    /**
     * @param iterable<Reservation> $visits
     * @return array<int, list<Reservation>>
     */
    private static function byEmployee(iterable $visits): array
    {
        $out = [];
        foreach ($visits as $visit) {
            if ($visit->getEmployeeId() > 0) {
                $out[$visit->getEmployeeId()][] = $visit;
            }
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

    /**
     * @param list<Reservation> $visits
     * @return list<string> what an employee needs to know, in an order of its own
     */
    private static function facts(array $visits): array
    {
        $facts = array_map(static fn (Reservation $visit): string => implode('|', [
            $visit->getStart()->getUtc()->getTimestamp(),
            $visit->getEnd()->getUtc()->getTimestamp(),
            $visit->getServiceId(),
            (int) $visit->getLocationId(),
            $visit->getCapacity(),
        ]), $visits);
        sort($facts);

        return $facts;
    }

    /** @param list<Reservation> $visits */
    private function send(string $key, Booking $booking, array $visits, int $employeeId): void
    {
        try {
            $address    = ($this->address)($employeeId);
            $definition = $this->catalog->get($key);
            if ($address !== '' && $definition !== null) {
                ($this->send)(Email::toEmployee($definition, $booking, $visits, $address));
            }
        } catch (\Throwable $e) {
            Log::error('MinPin: the email ' . $key . ' of booking ' . $booking->getId() . ' failed: ' . $e->getMessage());
        }
    }
}
