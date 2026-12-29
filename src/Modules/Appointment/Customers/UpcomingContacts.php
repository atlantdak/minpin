<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Customers;

use MinPin\Core\Customers\Customer;
use MinPin\Modules\Appointment\Repositories\BookingRepository;

/**
 * A booking keeps the name and the contacts it was made with, and its emails go there. When staff
 * correct them in the customer's profile, the visits still ahead follow; past ones stay as they were.
 * A booking made with other contacts (for a friend, from a work address) is left alone.
 */
class UpcomingContacts
{
    private const MAX_BOOKINGS = 200;

    public function __construct(private readonly BookingRepository $bookings)
    {
    }

    public function follow(Customer $before, Customer $after): void
    {
        $name  = [self::name($before), self::name($after)];
        $email = [trim((string) $before->getEmail()), trim((string) $after->getEmail())];
        $phone = [trim((string) $before->getPhone()), trim((string) $after->getPhone())];
        if ($name[0] === $name[1] && $email[0] === $email[1] && $phone[0] === $phone[1]) {
            return;
        }

        foreach ($this->bookings->findForCustomers([(int) $after->getId()], true, gmdate('Y-m-d H:i:s'), self::MAX_BOOKINGS, 0) as $booking) {
            if (self::follows($booking->getCustomerName(), $name)) {
                $booking->setCustomerName($name[1]);
            }
            if (self::follows(strtolower($booking->getCustomerEmail()), array_map('strtolower', $email))) {
                $booking->setCustomerEmail($email[1]);
            }
            if (self::follows($booking->getCustomerPhone(), $phone)) {
                $booking->setCustomerPhone($phone[1]);
            }
            $this->bookings->save($booking);
        }
    }

    /** @param array{string, string} $change old and new; an emptied contact does not empty the booking's */
    private static function follows(string $stored, array $change): bool
    {
        return $change[0] !== $change[1] && $change[1] !== '' && ($stored === '' || $stored === $change[0]);
    }

    private static function name(Customer $customer): string
    {
        return trim($customer->getFirstName() . ' ' . $customer->getLastName());
    }
}
