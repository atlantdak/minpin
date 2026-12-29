<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Bookings;

use MinPin\Core\Enums\PaymentStatus;
use MinPin\Core\Payments\Payment;
use MinPin\Core\Payments\PaymentStatusAggregate;
use MinPin\Modules\Appointment\Enums\BookingOrigin;
use MinPin\Modules\Appointment\Enums\BookingStatus;
use MinPin\Modules\Appointment\Enums\CancelledBy;
use MinPin\Modules\Appointment\Enums\CancelReason;
use MinPin\Modules\Appointment\Payments\Methods\PaymentMethods;
use MinPin\Modules\Appointment\Rest\Shared\CsvRecord;

/**
 * Turns serialized bookings (BookingsSerializer, after the field gate) into CSV records.
 *
 * One booking is one record, so the money columns can be summed. A booking with several visits
 * keeps them in one cell, separated by "; ", in the same order in every visit column.
 */
final class BookingsCsvFormatter
{
    /** Stands for a value one visit lacks while another visit of the booking has it. */
    private const NO_VALUE = "\u{2014}";

    private readonly \DateTimeZone $timezone;

    /**
     * @param string $timezone     the site timezone (wp_timezone_string()); an unknown one reads as UTC
     * @param bool   $withContacts the viewer may read customers' email and phone
     * @param bool   $withPayments the viewer may read payments and refunds
     * @param list<string> $addonColumns names of the last columns, filled by add-ons
     */
    public function __construct(
        string $timezone,
        private readonly bool $withContacts,
        private readonly bool $withPayments,
        private readonly array $addonColumns = [],
    ) {
        $this->timezone = CsvRecord::timezone($timezone);
    }

    /** The start of the file: the byte order mark and the column names. */
    public function header(): string
    {
        $zone    = ' (' . $this->timezone->getName() . ')';
        $columns = [
            __('Booking ID', 'minpin'),
            __('Status', 'minpin'),
            __('Created', 'minpin') . $zone,
            __('Visit start', 'minpin') . $zone,
            __('Visit end', 'minpin') . $zone,
            __('Service', 'minpin'),
            __('Employee', 'minpin'),
            __('Location', 'minpin'),
            __('Guests', 'minpin'),
            __('Visit price', 'minpin'),
            __('Customer', 'minpin'),
        ];
        if ($this->withContacts) {
            array_push($columns, __('Email', 'minpin'), __('Phone', 'minpin'), __('Customer note', 'minpin'));
        }
        array_push(
            $columns,
            __('Subtotal', 'minpin'),
            __('Discount', 'minpin'),
            __('Tax', 'minpin'),
            __('Total', 'minpin'),
            __('Currency', 'minpin'),
            __('Coupon', 'minpin'),
            __('Payment status', 'minpin'),
        );
        if ($this->withPayments) {
            array_push($columns, __('Paid', 'minpin'), __('Refunded', 'minpin'), __('Payments', 'minpin') . $zone);
        }

        array_push(
            $columns,
            __('Source', 'minpin'),
            __('Added by', 'minpin'),
            __('Cancelled', 'minpin') . $zone,
            __('Cancelled by', 'minpin'),
            __('Cancellation reason', 'minpin'),
        );

        return CsvRecord::BOM . CsvRecord::of([...$columns, ...$this->addonColumns]);
    }

    /**
     * @param array<string, mixed> $item a booking serialized in the edit context
     * @param list<string> $addonValues in the order of the add-on columns
     * @param list<Payment> $received payments of the booking in any status
     */
    public function row(
        array $item,
        ?PaymentStatusAggregate $payments,
        array $addonValues = [],
        array $received = [],
    ): string {
        $visits = $item['reservations'] ?? [];
        $cells  = [
            $item['id'] ?? '',
            BookingStatus::tryFrom((string) ($item['status'] ?? ''))?->label() ?? ($item['status'] ?? ''),
            $this->localTime($item['date_created_gmt'] ?? null),
            $this->perVisit($visits, fn (array $v): string => $this->localTime($v['start_gmt'] ?? null)),
            $this->perVisit($visits, fn (array $v): string => $this->localTime($v['end_gmt'] ?? null)),
            $this->perVisit($visits, static fn (array $v): string => (string) ($v['service_name'] ?? '')),
            $this->perVisit($visits, static fn (array $v): string => (string) ($v['employee_name'] ?? '')),
            $this->perVisit($visits, static fn (array $v): string => (string) ($v['location_name'] ?? '')),
            $this->perVisit($visits, static fn (array $v): string => (string) ($v['capacity'] ?? '')),
            $this->perVisit($visits, static fn (array $v): string => (string) ($v['price'] ?? '')),
            $item['customer']['name'] ?? '',
        ];
        if ($this->withContacts) {
            array_push($cells, $item['customer']['email'] ?? '', $item['customer']['phone'] ?? '', $item['customer_notes'] ?? '');
        }
        array_push(
            $cells,
            $item['totals']['subtotal'] ?? '',
            $item['totals']['discount'] ?? '',
            $item['totals']['tax'] ?? '',
            $item['totals']['total'] ?? '',
            $item['currency'] ?? '',
            $item['coupon_code'] ?? '',
            $this->paymentStatusLabel((string) ($item['payment_status'] ?? ''), (float) ($item['totals']['total'] ?? 1) === 0.0),
        );
        if ($this->withPayments) {
            array_push($cells, $payments->totalPaid ?? '0.00', $payments->totalRefunded ?? '0.00', $this->payments($received));
        }

        $cancellation = $item['cancellation'] ?? null;
        array_push(
            $cells,
            BookingOrigin::tryFrom((string) ($item['origin'] ?? ''))?->label() ?? __('Not recorded', 'minpin'),
            $item['created_by'] ?? '',
            $this->localTime($item['date_cancelled_gmt'] ?? null),
            $cancellation['user_name'] ?? CancelledBy::tryFrom((string) ($cancellation['by'] ?? ''))?->label() ?? '',
            implode('. ', array_filter([
                (string) CancelReason::tryFrom((string) ($cancellation['reason'] ?? ''))?->label(),
                // Own words may hold a contact, like the note of the customer.
                $this->withContacts ? (string) ($cancellation['note'] ?? '') : '',
            ], 'strlen')),
        );

        return CsvRecord::of([...$cells, ...$addonValues]);
    }

    /** "2026-07-01 12:00 Cash 20.00; …": the money that came, oldest first. @param list<Payment> $received */
    private function payments(array $received): string
    {
        $lines = [];
        foreach ($received as $payment) {
            if ($payment->getStatus() === PaymentStatus::Completed) {
                $lines[$payment->getId()] = trim(sprintf(
                    '%s %s %s',
                    $this->localTime($payment->getDateProcessedGmt() ?? $payment->getDateCreatedGmt()),
                    PaymentMethods::nameOf($payment->getGateway()),
                    $payment->getAmount()->getAmount(),
                ));
            }
        }
        ksort($lines);

        return implode('; ', $lines);
    }

    private function paymentStatusLabel(string $status, bool $free): string
    {
        return match ($status) {
            'unpaid'             => $free ? __('Free', 'minpin') : __('Unpaid', 'minpin'),
            'partial'            => __('Partial', 'minpin'),
            'paid'               => __('Paid', 'minpin'),
            'partially_refunded' => __('Partially refunded', 'minpin'),
            'refunded'           => __('Refunded', 'minpin'),
            default              => $status,
        };
    }

    /**
     * @param array<int, array<string, mixed>> $visits
     * @param \Closure(array<string, mixed>): string $value
     */
    private function perVisit(array $visits, \Closure $value): string
    {
        $values = array_map($value, array_values($visits));
        if (array_filter($values, static fn (string $v): bool => $v !== '') === []) {
            return '';
        }

        return implode('; ', array_map(static fn (string $v): string => $v !== '' ? $v : self::NO_VALUE, $values));
    }

    private function localTime(?string $gmt): string
    {
        return CsvRecord::localTime($gmt, $this->timezone);
    }
}
