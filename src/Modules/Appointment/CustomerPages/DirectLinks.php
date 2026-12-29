<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\CustomerPages;

use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Enums\BookingStatus;
use MinPin\Modules\Appointment\SettingsAdapter;

/**
 * Decides what a direct link shows or does.
 *
 * Only a POST cancels. Mail programs and scanners open the links of emails in advance, with GET;
 * a GET of any link, the cancelling one included, changes nothing. A POST made by another site
 * would need the token of the booking, which only its customer has.
 */
final class DirectLinks
{
    /** @param \Closure(int, string): bool $cancel see BookingCanceller::cancel() */
    public function __construct(
        private readonly LinkedBooking $linked,
        private readonly CancelPolicy $policy,
        private readonly \Closure $cancel,
        private readonly SettingsAdapter $settings,
        private readonly BookingView $view,
    ) {
    }

    public function answer(DirectLink $link, string $method, int $visitId = 0): LinkAnswer
    {
        $booking = $this->linked->of($link);
        if ($booking === null) {
            return self::notFound();
        }
        if ($this->linked->isExpired($booking)) {
            return LinkAnswer::page(
                __('This link has expired', 'minpin'),
                self::text(__('Links to a booking work for 90 days after the visit. Please contact us if you need its details.', 'minpin')),
                status: 410,
            );
        }

        return match ($link->action) {
            DirectLink::CANCEL         => $this->cancel($link, $booking, $method),
            DirectLink::CANCEL_PAGE    => $this->cancelPage($booking),
            DirectLink::CANCELLED_PAGE => $this->cancelledPage($booking),
            DirectLink::CALENDAR_FILE  => $this->calendarFile($booking, $visitId),
            default                    => LinkAnswer::page(
                __('Reservation Received', 'minpin'),
                self::shortcode(Shortcodes::RECEIVED),
                $this->settings->getReceivedPageId(),
                self::shortcode(Shortcodes::RECEIVED),
            ),
        };
    }

    /** The same answer whatever is wrong with the link: it does not tell which bookings exist. */
    private static function notFound(): LinkAnswer
    {
        return LinkAnswer::page(
            __('Booking not found', 'minpin'),
            self::text(__('We could not find this booking. The link may be incomplete or out of date. Please open it from the email again or contact us.', 'minpin')),
            status: 404,
        );
    }

    private function cancel(DirectLink $link, Booking $booking, string $method): LinkAnswer
    {
        $isCancelled = $booking->getStatus() === BookingStatus::Cancelled;
        if ($method === 'POST' && !$isCancelled) {
            $isCancelled = ($this->cancel)($link->id, $link->uid)
                // Another click was faster.
                || $this->linked->of($link)?->getStatus() === BookingStatus::Cancelled;
        }

        return LinkAnswer::redirect(DirectLink::url(
            $method === 'POST' && $isCancelled ? DirectLink::CANCELLED_PAGE : DirectLink::CANCEL_PAGE,
            $link->id,
            $link->uid,
        ));
    }

    private function cancelPage(Booking $booking): LinkAnswer
    {
        $title  = __('Cancel booking', 'minpin');
        $pageId = $this->settings->getCancellationPageId();
        if ($booking->getStatus() === BookingStatus::Cancelled) {
            $reason = (string) $booking->getCancellation()?->reasonForCustomer();

            return LinkAnswer::page(
                $title,
                self::text(__('This booking is already cancelled.', 'minpin'))
                    /* translators: %s: why the booking was cancelled. */
                    . ($reason !== '' ? self::text(sprintf(__('Reason: %s', 'minpin'), $reason)) : ''),
                $pageId,
            );
        }
        if ($this->policy->isTooLate($booking)) {
            return LinkAnswer::page(
                $title,
                self::text(sprintf(
                    /* translators: %s: date and time. */
                    __('This booking could be cancelled online until %s. To cancel it now, please contact us.', 'minpin'),
                    $this->view->moment($this->policy->until($booking->getReservations())),
                )),
                $pageId,
            );
        }
        if (!$this->policy->allows($booking)) {
            return LinkAnswer::page($title, self::text(__('This booking can no longer be cancelled online. Please contact us.', 'minpin')), $pageId);
        }
        $button = self::shortcode(Shortcodes::CANCEL_BUTTON);

        return LinkAnswer::page($title, self::shortcode(Shortcodes::DETAILS) . "\n\n" . $button, $pageId, $button);
    }

    private function cancelledPage(Booking $booking): LinkAnswer
    {
        $title  = __('Booking cancelled', 'minpin');
        $pageId = $this->settings->getCancelledPageId();

        return $booking->getStatus() === BookingStatus::Cancelled
            ? LinkAnswer::page($title, self::text(__('Your booking has been cancelled.', 'minpin')), $pageId, '')
            : LinkAnswer::page($title, self::text(__('This booking is not cancelled. Please contact us.', 'minpin')), $pageId);
    }

    private function calendarFile(Booking $booking, int $visitId): LinkAnswer
    {
        $calendar = $this->view->calendar($booking, $visitId);

        return $calendar === null
            ? self::notFound()
            : LinkAnswer::file($calendar->file((string) wp_parse_url(home_url(), PHP_URL_HOST), new \DateTimeImmutable('now')));
    }

    private static function shortcode(string $name): string
    {
        return '[' . $name . ']';
    }

    /**
     * The text becomes the content of a page, where WordPress runs shortcodes, and the reason in it may be
     * the customer's own words. Hexadecimal, and no
     * entities of the customer: WordPress turns &#91; back into a bracket.
     */
    private static function text(string $text): string
    {
        return '<p>' . strtr(esc_html(str_replace('&', '&amp;', $text)), ['[' => '&#x5B;', ']' => '&#x5D;']) . '</p>';
    }
}
