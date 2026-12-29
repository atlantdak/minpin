<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails;

use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Entities\Reservation;

/** One email to write: which one it is and the booking it is about. */
final class Email
{
    /**
     * @param list<Reservation> $visits the ones the email tells about
     * @param NewAccount|null $account only in the email about a new account
     * @param bool $isSample a made-up booking: a real one may have the same number
     * @param string $employeeAddress only in an email to an employee
     * @param bool $isCopy for the additional recipients: nothing in it acts for the customer
     * @param bool $isAgain sent again by hand, also while the email is switched off
     */
    private function __construct(
        public readonly EmailDefinition $definition,
        public readonly Booking $booking,
        public readonly array $visits,
        public readonly ?NewAccount $account = null,
        public readonly bool $isSample = false,
        public readonly string $employeeAddress = '',
        public readonly bool $isCopy = false,
        public readonly bool $isAgain = false,
    ) {
    }

    public static function aboutBooking(EmailDefinition $definition, Booking $booking, bool $isSample = false): self
    {
        return new self($definition, $booking, array_values($booking->getReservations()), isSample: $isSample);
    }

    /** @param list<Reservation> $visits */
    public static function aboutVisits(EmailDefinition $definition, Booking $booking, array $visits): self
    {
        return new self($definition, $booking, $visits);
    }

    public static function aboutVisit(EmailDefinition $definition, Booking $booking, Reservation $visit): self
    {
        return self::aboutVisits($definition, $booking, [$visit]);
    }

    public static function aboutAccount(EmailDefinition $definition, Booking $booking, NewAccount $account, bool $isSample = false): self
    {
        return new self($definition, $booking, [], $account, $isSample);
    }

    /** @param list<Reservation> $visits only theirs */
    public static function toEmployee(EmailDefinition $definition, Booking $booking, array $visits, string $address): self
    {
        return new self($definition, $booking, $visits, employeeAddress: $address);
    }

    public static function again(EmailDefinition $definition, Booking $booking): self
    {
        return new self($definition, $booking, array_values($booking->getReservations()), isAgain: true);
    }

    public function copy(): self
    {
        return new self($this->definition, $this->booking, $this->visits, $this->account, $this->isSample, $this->employeeAddress, isCopy: true);
    }

    /** The cancel button cancels the whole booking: it has no place in an email about a part of it. */
    public function isAboutWholeBooking(): bool
    {
        return count($this->visits) === count($this->booking->getReservations());
    }

    public function hasCancelLink(): bool
    {
        return $this->definition->hasButton() && !$this->isCopy;
    }
}
