<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails;

/**
 * One email or other notification: who gets it, when it goes out and what its texts may use.
 */
final class EmailDefinition
{
    public function __construct(
        /** e.g. 'customer_new_booking' */
        public readonly string $key,
        /** The name its options are saved under, e.g. 'customer_new_booking_email' */
        public readonly string $optionName,
        /** 'customer' | 'employee' | 'admin' | 'address': only the addresses in its settings */
        public readonly string $audience,
        public readonly string $label,
        /** @var list<'auto'|'manual'|'payment'> confirmation modes it is sent in */
        public readonly array $modes,
        /** @var array<string, string> 'auto'|'manual'|'payment'|'all' => text */
        public readonly array $when,
        /** 'online_cancel': sent only while customers can cancel online; 'account_creation': while bookings create accounts. */
        public readonly ?string $requires,
        /** @var list<string> */
        public readonly array $placeholders,
        /** 'before' | 'after' the visit; null: it follows an event of the booking */
        public readonly ?string $timed = null,
        /** How many hours before or after, until the owner chooses */
        public readonly int $hours = 0,
        /** 'email' or a channel of an add-on, see NotificationChannels */
        public readonly string $channel = NotificationChannels::EMAIL,
        /** Null: one of MinPin's own */
        public readonly ?CustomNotification $custom = null,
    ) {
    }

    /** Whether the email can carry the "Cancel booking" button. */
    public function hasButton(): bool
    {
        return $this->audience === 'customer'
            && !in_array($this->key, ['customer_cancelled_booking', EmailCatalog::FOLLOW_UP, EmailCatalog::ACCOUNT], true)
            && !in_array($this->custom?->event, ['cancelled', 'no_show', 'after'], true);
    }

    /** Off until the owner switches it on. */
    public function isOffByDefault(): bool
    {
        return $this->timed !== null || $this->custom !== null;
    }

    /** Whether copies may go to more people. A new account is nobody else's business: its link opens it. */
    public function hasRecipients(): bool
    {
        return $this->key !== EmailCatalog::ACCOUNT;
    }
}
