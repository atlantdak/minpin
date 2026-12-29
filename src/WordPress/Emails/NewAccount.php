<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails;

/** The account a booking has made for its customer. */
final class NewAccount
{
    public function __construct(
        public readonly string $name,
        /** Address of the WordPress user: the email goes there. */
        public readonly string $email,
        public readonly string $phone,
        /** Where the customer chooses a password. */
        public readonly string $setupUrl,
    ) {
    }
}
