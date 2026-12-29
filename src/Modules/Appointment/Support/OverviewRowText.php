<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Support;

use MinPin\Core\Customers\CustomerEraseService;
use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Entities\Reservation;

/**
 * Names, initials and dates of a booking row, shared by the two halves of the Overview payload.
 * The class using it has `$labels` (EntityLabelResolver) and `$siteTimezone` (DateTimeZone).
 */
trait OverviewRowText
{
    /**
     * @param Booking[] $bookings
     * @return int[]
     */
    private function bookingIds(array $bookings): array
    {
        $ids = [];
        foreach ($bookings as $booking) {
            if ($booking instanceof Booking && $booking->getId() !== null) {
                $ids[] = $booking->getId();
            }
        }
        return $ids;
    }

    /** @param Reservation[] $reservations */
    private function firstReservationFrom(array $reservations): ?Reservation
    {
        $first = null;
        foreach ($reservations as $reservation) {
            if (!$reservation instanceof Reservation) {
                continue;
            }
            if ($first === null || strcmp((string) $reservation->getStartGmt(), (string) $first->getStartGmt()) < 0) {
                $first = $reservation;
            }
        }
        return $first;
    }

    /**
     * Names from the customer profile for bookings whose own name snapshot is empty
     * (older bookings, admin bookings made before the snapshot existed). One batched
     * lookup per widget.
     *
     * @param array<mixed> $bookings
     * @return array<int, string> customerId => display name
     */
    private function customerFallbackLabels(array $bookings): array
    {
        $ids = [];
        foreach ($bookings as $booking) {
            if ($booking instanceof Booking
                && trim($booking->getCustomerName()) === ''
                && ($booking->getCustomerId() ?? 0) > 0) {
                $ids[] = (int) $booking->getCustomerId();
            }
        }

        return $ids === [] ? [] : $this->labels->customerLabels(array_values(array_unique($ids)));
    }

    /** @param array<int, string> $customerLabels */
    private function customerName(Booking $booking, array $customerLabels): string
    {
        $snapshot = trim($booking->getCustomerName());
        if ($snapshot !== '') {
            return CustomerEraseService::shownName($snapshot);
        }

        return $this->displayName($customerLabels[(int) ($booking->getCustomerId() ?? 0)] ?? '');
    }

    private function displayName(string $name, string $fallback = 'Guest'): string
    {
        $name = trim($name);
        return $name !== '' ? $name : $fallback;
    }

    private function initials(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            return '';
        }

        $parts = preg_split('/\s+/', $name) ?: [];
        $letters = '';
        foreach (array_slice($parts, 0, 2) as $part) {
            $letters .= strtoupper(substr($part, 0, 1));
        }
        return $letters;
    }

    private function gmtToSite(?string $value): ?\DateTimeImmutable
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        return (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))->setTimezone($this->siteTimezone);
    }

    private function isoUtc(?string $value): string
    {
        if ($value === null || trim($value) === '') {
            return '';
        }

        return (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))
            ->setTimezone(new \DateTimeZone('UTC'))
            ->format('Y-m-d\TH:i:s\Z');
    }
}
