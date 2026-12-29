<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails;

/**
 * Standard subject, heading and text of every email, as plain text.
 * The cancel link is left out: it becomes a button.
 */
final class StandardEmailTexts
{
    /** What the owner wrote in the service for its customers; no gap when there is nothing. */
    private const NOTICES = ['{notification_notice_1}', '{notification_notice_2}'];

    /**
     * An own notification starts with the words of the closest email of MinPin.
     *
     * @return array{subject: string, heading: string, text: string}
     */
    public function of(EmailDefinition $email): array
    {
        $key = $email->custom === null ? $email->key : match ("{$email->audience} {$email->custom->event}") {
            'customer confirmed'                    => 'customer_approved_booking',
            'customer changed'                      => EmailCatalog::CHANGED,
            'customer cancelled'                    => 'customer_cancelled_booking',
            'customer before'                       => EmailCatalog::REMINDER,
            'customer after'                        => EmailCatalog::FOLLOW_UP,
            'employee booked', 'employee confirmed' => 'employee_new_booking',
            'employee changed'                      => 'employee_changed_booking',
            'employee cancelled'                    => 'employee_cancelled_booking',
            default                                 => $email->key,
        };

        return [
            'subject' => $this->subject($key),
            'heading' => $this->heading($key),
            'text'    => $email->channel === NotificationChannels::EMAIL ? $this->withAddons($key, $this->text($key, $email->audience)) : $this->message($key, $email->audience),
        ];
    }

    /** The tags of add-ons come right after the visits. */
    private function withAddons(string $key, string $text): string
    {
        $tags = array_map(static fn (string $tag): string => '{' . $tag . '}', (new AddonEmailTags())->ofStandardText($key));

        return $tags === [] ? $text : str_replace('{reservations_details}', implode("\n\n", ['{reservations_details}', ...$tags]), $text);
    }

    /** For a channel with short messages. */
    private function message(string $key, string $audience): string
    {
        return implode("\n", [
            ...($audience === 'customer' ? ['{site_title}'] : []),
            $this->heading($key),
            ...($key === EmailCatalog::FOLLOW_UP ? [] : ['{reservations_details}']),
            ...($audience === 'customer' ? [] : [
                __('Client: {customer_name}', 'minpin'),
                __('Status: {booking_status}', 'minpin'),
            ]),
        ]);
    }

    public function subject(string $key): string
    {
        return match ($key) {
            'customer_new_booking',
            'customer_approved_payment' => __('{site_title} - Booking #{booking_id}', 'minpin'),
            // The inbox itself says what happened: these all come about one booking.
            'customer_pending_booking',
            'customer_approved_booking',
            EmailCatalog::CHANGED,
            'customer_cancelled_booking',
            'admin_cancelled_booking' => '{site_title} - ' . $this->heading($key),
            'admin_new_booking',
            'admin_approved_booking'  => __('{site_title} - New Booking #{booking_id}', 'minpin'),
            'admin_pending_booking'   => __('{site_title} - Confirm New Booking #{booking_id}', 'minpin'),
            EmailCatalog::REMINDER,
            EmailCatalog::REMINDER_2,
            EmailCatalog::REMINDER_3  => __('{site_title} - Your visit on {reservation_date}', 'minpin'),
            EmailCatalog::FOLLOW_UP   => __('{site_title} - Thank you for your visit', 'minpin'),
            'employee_new_booking'       => __('{site_title} - New visit on {reservation_date}', 'minpin'),
            'employee_changed_booking'   => __('{site_title} - Updated visit on {reservation_date}', 'minpin'),
            'employee_cancelled_booking' => __('{site_title} - Cancelled visit on {reservation_date}', 'minpin'),
            EmailCatalog::ACCOUNT     => '{site_title} - ' . __('Your account details', 'minpin'),
            // The owner's own notifications.
            default                   => __('{site_title} - Booking #{booking_id}', 'minpin'),
        };
    }

    public function heading(string $key): string
    {
        return match ($key) {
            'customer_new_booking',
            'customer_approved_payment'  => __('Booking #{booking_id}', 'minpin'),
            'customer_pending_booking'   => __('Booking #{booking_id} has been received', 'minpin'),
            'customer_approved_booking'  => __('Booking #{booking_id} is approved', 'minpin'),
            EmailCatalog::CHANGED        => __('Booking #{booking_id} has changed', 'minpin'),
            'customer_cancelled_booking',
            'admin_cancelled_booking'    => __('Booking #{booking_id} is canceled', 'minpin'),
            'admin_new_booking',
            'admin_approved_booking'     => __('New Booking #{booking_id}', 'minpin'),
            'admin_pending_booking'      => __('Confirm New Booking #{booking_id}', 'minpin'),
            EmailCatalog::REMINDER,
            EmailCatalog::REMINDER_2,
            EmailCatalog::REMINDER_3     => __('Your visit is coming up', 'minpin'),
            EmailCatalog::FOLLOW_UP      => __('Thank you for your visit', 'minpin'),
            'employee_new_booking'       => __('You have a new visit', 'minpin'),
            'employee_changed_booking'   => __('Your visit is updated', 'minpin'),
            'employee_cancelled_booking' => __('This visit is off your schedule', 'minpin'),
            EmailCatalog::ACCOUNT        => __('Your account details', 'minpin'),
            default                      => __('Booking #{booking_id}', 'minpin'),
        };
    }

    /** Paragraphs are separated by an empty line. */
    public function text(string $key, string $audience = 'customer'): string
    {
        return implode("\n\n", $this->paragraphs($key, $audience));
    }

    /** @return list<string> */
    private function paragraphs(string $key, string $audience): array
    {
        return match ($key) {
            'customer_new_booking' => [
                __('Dear {customer_name},', 'minpin'),
                __('Your appointment has been booked.', 'minpin'),
                __('Scheduled services:', 'minpin'),
                '{reservations_details}',
                ...self::NOTICES,
                $this->totalPrice(),
                __('See you soon.', 'minpin'),
            ],
            'customer_pending_booking' => [
                __('Dear {customer_name},', 'minpin'),
                __('Your appointment booking request #{booking_id} is waiting for our confirmation.', 'minpin'),
                __('Requested services:', 'minpin'),
                '{reservations_details}',
                $this->totalPrice(),
                '{payment_instructions}',
                __('Stay in touch.', 'minpin'),
            ],
            'customer_approved_booking' => [
                __('Dear {customer_name},', 'minpin'),
                __('We have confirmed your appointment booking request #{booking_id}.', 'minpin'),
                __('Scheduled services:', 'minpin'),
                '{reservations_details}',
                ...self::NOTICES,
                $this->totalPrice(),
                __('Thank you and see you soon.', 'minpin'),
            ],
            'customer_approved_payment' => [
                __('Dear {customer_name},', 'minpin'),
                __('Your appointment has been booked.', 'minpin'),
                __('Scheduled services:', 'minpin'),
                '{reservations_details}',
                ...self::NOTICES,
                ...$this->paymentParagraphs(),
                __('See you soon.', 'minpin'),
            ],
            EmailCatalog::CHANGED => [
                __('Dear {customer_name},', 'minpin'),
                __('Something in your booking has changed. This is how it is now:', 'minpin'),
                '{reservations_details}',
                ...self::NOTICES,
                __('If this does not suit you, let us know.', 'minpin'),
            ],
            'customer_cancelled_booking' => [
                __('Dear {customer_name},', 'minpin'),
                __('Your appointment has been canceled.', 'minpin'),
                __('Canceled services:', 'minpin'),
                '{reservations_details}',
                __('Let us know if we can do anything else for you.', 'minpin'),
            ],
            'admin_new_booking' => [
                __('Dear Administrator,', 'minpin'),
                __('You got a new confirmed appointment booking.', 'minpin'),
                '{booking_edit_link}',
                __('Scheduled services:', 'minpin'),
                '{reservations_details}',
                ...$this->clientParagraphs(),
                $this->totalPrice(),
            ],
            'admin_pending_booking' => [
                __('Dear Administrator,', 'minpin'),
                __('New appointment booking request #{booking_id} is waiting for your confirmation.', 'minpin'),
                '{booking_edit_link}',
                __('Requested services:', 'minpin'),
                '{reservations_details}',
                ...$this->clientParagraphs(),
                $this->totalPrice(),
            ],
            'admin_approved_booking' => [
                __('Dear Administrator,', 'minpin'),
                __('You got a new confirmed appointment booking.', 'minpin'),
                '{booking_edit_link}',
                __('Scheduled services:', 'minpin'),
                '{reservations_details}',
                ...$this->clientParagraphs(),
                ...$this->paymentParagraphs(),
            ],
            'admin_cancelled_booking' => [
                __('Dear Administrator,', 'minpin'),
                __('Booking is canceled by the customer.', 'minpin'),
                '{cancellation_reason}',
                '{booking_edit_link}',
                __('Canceled services:', 'minpin'),
                '{reservations_details}',
                ...$this->clientParagraphs(),
            ],
            EmailCatalog::REMINDER,
            EmailCatalog::REMINDER_2,
            EmailCatalog::REMINDER_3 => [
                __('Dear {customer_name},', 'minpin'),
                __('This is a reminder of your upcoming visit.', 'minpin'),
                '{reservations_details}',
                ...self::NOTICES,
                __('See you soon.', 'minpin'),
            ],
            EmailCatalog::FOLLOW_UP => [
                __('Dear {customer_name},', 'minpin'),
                __('Thank you for visiting us. We hope you liked it.', 'minpin'),
                __('We would be glad to know what you think.', 'minpin'),
                __('See you again soon.', 'minpin'),
            ],
            'employee_new_booking' => [
                __('Dear {employee_name},', 'minpin'),
                __('You have a new visit.', 'minpin'),
                ...$this->employeeParagraphs(),
            ],
            'employee_changed_booking' => [
                __('Dear {employee_name},', 'minpin'),
                __('This is how your visit looks now:', 'minpin'),
                ...$this->employeeParagraphs(),
            ],
            'employee_cancelled_booking' => [
                __('Dear {employee_name},', 'minpin'),
                __('It was cancelled or given to somebody else:', 'minpin'),
                '{reservations_details}',
                __('Client: {customer_name}', 'minpin') . "\n" . __('Booking #{booking_id}', 'minpin'),
            ],
            EmailCatalog::ACCOUNT => [
                __('Dear {customer_name},', 'minpin'),
                __('We’ve created an account for you on {site_title}. You can see your bookings there.', 'minpin'),
                '{customer_account_setup_link}',
                __('The link works for one day. Later, use “Lost your password?” on the sign-in page.', 'minpin'),
                __('Sign in with this email address: {customer_email}', 'minpin')
                    . "\n" . __('Your account page: {customer_account_link}', 'minpin'),
            ],
            // The owner's own notifications: something to start from.
            default => match ($audience) {
                'employee' => [__('Dear {employee_name},', 'minpin'), ...$this->employeeParagraphs()],
                'customer' => [__('Dear {customer_name},', 'minpin'), '{reservations_details}'],
                default    => [__('Dear Administrator,', 'minpin'), '{reservations_details}', __('Status: {booking_status}', 'minpin'), ...$this->clientParagraphs(), '{booking_edit_link}'],
            },
        };
    }

    private function totalPrice(): string
    {
        return __('Total price', 'minpin') . ': {booking_total_price}';
    }

    /** @return list<string> */
    private function employeeParagraphs(): array
    {
        return [
            '{reservations_details}',
            __('Client: {customer_name}', 'minpin')
                . "\n" . __('Booking #{booking_id}', 'minpin')
                . "\n" . __('Status: {booking_status}', 'minpin'),
            '{booking_edit_link}',
        ];
    }

    /** @return list<string> */
    private function clientParagraphs(): array
    {
        return [
            __('Client:', 'minpin') . "\n{customer_name}\n{customer_email}\n{customer_phone}",
            __('Booking notes', 'minpin') . ":\n{customer_notes}",
        ];
    }

    /** @return list<string> */
    private function paymentParagraphs(): array
    {
        return [
            __('Cost and payment information', 'minpin') . ':',
            $this->totalPrice()
                . "\n" . __('Already paid', 'minpin') . ': {booking_already_paid}'
                . "\n" . __('Left to pay', 'minpin') . ': {booking_left_to_pay}',
            '{booking_payments}',
        ];
    }
}
