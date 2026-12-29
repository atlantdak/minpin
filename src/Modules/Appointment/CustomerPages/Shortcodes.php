<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\CustomerPages;

use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Entities\Cancellation;
use MinPin\Modules\Appointment\Enums\BookingStatus;
use MinPin\Modules\Appointment\Enums\CancelReason;

/**
 * The shortcodes of the customer pages. The first three show the booking of the signed link the
 * visitor came with, and nothing without one.
 */
final class Shortcodes
{
    public const DETAILS       = 'minpin_booking_details';
    public const CANCEL_BUTTON = 'minpin_direct_link_booking_cancellation_link';
    public const RECEIVED      = 'minpin_reservation_received';
    public const ACCOUNT       = 'minpin_customer_account';

    /**
     * @param \Closure(): BookingView    $view
     * @param \Closure(): AccountContent $account
     */
    public function __construct(
        private readonly LinkedBooking $linked,
        private readonly CancelPolicy $policy,
        private readonly \Closure $view,
        private readonly \Closure $account,
    ) {
    }

    public function register(): void
    {
        $contents = [
            self::DETAILS       => $this->details(...),
            self::CANCEL_BUTTON => $this->cancelButton(...),
            self::RECEIVED      => $this->received(...),
            self::ACCOUNT       => fn (): string => ($this->account)()->render(),
        ];
        foreach ($contents as $name => $content) {
            add_shortcode($name, static fn (mixed $attributes): string => self::wrap($content(), $attributes, $name));
        }
    }

    public function details(): string
    {
        $booking = $this->linked->current();

        return $booking !== null ? $this->detailsOf($booking) : '';
    }

    public function cancelButton(): string
    {
        $booking = $this->linked->current();

        return $booking !== null && $this->policy->allows($booking)
            ? Template::render('cancel-button', [
                'action'      => DirectLink::url(DirectLink::CANCEL, (int) $booking->getId(), $booking->getUid()),
                'reasons'     => array_map(static fn (CancelReason $reason): array => ['value' => $reason->value, 'label' => $reason->label()], CancelReason::forCustomer()),
                'note_length' => Cancellation::NOTE_LENGTH,
            ])
            : '';
    }

    public function received(): string
    {
        $booking = $this->linked->current();
        if ($booking === null) {
            return '';
        }

        $message = match ($booking->getStatus()) {
            BookingStatus::Confirmed, BookingStatus::Completed => __('Thank you! Your booking is confirmed.', 'minpin'),
            BookingStatus::Pending, BookingStatus::OnHold, BookingStatus::Draft => __('Thank you! We have received your booking request.', 'minpin'),
            default => '',
        };

        return ($message !== '' ? '<p role="status">' . esc_html($message) . '</p>' : '') . $this->detailsOf($booking);
    }

    private function detailsOf(Booking $booking): string
    {
        return Template::render('booking-details', ($this->view)()->details($booking));
    }

    private static function wrap(string $html, mixed $attributes, string $name): string
    {
        if ($html === '') {
            return '';
        }
        wp_enqueue_style('minpin-customer-pages');

        $attributes = shortcode_atts(['html_id' => '', 'html_class' => ''], $attributes, $name);
        $id         = $attributes['html_id'] !== '' ? ' id="' . esc_attr($attributes['html_id']) . '"' : '';

        return '<div' . $id . ' class="' . esc_attr(trim('minpin-customer ' . $attributes['html_class'])) . '">' . $html . '</div>';
    }
}
