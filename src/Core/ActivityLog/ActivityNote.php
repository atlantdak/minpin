<?php

declare(strict_types=1);

namespace MinPin\Core\ActivityLog;

use MinPin\Modules\Appointment\Enums\BookingStatus;
use MinPin\Modules\Appointment\Payments\Methods\PaymentMethods;
use MinPin\WordPress\Emails\EmailCatalog;
use MinPin\WordPress\Format\PriceFormatter;

/**
 * What happened, as a code and its values. The log keeps these, and the words are chosen when the
 * row is shown, in the language of the person who reads it. Rows written before have only a text.
 */
final class ActivityNote implements \Stringable
{
    /** @param array<string, string|int> $params */
    public function __construct(
        private readonly string $code,
        private readonly array $params = [],
    ) {
    }

    /** @return array{code: string, params: array<string, string|int>} */
    public function toArray(): array
    {
        return ['code' => $this->code, 'params' => $this->params];
    }

    /**
     * The words for a stored row; an older row, or one with an unknown code, gives its own text.
     *
     * @param array<string, mixed> $row
     */
    public static function textOf(array $row): string
    {
        $values = json_decode((string) ($row['new_values'] ?? ''), true);
        $note   = is_array($values) && is_array($values['note'] ?? null) ? $values['note'] : [];
        $params = is_array($note['params'] ?? null) ? array_filter($note['params'], 'is_scalar') : [];

        return (new self((string) ($note['code'] ?? ''), $params))->words() ?? (string) ($row['description'] ?? '');
    }

    public function text(): string
    {
        return $this->words() ?? $this->code;
    }

    public function __toString(): string
    {
        return $this->text();
    }

    private function words(): ?string
    {
        return match ($this->code) {
            /* translators: %s: name of the email. */
            'email_no_recipients'   => $this->fill(__('"%s" email will not be sent: there are no recipients.', 'minpin'), 'email'),
            /* translators: %s: name of the email. */
            'email_sent_admin'      => $this->fill(__('"%s" email was sent to admin.', 'minpin'), 'email'),
            /* translators: %s: name of the email. */
            'email_sent_customer'   => $this->fill(__('"%s" email was sent to customer.', 'minpin'), 'email'),
            /* translators: %s: name of the email. */
            'email_failed_admin'    => $this->fill(__('"%s" mail sending to admin is failed.', 'minpin'), 'email'),
            /* translators: %s: name of the email. */
            'email_failed_customer' => $this->fill(__('"%s" mail sending to customer is failed.', 'minpin'), 'email'),
            /* translators: %s: name of the email. */
            'email_sent_employee'   => $this->fill(__('"%s" email was sent to the employee.', 'minpin'), 'email'),
            /* translators: %s: name of the email. */
            'email_failed_employee' => $this->fill(__('"%s" email could not be sent to the employee.', 'minpin'), 'email'),
            /* translators: %s: name of the email. */
            'email_sent_copy'       => $this->fill(__('A copy of the "%s" email was sent to the additional recipients.', 'minpin'), 'email'),
            /* translators: %s: name of the email. */
            'email_failed_copy'     => $this->fill(__('A copy of the "%s" email could not be sent to the additional recipients.', 'minpin'), 'email'),
            /* translators: %s: name of the email. */
            'email_resent_customer' => $this->fill(__('"%s" email was sent to customer again.', 'minpin'), 'email'),
            /* translators: %s: name of the email. */
            'email_sent_address'    => $this->fill(__('"%s" email was sent to the addresses in its settings.', 'minpin'), 'email'),
            /* translators: %s: name of the email. */
            'email_failed_address'  => $this->fill(__('"%s" email could not be sent to the addresses in its settings.', 'minpin'), 'email'),
            /* translators: %1$s: name of the notification, %2$s: how it is sent, e.g. "SMS". */
            'channel_sent'          => $this->fill(__('"%1$s" was handed over for sending: %2$s.', 'minpin'), 'email', 'channel'),
            /* translators: %1$s: name of the notification, %2$s: how it is sent, e.g. "SMS". */
            'channel_failed'        => $this->fill(__('"%1$s" could not be sent: %2$s.', 'minpin'), 'email', 'channel'),
            /* translators: %s: name of the email. */
            'email_attachment_failed' => $this->fill(__('A file could not be attached to the "%s" email, so it goes without it.', 'minpin'), 'email'),

            'booking_created'               => __('Booking created', 'minpin'),
            'booking_updated'               => __('Booking updated', 'minpin'),
            'booking_cancelled_by_customer' => __('Booking cancelled by the customer from the email link', 'minpin'),
            /* translators: %1$s: start time, %2$s: end time. */
            'booked_over_break'             => $this->fill(__('Visit booked during the employee’s break (%1$s–%2$s)', 'minpin'), 'start', 'end'),
            /* translators: %1$s: start time, %2$s: end time. */
            'booked_over_lunch'             => $this->fill(__('Visit booked during the employee’s lunch (%1$s–%2$s)', 'minpin'), 'start', 'end'),
            /* translators: %s: coupon code. */
            'coupon_over_limit'             => $this->fill(__('Coupon %s was used once more than its limit allows', 'minpin'), 'coupon'),

            'payment_confirmed_booking' => __('Confirmed: the payment was received', 'minpin'),
            'payment_hold_confirmed_booking' => __('Confirmed: the money is held on the customer’s card. Take it after the visit, on the page of the booking.', 'minpin'),
            /* translators: %1$s: payment number, %2$s: amount with the currency, %3$s: date and time. */
            'payment_hold_ending'       => $this->fill(__('Payment #%1$s: the hold of %2$s ends on %3$s. Take the money before that, or it goes back to the customer.', 'minpin'), 'payment', 'held', 'ends'),
            /* translators: %1$s: payment number, %2$s: amount taken, %3$s: amount that was held. */
            'payment_hold_captured'     => $this->fill(__('Payment #%1$s: %2$s of the %3$s on hold was taken.', 'minpin'), 'payment', 'amount', 'held'),
            /* translators: %1$s: payment number, %2$s: amount with the currency. */
            'payment_hold_released'     => $this->fill(__('Payment #%1$s: the hold of %2$s has ended and the customer has the money back. Nothing was received.', 'minpin'), 'payment', 'held'),
            /* translators: %1$s: payment number, %2$s: amount, %3$s: status of the booking. */
            'payment_hold_for_closed'   => $this->fill(__('Payment #%1$s: %2$s is held for a booking that is already closed (%3$s). Release the money, or restore the booking by hand.', 'minpin'), 'payment', 'amount', 'status'),
            /* translators: %s: payment method, like "Pay on site". */
            'payment_promised'          => $this->fill(__('The customer will pay without the site (%s). The booking keeps its time and waits for you: confirm it, or record the payment.', 'minpin'), 'method'),
            /* translators: %1$s: payment number, %2$s: amount with the currency, %3$s: payment method. */
            'payment_recorded'          => $this->fill(__('Payment #%1$s recorded by hand: %2$s, %3$s', 'minpin'), 'payment', 'amount', 'method'),
            /* translators: %1$s: number of the wrong record, %2$s: number of the new one, %3$s: amount with the currency, %4$s: payment method. */
            'payment_corrected'         => $this->fill(__('Payment #%1$s was recorded by mistake and is replaced by #%2$s: %3$s, %4$s', 'minpin'), 'old', 'payment', 'amount', 'method'),
            /* translators: %1$s: payment number, %2$s: amount with the currency. */
            'payment_record_cancelled'  => $this->fill(__('The record of payment #%1$s (%2$s) was cancelled: it was a mistake', 'minpin'), 'payment', 'amount'),
            'payment_no_gateway'        => __('No online payment method is active, so the booking waits for your confirmation.', 'minpin'),
            'payment_expired'           => __('Cancelled: it was not paid in time. The customer was not notified.', 'minpin'),
            /* translators: %1$s: paid amount, %2$s: required amount, %3$s: currency code. */
            'payment_partial'           => $this->fill(__('Only %1$s of %2$s %3$s was paid in time. Decide by hand: collect the rest, or cancel and refund.', 'minpin'), 'paid', 'required', 'currency'),
            /* translators: %1$s: paid amount, %2$s: price of the booking, %3$s: currency code. */
            'payment_exceeds_total'     => $this->fill(__('The customer paid more than the booking costs: %1$s of %2$s %3$s. Refund the difference.', 'minpin'), 'paid', 'total', 'currency'),
            /* translators: %1$s: payment number, %2$s: amount, %3$s: status of the booking. */
            'payment_for_closed'        => $this->fill(__('Payment #%1$s of %2$s was received for a booking that is already closed (%3$s). Refund it, or restore the booking by hand.', 'minpin'), 'payment', 'amount', 'status'),
            /* translators: %1$s: payment gateway, %2$s: kind of the event, %3$s: amount, %4$s: payment number, %5$s: fields that differ. */
            'payment_mismatch'          => $this->fill(__('%1$s reported %2$s (%3$s) for payment #%4$s, but it does not match this payment (%5$s). Nothing was changed: check it at the gateway.', 'minpin'), 'gateway', 'event', 'amount', 'payment', 'fields'),
            /* translators: %1$s: amount with the currency, %2$s: payment number. */
            'refund_issued'             => $this->fill(__('%1$s of payment #%2$s was refunded.', 'minpin'), 'amount', 'payment'),
            /* translators: %1$s: amount with the currency, %2$s: payment number. */
            'refund_closed_booking'     => $this->fill(__('%1$s of payment #%2$s was refunded. Everything paid went back, so the booking became Refunded and its time is free.', 'minpin'), 'amount', 'payment'),
            /* translators: %1$s: amount with the currency, %2$s: payment number. */
            'refund_kept_booking'       => $this->fill(__('%1$s of payment #%2$s was refunded. Everything paid went back, but the booking was kept.', 'minpin'), 'amount', 'payment'),
            /* translators: %1$s: amount, %2$s: payment gateway. */
            'refunded_at_gateway'       => $this->fill(__('%1$s was refunded at %2$s, outside this site.', 'minpin'), 'amount', 'gateway'),
            /* translators: %1$s: amount, %2$s: payment gateway. */
            'refund_failed'             => $this->fill(__('The refund of %1$s failed at %2$s: the customer did not get the money back.', 'minpin'), 'amount', 'gateway'),

            /* translators: %1$s: payment number, %2$s: payment method. */
            'payment_voided_here'       => $this->fill(__('Payment #%1$s was voided on this site only. If the customer still completes it at %2$s, the money will arrive and be recorded.', 'minpin'), 'payment', 'gateway'),

            /* translators: %1$s: number of services, %2$s: number of employees, %3$s: number of locations. */
            'set_up'               => $this->fill(__('Set up from a file. Services: %1$s, employees: %2$s, locations: %3$s', 'minpin'), 'services', 'employees', 'locations'),
            /* translators: %1$s: name of another booking plugin, %2$s: number of customers, %3$s: number of bookings. */
            'imported'             => $this->fill(__('Moved from %1$s. Customers: %2$s, bookings: %3$s', 'minpin'), 'plugin', 'customers', 'bookings'),
            'account_created'      => __('An account was created for the customer', 'minpin'),
            /* translators: %1$s: number of the WordPress user, %2$s: number of the employee. */
            'account_linked'       => $this->fill(__('WordPress user #%1$s linked to employee #%2$s', 'minpin'), 'user', 'employee'),
            /* translators: %1$s: number of the WordPress user, %2$s: number of the employee. */
            'account_unlinked'     => $this->fill(__('WordPress user #%1$s unlinked from employee #%2$s', 'minpin'), 'user', 'employee'),
            /* translators: %1$s: number of the WordPress user, %2$s: number of the employee. */
            'account_user_deleted' => $this->fill(__('WordPress user #%1$s was deleted; unlinked from employee #%2$s', 'minpin'), 'user', 'employee'),

            default => null,
        };
    }

    private function fill(string $text, string ...$names): string
    {
        return vsprintf($text, array_map($this->value(...), $names));
    }

    /** "25.00 EUR" of the log as the site writes prices. */
    private static function price(string $amount): string
    {
        return preg_match('/^(-?\d+(?:\.\d+)?) ([A-Z]{3})$/D', $amount, $parts) === 1
            ? PriceFormatter::text((float) $parts[1], PriceFormatter::inCurrency($parts[2]))
            : $amount;
    }

    private function value(string $name): string
    {
        $value = (string) ($this->params[$name] ?? '');

        return match ($name) {
            'email'  => (new EmailCatalog())->get($value)->label ?? $value,
            'method', 'gateway' => PaymentMethods::nameOf($value),
            'status' => BookingStatus::tryFrom($value)?->label() ?? $value,
            'ends'   => $value !== '' ? (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone(wp_timezone_string()))->format('Y-m-d H:i') : '',
            'amount', 'held' => self::price($value),
            default  => $value,
        };
    }
}
