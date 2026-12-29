<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails;

use MinPin\Core\Payments\Payment;
use MinPin\WordPress\Admin\AdminAppUrl;

/** Tells the owner that money held on a customer's card is about to go back. Not one of the emails they edit. */
final class HoldEndingEmail
{
    /** @param string $until when the hold ends, UTC */
    public static function send(Payment $payment, string $until): bool
    {
        return (new EmailLocale())->run(static function () use ($payment, $until): bool {
            $booking = $payment->getModuleBookingId();
            $format  = get_option('date_format') . ' ' . get_option('time_format');

            return (new Mailer())->send(
                Mailer::adminEmail(),
                /* translators: %d: booking number. */
                sprintf(__('Take the held money for booking #%d', 'minpin'), $booking),
                '<p>' . esc_html(sprintf(
                    /* translators: 1: amount with the currency, 2: booking number, 3: date and time. */
                    __('The bank holds %1$s on the customer’s card for booking #%2$d until %3$s. If you do not take the money before that, it goes back to the customer.', 'minpin'),
                    $payment->getAmount()->format(),
                    $booking,
                    wp_date($format, (int) strtotime($until . ' UTC')),
                )) . '</p><p><a href="' . esc_url(AdminAppUrl::bookingDetail($booking)) . '">' . esc_html__('Open the booking', 'minpin') . '</a></p>',
            );
        });
    }
}
