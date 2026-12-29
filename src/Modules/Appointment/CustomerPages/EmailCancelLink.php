<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\CustomerPages;

use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\SettingsAdapter;
use MinPin\WordPress\Emails\CancelLinkInterface;

/** The link of emails to the cancel page, with the rule of that page. */
final class EmailCancelLink implements CancelLinkInterface
{
    private readonly CancelPolicy $policy;

    public function __construct(private readonly SettingsAdapter $settings)
    {
        $this->policy = new CancelPolicy($settings);
    }

    public function isOn(): bool
    {
        return $this->settings->isUserCanCancelBooking();
    }

    /** The visits alone decide: the email about a cancelled booking asks too. */
    public function worksFor(Booking $booking): bool
    {
        return $this->policy->isOpenFor($booking->getReservations());
    }

    public function until(array $visits): ?\DateTimeImmutable
    {
        return $this->policy->until($visits);
    }

    public function url(Booking $booking): string
    {
        return DirectLink::url(DirectLink::CANCEL_PAGE, (int) $booking->getId(), $booking->getUid());
    }
}
