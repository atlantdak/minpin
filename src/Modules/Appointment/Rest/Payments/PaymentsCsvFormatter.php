<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Payments;

use MinPin\Core\Enums\PaymentStatus;
use MinPin\Modules\Appointment\Payments\Methods\PaymentMethods;
use MinPin\Modules\Appointment\Rest\Shared\CsvRecord;

/** Turns listed payments (PaymentsController::listed()) into CSV records, one payment a line. */
final class PaymentsCsvFormatter
{
    private readonly \DateTimeZone $timezone;

    /**
     * @param string $timezone     the site timezone (wp_timezone_string())
     * @param bool   $withContacts the viewer may read customers' email and phone
     */
    public function __construct(string $timezone, private readonly bool $withContacts)
    {
        $this->timezone = CsvRecord::timezone($timezone);
    }

    /** The start of the file: the byte order mark and the column names. */
    public function header(): string
    {
        return CsvRecord::BOM . CsvRecord::of([
            __('Payment ID', 'minpin'),
            __('Date', 'minpin') . ' (' . $this->timezone->getName() . ')',
            __('Booking ID', 'minpin'),
            __('Customer', 'minpin'),
            ...($this->withContacts ? [__('Email', 'minpin'), __('Phone', 'minpin')] : []),
            __('Payment method', 'minpin'),
            __('Transaction ID', 'minpin'),
            __('Amount', 'minpin'),
            __('Refunded', 'minpin'),
            __('Currency', 'minpin'),
            __('Status', 'minpin'),
            __('Test payment', 'minpin'),
        ]);
    }

    /** @param array<string, mixed> $item */
    public function row(array $item): string
    {
        return CsvRecord::of([
            $item['id'],
            CsvRecord::localTime($item['date_processed_gmt'] ?? $item['date_created_gmt'], $this->timezone),
            $item['booking_id'],
            $item['customer']['name'],
            ...($this->withContacts ? [$item['customer']['email'] ?? '', $item['customer']['phone'] ?? ''] : []),
            PaymentMethods::nameOf((string) $item['gateway']),
            $item['gateway_transaction_id'] ?? '',
            $item['amount'],
            $item['refunded'],
            $item['currency'],
            PaymentStatus::tryFrom((string) $item['status'])?->label() ?? $item['status'],
            $item['is_test'] ? __('Yes', 'minpin') : __('No', 'minpin'),
        ]);
    }
}
