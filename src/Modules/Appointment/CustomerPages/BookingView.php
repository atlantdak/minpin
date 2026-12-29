<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\CustomerPages;

use MinPin\Core\Addons\AddonHook;
use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Entities\Reservation;
use MinPin\Modules\Appointment\Enums\BookingStatus;
use MinPin\WordPress\Format\DateTimeFormatter;
use MinPin\WordPress\Format\PriceFormatter;

/**
 * What a customer sees of a booking, as plain text; prices alone are HTML. Visits are shown in the
 * timezone of the site, whatever timezone they were booked in.
 */
final class BookingView
{
    public const LINES = 'minpin_customer_booking_lines';

    /**
     * @param \Closure(int): string       $serviceName  '' = unknown
     * @param \Closure(int): string       $employeeName
     * @param \Closure(int): string       $locationName
     * @param \Closure(int): float        $netPaid      booking id → paid minus refunded
     * @param \Closure(): \DateTimeZone   $siteTimezone
     * @param (\Closure(): \DateTimeImmutable)|null $now null → the current moment
     * @param (\Closure(int): string)|null $locationAddress '' = none
     */
    public function __construct(
        private readonly \Closure $serviceName,
        private readonly \Closure $employeeName,
        private readonly \Closure $locationName,
        private readonly \Closure $netPaid,
        private readonly \Closure $siteTimezone,
        private readonly ?\Closure $now = null,
        private readonly ?\Closure $locationAddress = null,
    ) {
    }

    /** @return array<string, mixed> variables of templates/customer/booking-details.php */
    public function details(Booking $booking): array
    {
        $created = $booking->getDateCreatedGmt() ?: $booking->getCreatedAt();

        return $this->summary($booking) + [
            'created' => $created ? DateTimeFormatter::date((new \DateTimeImmutable($created, new \DateTimeZone('UTC')))->setTimezone(($this->siteTimezone)())) : '',
            'paid'    => PriceFormatter::html(($this->netPaid)((int) $booking->getId()), PriceFormatter::inCurrency($booking->getCurrency())),
            'name'    => $booking->getCustomerName(),
            'email'   => $booking->getCustomerEmail(),
            'phone'   => $booking->getCustomerPhone(),
            'cancel_reason' => (string) $booking->getCancellation()?->reasonForCustomer(),
            'extras'        => $this->extras($booking),
        ];
    }

    /** "1 July 2026, 09:00" on the clock of the site. */
    public function moment(\DateTimeImmutable $moment): string
    {
        $local = $moment->setTimezone(($this->siteTimezone)());

        return DateTimeFormatter::date($local) . ', ' . DateTimeFormatter::time($local);
    }

    /**
     * Lines of add-ons, filter minpin_customer_booking_lines: docs/addons/extension-points.md.
     *
     * @return list<array{text: string, url: string}> '' = no link
     */
    private function extras(Booking $booking): array
    {
        $lines = [];
        foreach (AddonHook::read(self::LINES) ?? [] as $addon => $read) {
            try {
                foreach (is_callable($read) ? $read(clone $booking) : [] as $line) {
                    $lines[] = ['text' => (string) $line['text'], 'url' => (string) ($line['url'] ?? '')];
                }
            } catch (\Throwable $e) {
                AddonHook::report(self::LINES . " of {$addon}", $e);
            }
        }

        return $lines;
    }

    /** @return array{id: int, status: string, total: string, visits: list<array<string, mixed>>} a booking in a list */
    public function summary(Booking $booking): array
    {
        return [
            'id'     => (int) $booking->getId(),
            'status' => $booking->getStatus()->label(),
            'total'  => PriceFormatter::html((float) $booking->getTotal()->getAmount(), PriceFormatter::inCurrency($booking->getCurrency())),
            'visits' => $this->visits($booking),
        ];
    }

    /** The calendar file of a visit; null for a visit that is over, cancelled or of another booking. */
    public function calendar(Booking $booking, int $visitId): ?CalendarLinks
    {
        foreach ($booking->getReservations() as $visit) {
            if ((int) $visit->getId() === $visitId && $this->isExpected($booking, $visit)) {
                return $this->links($visit);
            }
        }

        return null;
    }

    /**
     * @return list<array{datetime: string, date: string, time: string, service: string, employee: string,
     *   location: string, clients: int, calendar: array{google: string, yahoo: string, file: string}|null}>
     */
    private function visits(Booking $booking): array
    {
        return array_values(array_map(function (Reservation $visit) use ($booking): array {
            [$start, $end] = $this->period($visit);
            $links         = $this->isExpected($booking, $visit) ? $this->links($visit) : null;
            $file          = DirectLink::url(DirectLink::CALENDAR_FILE, (int) $booking->getId(), $booking->getUid());

            return [
                'datetime' => $start->format(\DateTimeInterface::ATOM),
                'date'     => DateTimeFormatter::date($start),
                'time'     => $start->format('H:i') === '00:00' && $end->format('H:i') === '00:00'
                    ? __('All day', 'minpin')
                    : DateTimeFormatter::time($start) . ' – ' . DateTimeFormatter::time($end),
                'service'  => ($this->serviceName)($visit->getServiceId()),
                'employee' => ($this->employeeName)($visit->getEmployeeId()),
                'location' => $this->place($visit),
                'clients'  => $visit->getCapacity(),
                'calendar' => $links === null ? null : [
                    'google' => $links->google(),
                    'yahoo'  => $links->yahoo(),
                    'file'   => add_query_arg(['visit' => (int) $visit->getId()], $file),
                ],
            ];
        }, $booking->getReservations()));
    }

    private function isExpected(Booking $booking, Reservation $visit): bool
    {
        return $booking->getStatus()->isActive()
            && $visit->getEnd()->getUtc() > ($this->now !== null ? ($this->now)() : new \DateTimeImmutable('now'));
    }

    private function links(Reservation $visit): CalendarLinks
    {
        [$start, $end] = $this->period($visit);
        $clients       = $visit->getCapacity() > 1 ? __('Clients', 'minpin') . ': ' . $visit->getCapacity() : '';

        return new CalendarLinks(
            (string) $visit->getId(),
            $start,
            $end,
            ($this->serviceName)($visit->getServiceId()),
            implode('. ', array_filter([($this->employeeName)($visit->getEmployeeId()), $clients])),
            $this->place($visit),
        );
    }

    /** "Downtown, 5 Main Street" */
    private function place(Reservation $visit): string
    {
        $id = (int) $visit->getLocationId();

        return implode(', ', array_filter([($this->locationName)($id), $this->locationAddress !== null ? ($this->locationAddress)($id) : ''], 'strlen'));
    }

    /** @return array{\DateTimeImmutable, \DateTimeImmutable} on the clock of the site */
    private function period(Reservation $visit): array
    {
        $zone = ($this->siteTimezone)();

        return [$visit->getStart()->getUtc()->setTimezone($zone), $visit->getEnd()->getUtc()->setTimezone($zone)];
    }
}
