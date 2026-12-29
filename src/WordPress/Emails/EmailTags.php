<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails;

use MinPin\Core\Enums\PaymentStatus;
use MinPin\Core\Payments\OfflinePayments;
use MinPin\Core\Payments\Payment;
use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Entities\Reservation;
use MinPin\Modules\Appointment\Enums\CancelReason;
use MinPin\WordPress\Admin\AdminAppUrl;
use MinPin\WordPress\Emails\Design\BookingDetailsCard;
use MinPin\WordPress\Emails\Design\EmailRenderEnvironmentInterface;

/**
 * Values of the placeholders. Every value is HTML: names, prices and dates are escaped,
 * PlaceholderCatalog::BLOCKS and links have tags of their own.
 */
final class EmailTags
{
    /** Emails that may tell how the booking was paid. */
    private const WITH_PAYMENTS = [
        'customer_approved_payment', 'admin_approved_booking', 'admin_cancelled_booking',
        EmailCatalog::REMINDER, EmailCatalog::REMINDER_2, EmailCatalog::REMINDER_3,
    ];

    /** Whole sentences, each on lines of its own. */
    private const LONG = [
        'notification_notice_1', 'notification_notice_2', 'service_description', 'employee_bio', 'location_description',
    ];

    public function __construct(
        private readonly VisitTagValues $names,
        private readonly BookingDetailsCard $details,
        private readonly BookingLookups $lookups,
        private readonly CancelLinkInterface $cancelLink,
        private readonly EmailRenderEnvironmentInterface $site,
        private readonly EmailFormat $format = new EmailFormat(),
    ) {
    }

    /** @param string $tag name without braces, in any case; null: this email does not have it */
    public function value(Email $email, string $tag): ?string
    {
        $tag = strtolower($tag);
        if ($email->definition->audience === 'employee' && !in_array($tag, $email->definition->placeholders, true)) {
            return null;
        }

        return match ($tag) {
            'site_title' => esc_html($this->site->siteTitle()),
            'site_link'  => self::link($this->site->siteUrl(), $this->site->siteTitle()),
            default      => $email->account !== null
                ? $this->account($email->account, $tag)
                : $this->booking($email, $tag) ?? $this->visit($email, $tag) ?? (new AddonEmailTags())->value($email, $tag),
        };
    }

    private function account(NewAccount $account, string $tag): ?string
    {
        return match ($tag) {
            'customer_name'          => esc_html($account->name),
            'customer_email'         => esc_html($account->email),
            'customer_phone'         => esc_html($account->phone),
            'customer_account_link'  => esc_html($this->site->accountUrl()),
            // A link, never a password.
            'customer_account_setup_link' => self::link($account->setupUrl, __('Choose your password', 'minpin')),
            default                  => null,
        };
    }

    private function booking(Email $email, string $tag): ?string
    {
        $booking = $email->booking;
        $isAdmin = $email->definition->audience === 'admin';
        $isStaff = $email->definition->audience !== 'customer';

        return match ($tag) {
            'customer_name'           => esc_html($booking->getCustomerName()),
            'customer_email'          => esc_html($booking->getCustomerEmail()),
            'customer_phone'          => esc_html($booking->getCustomerPhone()),
            'customer_notes'          => esc_html($booking->getCustomerNotes()),
            'booking_id'              => (string) $booking->getId(),
            'booking_status'          => $isStaff ? esc_html($booking->getStatus()->label()) : null,
            'booking_date'            => $this->format->utcDate($booking->getDateCreatedGmt() ?: $booking->getCreatedAt()),
            'booking_total_price'     => $this->format->price((float) $booking->getTotal()->getAmount(), $booking->getCurrency()),
            'booking_already_paid'    => $this->format->price($this->paid($email), $booking->getCurrency()),
            'booking_left_to_pay'     => $this->format->price((float) $booking->getTotal()->getAmount() - $this->paid($email), $booking->getCurrency()),
            'booking_coupon_code'     => esc_html($this->couponCode($booking)),
            'booking_coupon_discount' => $this->format->price((float) $booking->getDiscount()->getAmount(), $booking->getCurrency()),
            'booking_edit_link'       => $isStaff ? $this->adminLink($email, __('Open in admin', 'minpin')) : null,
            'booking_payments'        => in_array($email->definition->key, self::WITH_PAYMENTS, true) ? $this->payments($email, $isAdmin) : null,
            'payment_instructions'    => $email->definition->key === 'customer_pending_booking' ? $this->instructions($email) : null,
            'cancellation_reason'     => $email->definition->key === 'admin_cancelled_booking' ? self::reason($email) : null,
            'reservations_details'    => $this->details->items($email->visits),
            'cancelation_details'     => $email->definition->hasButton() ? ($email->hasCancelLink() ? $this->cancellation($email) : '') : null,
            'booking_cancel_link'     => $email->definition->hasButton() ? ($email->hasCancelLink() ? esc_url($this->cancelUrl($email)) : '') : null,
            default                   => null,
        };
    }

    /** What the customer chose and wrote on the cancellation page; '' when they said nothing. */
    private static function reason(Email $email): string
    {
        $reason = $email->isSample
            ? CancelReason::forCustomer()[0]->label()
            : (string) $email->booking->getCancellation()?->reasonText();

        /* translators: %s: why the booking was cancelled. */
        return $reason === '' ? '' : nl2br(esc_html(sprintf(__('Reason: %s', 'minpin'), $reason)), false);
    }

    /** With several visits: the values of all, each once. */
    private function visit(Email $email, string $tag): ?string
    {
        if ($email->visits === []) {
            return in_array($tag, array_column((new PlaceholderCatalog())->visit(), 'tag'), true) ? '' : null;
        }
        $values = [];
        foreach ($email->visits as $visit) {
            $value = $this->names->forReservation($visit)['{' . $tag . '}'] ?? $this->times($visit, $tag, $email->booking->getCurrency());
            if ($value === null) {
                return null;
            }
            $values[] = $value;
        }

        return implode(
            in_array($tag, self::LONG, true) ? '<br>' : ', ',
            array_filter(array_unique($values), static fn (string $value): bool => $value !== ''),
        );
    }

    private function times(Reservation $visit, string $tag, string $currency): ?string
    {
        $start       = $visit->getStart()->getLocal();
        $end         = $visit->getEnd()->getLocal();
        $bufferStart = $visit->getBufferStart()->getLocal();
        $bufferEnd   = $visit->getBufferEnd()->getLocal();

        return match ($tag) {
            'reservation_date'           => $this->format->date($start),
            'reservation_time'           => $this->format->period($start, $end, ' - '),
            'reservation_buffer_time'    => $this->format->period($bufferStart, $bufferEnd, ' - '),
            'start_time'                 => $this->format->time($start),
            'end_time'                   => $this->format->time($end),
            'start_buffer_time'          => $this->format->time($bufferStart),
            'end_buffer_time'            => $this->format->time($bufferEnd),
            'reservation_price'          => $this->format->price((float) $visit->getPrice()->getAmount(), $currency),
            'reservation_clients_number' => (string) $visit->getCapacity(),
            default                      => null,
        };
    }

    private function paid(Email $email): float
    {
        return $email->isSample ? 0.0 : $this->lookups->netPaid((int) $email->booking->getId());
    }

    private function couponCode(Booking $booking): string
    {
        return $booking->getCouponCode() !== '' || !$booking->hasCoupon()
            ? $booking->getCouponCode()
            : $this->lookups->couponCode((int) $booking->getCouponId());
    }

    /** Completed payments only: the others tell nothing about how the booking was paid. */
    private function payments(Email $email, bool $isAdmin): string
    {
        $payments = $email->isSample ? [] : array_filter(
            $this->lookups->payments((int) $email->booking->getId()),
            static fn (Payment $payment): bool => $payment->getStatus() === PaymentStatus::Completed,
        );

        $lines = [];
        foreach ($payments as $payment) {
            $method = esc_html(__('Payment method', 'minpin') . ': ' . $this->lookups->paymentMethod($payment->getGateway()));
            if ($isAdmin) {
                $lines[] = esc_html(__('Payment ID', 'minpin') . ': ' . $payment->getId());
            }
            $lines[] = $method;
        }

        return implode('<br>', $lines);
    }

    /** Only for a customer who chose to pay later. */
    private function instructions(Email $email): string
    {
        foreach ($email->isSample ? [] : $this->lookups->payments((int) $email->booking->getId()) as $payment) {
            if (OfflinePayments::isPromise($payment)) {
                $method = $this->lookups->paymentMethod($payment->getGateway());

                return esc_html(__('Payment method', 'minpin') . ': ' . $method . ', ')
                    . $this->format->price((float) $payment->getAmount()->getAmount(), $payment->getAmount()->getCurrency())
                    . '<br>' . nl2br(esc_html($this->lookups->instructions($payment->getGateway())));
            }
        }

        return '';
    }

    private function cancellation(Email $email): string
    {
        // Booked, or written about, later than customers may cancel: the page behind the link would refuse.
        return $this->cancelLink->isOn() && ($email->isSample || $this->cancelLink->worksFor($email->booking))
            ? esc_html(__('Click the link below to cancel your booking.', 'minpin')) . '<br>'
                . self::link($this->cancelUrl($email), __('Cancel your booking', 'minpin'))
            : '';
    }

    /** The one of the sample leads to the site: there is nothing to cancel. */
    public function cancelUrl(Email $email): string
    {
        return $email->isSample ? $this->site->siteUrl() : $this->cancelLink->url($email->booking);
    }

    private function adminLink(Email $email, string $label): string
    {
        return self::link(
            $email->isSample ? AdminAppUrl::bookingList() : AdminAppUrl::bookingDetail((int) $email->booking->getId()),
            $label,
        );
    }

    private static function link(string $url, string $label): string
    {
        return '<a href="' . esc_url($url) . '">' . esc_html($label) . '</a>';
    }
}
