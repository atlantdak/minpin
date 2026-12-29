<?php

declare(strict_types=1);

namespace MinPin\WordPress\Privacy;

use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Core\Customers\Customer;
use MinPin\Core\Customers\CustomerEraseServiceInterface;
use MinPin\Core\Customers\CustomerExportServiceInterface;
use MinPin\Core\Customers\CustomerRepository;
use MinPin\Core\Enums\PaymentStatus;
use MinPin\Modules\Appointment\Enums\BookingStatus;
use MinPin\Modules\Appointment\Enums\CancelReason;
use MinPin\WordPress\Brand\Brand;

/**
 * Tools → Export / Erase Personal Data of WordPress, over the same services as the customer card.
 *
 * The file of WordPress is sent to the customer, so it leaves out what the card's export keeps for
 * the administrator: the activity log has names and addresses of the staff.
 */
final class PersonalDataTools
{
    private const ID = 'minpin';

    private const ITEMS_PER_PAGE = 100;

    public function __construct(
        private readonly CustomerRepository $customers,
        private readonly CustomerExportServiceInterface $exporter,
        private readonly CustomerEraseServiceInterface $eraser,
        private readonly DataStoreInterface $store,
    ) {
    }

    public function register(): void
    {
        add_filter('wp_privacy_personal_data_exporters', fn (array $exporters): array => $exporters + [
            self::ID => ['exporter_friendly_name' => Brand::name(), 'callback' => $this->export(...)],
        ]);
        add_filter('wp_privacy_personal_data_erasers', fn (array $erasers): array => $erasers + [
            self::ID => ['eraser_friendly_name' => Brand::name(), 'callback' => $this->erase(...)],
        ]);
    }

    /** @return array{data: list<array<string, mixed>>, done: bool} */
    public function export(string $email, int $page = 1): array
    {
        $customer = $this->find($email);
        $items    = $customer === null ? [] : $this->items($this->exporter->export($customer));
        $end      = max(1, $page) * self::ITEMS_PER_PAGE;

        return [
            'data' => array_slice($items, $end - self::ITEMS_PER_PAGE, self::ITEMS_PER_PAGE),
            'done' => $end >= count($items),
        ];
    }

    /**
     * One page is enough: an address belongs to one customer, and all bookings are erased by one statement.
     *
     * @return array{items_removed: bool, items_retained: bool, messages: list<string>, done: bool}
     */
    public function erase(string $email, int $page = 1): array
    {
        $customer = $this->find($email);
        $retained = $customer !== null && $this->hasPayments($customer);
        $messages = $retained ? [__('Payments of the bookings were kept: they are needed for accounting.', 'minpin')] : [];
        if ($customer !== null) {
            foreach ($this->eraser->erase($customer, get_current_user_id())->failedAddons as $addon) {
                $retained   = true;
                /* translators: %1$s: name of the add-on, %2$d: number of the customer. */
                $messages[] = sprintf(__('NOT erased: data of the add-on “%1$s” about customer #%2$d. Fix the add-on and erase the customer again.', 'minpin'), $addon, $customer->getId());
            }
        }

        return [
            'items_removed'  => $customer !== null,
            'items_retained' => $retained,
            'messages'       => $messages,
            'done'           => true,
        ];
    }

    private function find(string $email): ?Customer
    {
        $email = trim($email);

        return $email === '' ? null : $this->customers->findByEmail($email);
    }

    private function hasPayments(Customer $customer): bool
    {
        // By the bookings: a payment added by hand may have no customer of its own.
        $bookings = array_column($this->store->query('minpin_bookings', ['customer_id' => $customer->getId()]), 'id');

        return $bookings !== [] && $this->store->count('minpin_payments', [
            'module_type'       => 'appointment',
            'module_booking_id' => $bookings,
        ]) > 0;
    }

    /**
     * @param array<string, mixed> $export
     * @return list<array<string, mixed>>
     */
    private function items(array $export): array
    {
        $person = $export['customer'];
        $items  = [$this->item('customer', __('Customer', 'minpin'), (string) $person['id'], [
            __('Name', 'minpin')    => trim($person['first_name'] . ' ' . $person['last_name']),
            __('Email', 'minpin')   => $person['email'],
            __('Phone', 'minpin')   => $person['phone'],
            __('Notes', 'minpin')   => $person['notes'],
            __('Created', 'minpin') => $person['date_created_gmt'],
        ])];

        foreach ($export['bookings'] as $booking) {
            $items[] = $this->item('bookings', __('Bookings', 'minpin'), (string) $booking['id'], [
                __('Booking number', 'minpin') => $booking['id'],
                __('Status', 'minpin')         => BookingStatus::tryFrom((string) $booking['status'])?->label() ?? $booking['status'],
                __('Name', 'minpin')           => $booking['customer_name'] ?? '',
                __('Email', 'minpin')          => $booking['customer_email'] ?? '',
                __('Phone', 'minpin')          => $booking['customer_phone'] ?? '',
                __('Notes', 'minpin')          => $booking['customer_notes'] ?? '',
                __('Coupon code', 'minpin')    => $booking['coupon_code'] ?? '',
                __('Total price', 'minpin')    => $booking['total'] . ' ' . $booking['currency'],
                __('Created', 'minpin')        => self::utc($booking['date_created_gmt'] ?? null),
                __('Cancellation reason', 'minpin') => implode('. ', array_filter([
                    (string) CancelReason::tryFrom((string) ($booking['cancel_reason'] ?? ''))?->label(),
                    (string) ($booking['cancel_note'] ?? ''),
                ], 'strlen')),
            ]);
        }
        foreach ($export['reservations'] as $visit) {
            $items[] = $this->item('visits', __('Visits', 'minpin'), (string) $visit['id'], [
                __('Booking number', 'minpin') => $visit['booking_id'],
                __('Start time', 'minpin')     => $visit['start_local'],
                __('End time', 'minpin')       => $visit['end_local'],
            ]);
        }
        foreach ($export['payments'] as $payment) {
            $items[] = $this->item('payments', __('Payments', 'minpin'), (string) $payment['id'], [
                __('Payment ID', 'minpin')     => $payment['id'],
                __('Booking number', 'minpin') => $payment['module_booking_id'],
                __('Amount', 'minpin')         => $payment['amount'],
                __('Status', 'minpin')         => PaymentStatus::tryFrom((string) $payment['status'])?->label() ?? $payment['status'],
                __('Paid on', 'minpin')        => self::utc($payment['paid_at'] ?? null),
            ]);
        }
        foreach ((array) ($export['addons'] ?? []) as $name => $addon) {
            $records = $addon['failed'] ? [[__('Error', 'minpin') => __('This data could not be exported.', 'minpin')]] : $addon['records'];
            foreach ($records as $index => $record) {
                $items[] = $this->item('addon-' . $name, $addon['label'], (string) $index, $record);
            }
        }

        return $items;
    }

    /**
     * @param array<string, string|int|float|bool|null> $fields empty ones are left out
     * @return array<string, mixed>
     */
    private function item(string $group, string $label, string $id, array $fields): array
    {
        $data = [];
        foreach ($fields as $name => $value) {
            $value = is_bool($value) ? ($value ? __('Yes', 'minpin') : __('No', 'minpin')) : trim((string) $value);
            if ($value !== '') {
                $data[] = ['name' => (string) $name, 'value' => $value];
            }
        }

        return ['group_id' => 'minpin-' . $group, 'group_label' => $label, 'item_id' => 'minpin-' . $group . '-' . $id, 'data' => $data];
    }

    /** As the dates of the customer in the export. */
    private static function utc(?string $gmt): ?string
    {
        return $gmt === null || $gmt === '' ? null : str_replace(' ', 'T', $gmt) . '+00:00';
    }
}
