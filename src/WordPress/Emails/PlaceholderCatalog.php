<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails;

/** Placeholders offered in email texts. */
final class PlaceholderCatalog
{
    /** Placeholders whose value is ready HTML; the rest are plain values. */
    public const BLOCKS = [
        'reservations_details',
        'cancelation_details',
        'booking_payments',
        'payment_instructions',
        'cancellation_reason',
        'booking_edit_link',
        'site_link',
    ];

    /**
     * Placeholders of every booking email.
     *
     * @return list<array{tag:string,label:string,group:string,block:bool}>
     */
    public function all(): array
    {
        return $this->items([
            'customer' => [
                'customer_name'  => __('Customer name', 'minpin'),
                'customer_email' => __('Customer email', 'minpin'),
                'customer_phone' => __('Customer phone', 'minpin'),
                'customer_notes' => __('Notes from the booking form', 'minpin'),
            ],
            'booking' => [
                'booking_id'              => __('Booking number', 'minpin'),
                'booking_date'            => __('Date the booking was made', 'minpin'),
                'booking_total_price'     => __('Total price', 'minpin'),
                'booking_already_paid'    => __('Already paid', 'minpin'),
                'booking_left_to_pay'     => __('Left to pay', 'minpin'),
                'booking_coupon_code'     => __('Coupon code', 'minpin'),
                'booking_coupon_discount' => __('Coupon discount', 'minpin'),
            ],
            'blocks' => [
                'reservations_details' => __('Booking details card', 'minpin'),
                'cancelation_details'  => __('Cancel link (text)', 'minpin'),
                'booking_payments'     => __('Payment details', 'minpin'),
                'payment_instructions' => __('How to pay on site or by bank transfer', 'minpin'),
                'cancellation_reason'  => __('Why the customer cancelled', 'minpin'),
                'booking_edit_link'    => __('Link to the booking in the admin', 'minpin'),
            ],
            'site' => [
                'site_title' => __('Site name', 'minpin'),
                'site_link'  => __('Link to your site', 'minpin'),
            ],
        ]);
    }

    /**
     * Of every email about visits; with several of them, the values of all. Not part of all(): the renderer would
     * treat a tag of the same name that another plugin adds to the other emails differently.
     *
     * @return list<array{tag:string,label:string,group:string,block:bool}>
     */
    public function visit(): array
    {
        return $this->items([
            'visit' => [
                'reservation_date' => __('Date of the visit', 'minpin'),
                'start_time'       => __('Start time', 'minpin'),
                'end_time'         => __('End time', 'minpin'),
                'service_name'     => __('Service', 'minpin'),
                'employee_name'    => __('Employee', 'minpin'),
                'location_name'    => __('Location', 'minpin'),
                'notification_notice_1' => __('First note of the service', 'minpin'),
                'notification_notice_2' => __('Second note of the service', 'minpin'),
            ],
        ]);
    }

    /**
     * Only in the emails to employees.
     *
     * @return list<array{tag:string,label:string,group:string,block:bool}>
     */
    public function employee(): array
    {
        return $this->items(['booking' => ['booking_status' => __('Status of the booking', 'minpin')]]);
    }

    /**
     * Only in the email about a new account.
     *
     * @return list<array{tag:string,label:string,group:string,block:bool}>
     */
    public function account(): array
    {
        return $this->items([
            'account' => [
                'customer_account_setup_link' => __('Link to choose a password', 'minpin'),
                'customer_account_link'       => __('Link to the account page', 'minpin'),
            ],
        ]);
    }

    /** @return list<array{tag:string,label:string,group:string,block:bool,description?:string}> of every email */
    public function everything(): array
    {
        return [...$this->all(), ...$this->visit(), ...$this->employee(), ...$this->account(), ...(new AddonEmailTags())->placeholders()];
    }

    /**
     * @param array<string, array<string, string>> $groups
     * @return list<array{tag:string,label:string,group:string,block:bool}>
     */
    private function items(array $groups): array
    {
        $out = [];
        foreach ($groups as $group => $items) {
            foreach ($items as $tag => $label) {
                $out[] = ['tag' => $tag, 'label' => $label, 'group' => $group, 'block' => $this->isBlock($tag)];
            }
        }

        return $out;
    }

    public function isBlock(string $tag): bool
    {
        return in_array($tag, self::BLOCKS, true);
    }
}
