<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\CustomerPages;

use MinPin\Modules\Appointment\CustomerAccount\CustomerBookings;
use MinPin\Modules\Appointment\Entities\Booking;

/**
 * What [minpin_customer_account] shows: the login form or, to a signed-in customer, the profile,
 * the bookings or one booking. Cancelling goes through the page of the cancel link.
 */
final class AccountContent
{
    public function __construct(
        private readonly CustomerBookings $bookings,
        private readonly BookingView $view,
        private readonly CancelPolicy $policy,
        private readonly AccountAddresses $addresses,
    ) {
    }

    public function render(): string
    {
        $userId = get_current_user_id();
        if ($userId === 0) {
            return Template::render('login', [
                'account_url' => $this->addresses->account(),
                // phpcs:ignore WordPress.Security.NonceVerification -- Only shows a message.
            'is_failed'   => isset($_GET[AccountAddresses::LOGIN_FAILED]),
            ]);
        }

        $view = $this->addresses->view();
        $menu = Template::render('account-menu', [
            'view'         => $view,
            'account_url'  => $this->addresses->account(),
            'bookings_url' => $this->addresses->bookings(),
            'logout_url'   => wp_logout_url($this->addresses->account()),
        ]);

        return $menu . match ($view) {
            'booking'  => $this->booking($userId),
            'bookings' => $this->list($userId),
            default    => $this->profile($userId),
        };
    }

    private function profile(int $userId): string
    {
        $customer = $this->bookings->customer($userId);

        return $customer === null ? $this->list($userId) : Template::render('account-profile', [
            'name'         => $customer->getDisplayName(),
            'email'        => (string) $customer->getEmail(),
            'phone'        => (string) $customer->getPhone(),
            'total'        => $this->bookings->total($userId),
            'bookings_url' => $this->addresses->bookings(),
        ]);
    }

    private function list(int $userId): string
    {
        $lists = [
            'upcoming' => $this->bookings->upcoming($userId, $this->addresses->listPage('upcoming')),
            'past'     => $this->bookings->past($userId, $this->addresses->listPage('past')),
        ];
        $pages = ['upcoming' => $lists['upcoming']['page'], 'past' => $lists['past']['page']];

        $sections = [];
        foreach ($lists as $name => $list) {
            // Each list keeps the page of the other one.
            $link = fn (int $page): string => $page < 1 || $page > $list['pages']
                ? ''
                : $this->addresses->bookings(...array_values([...$pages, $name => $page])) . '#minpin-bookings-' . $name;

            $sections[$name] = [
                'items' => array_map(fn (Booking $booking): array => $this->view->summary($booking) + [
                    'url'        => $this->addresses->booking((int) $booking->getId()),
                    'cancel_url' => $this->cancelUrl($booking),
                ], $list['items']),
                'total'    => $list['total'],
                'page'     => $list['page'],
                'pages'    => $list['pages'],
                'prev_url' => $link($list['page'] - 1),
                'next_url' => $link($list['page'] + 1),
            ];
        }

        return Template::render('account-bookings', ['sections' => $sections]);
    }

    /** A missing booking and a booking of somebody else give the same page. */
    private function booking(int $userId): string
    {
        $booking = $this->bookings->find($userId, $this->addresses->bookingId());

        return Template::render('account-booking', [
            'details'      => $booking !== null ? Template::render('booking-details', $this->view->details($booking)) : '',
            'cancel_url'   => $booking !== null ? $this->cancelUrl($booking) : '',
            'bookings_url' => $this->addresses->bookings(),
        ]);
    }

    /** '' when the customer cannot cancel the booking. */
    private function cancelUrl(Booking $booking): string
    {
        return $this->policy->allows($booking)
            ? DirectLink::url(DirectLink::CANCEL_PAGE, (int) $booking->getId(), $booking->getUid())
            : '';
    }
}
