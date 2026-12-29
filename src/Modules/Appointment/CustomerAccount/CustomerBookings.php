<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\CustomerAccount;

use MinPin\Core\Customers\Customer;
use MinPin\Core\Customers\CustomerRepository;
use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Repositories\BookingRepository;
use MinPin\Modules\Appointment\Repositories\ReservationRepository;

/**
 * The bookings a signed-in customer may see.
 *
 * The rule of ownership: booking.customer_id is a customer whose wp_user_id is this account.
 * Only a person with minpin_assign_user_to_employee can set that link. The email of the
 * account or of the booking proves nothing here: anyone may type any email.
 * Erased customers own nothing.
 */
final class CustomerBookings
{
    public const PER_PAGE = 10;

    /** @param \Closure(): \DateTimeImmutable $now */
    public function __construct(
        private readonly CustomerRepository $customers,
        private readonly BookingRepository $bookings,
        private readonly ReservationRepository $reservations,
        private readonly \Closure $now,
    ) {
    }

    /** The profile to show; the oldest one when several are linked to the account. */
    public function customer(int $userId): ?Customer
    {
        return $this->customers($userId)[0] ?? null;
    }

    /** @return array{items: Booking[], page: int, pages: int, total: int} */
    public function upcoming(int $userId, int $page = 1): array
    {
        return $this->page($userId, true, $page);
    }

    /** @return array{items: Booking[], page: int, pages: int, total: int} Past and cancelled. */
    public function past(int $userId, int $page = 1): array
    {
        return $this->page($userId, false, $page);
    }

    public function total(int $userId): int
    {
        $ids = $this->customerIds($userId);
        $now = $this->nowUtc();

        return $this->bookings->countForCustomers($ids, true, $now) + $this->bookings->countForCustomers($ids, false, $now);
    }

    /** null for a missing, foreign or draft booking alike: the caller cannot tell them apart. */
    public function find(int $userId, int $bookingId): ?Booking
    {
        $ids = $this->customerIds($userId);
        if ($ids === [] || $bookingId <= 0) {
            return null;
        }

        $booking = $this->bookings->findById($bookingId);

        return $booking instanceof Booking && !$booking->isDraft() && in_array($booking->getCustomerId(), $ids, true)
            ? $booking
            : null;
    }

    /** @return array{items: Booking[], page: int, pages: int, total: int} */
    private function page(int $userId, bool $upcoming, int $page): array
    {
        $ids   = $this->customerIds($userId);
        $now   = $this->nowUtc();
        $total = $this->bookings->countForCustomers($ids, $upcoming, $now);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page  = min(max(1, $page), $pages);
        $items = $total > 0
            ? $this->bookings->findForCustomers($ids, $upcoming, $now, self::PER_PAGE, ($page - 1) * self::PER_PAGE)
            : [];

        // One query for the visits of the whole page.
        $visits = $this->reservations->findAllByBookingIds(array_map(static fn (Booking $b): int => (int) $b->getId(), $items));
        foreach ($items as $booking) {
            $booking->setReservationsLoader(static fn (): array => $visits[(int) $booking->getId()] ?? []);
        }

        return ['items' => $items, 'page' => $page, 'pages' => $pages, 'total' => $total];
    }

    /** @return list<Customer> */
    private function customers(int $userId): array
    {
        return array_values(array_filter(
            $this->customers->findAllByUserId($userId),
            static fn (Customer $c): bool => !$c->isErased(),
        ));
    }

    /** @return list<int> */
    private function customerIds(int $userId): array
    {
        return array_map(static fn (Customer $c): int => (int) $c->getId(), $this->customers($userId));
    }

    private function nowUtc(): string
    {
        return ($this->now)()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
