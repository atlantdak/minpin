<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Entities;

use MinPin\Modules\Appointment\Enums\CancelledBy;
use MinPin\Modules\Appointment\Enums\CancelReason;

/** Who cancelled a booking and why. When is date_cancelled_gmt of the booking. */
final class Cancellation
{
    public const NOTE_LENGTH = 500;

    /**
     * @param ?int   $userId          the WordPress user, when staff cancelled
     * @param string $note            the reason in own words
     * @param bool   $isCustomerShown whether the customer sees the reason staff gave
     */
    public function __construct(
        public readonly CancelledBy $by,
        public readonly ?int $userId = null,
        public readonly ?CancelReason $reason = null,
        public readonly string $note = '',
        public readonly bool $isCustomerShown = false,
    ) {
    }

    /** Escaping a "<" may make the text longer than the column. */
    public static function cleanNote(string $note): string
    {
        return mb_substr(trim(sanitize_textarea_field($note)), 0, self::NOTE_LENGTH);
    }

    /** "Booked by mistake. Sorry!"; '' when no reason was given. */
    public function reasonText(): string
    {
        return implode('. ', array_filter([(string) $this->reason?->label(), $this->note], 'strlen'));
    }

    /** The same for the customer: what staff wrote only when staff chose to show it. */
    public function reasonForCustomer(): string
    {
        return $this->by !== CancelledBy::Staff || $this->isCustomerShown ? $this->reasonText() : '';
    }
}
