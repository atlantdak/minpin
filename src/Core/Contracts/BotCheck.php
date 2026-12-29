<?php

declare(strict_types=1);

namespace MinPin\Core\Contracts;

/**
 * A check that a person sends the booking form, for example a captcha. The filter minpin_bot_check
 * replaces the built-in one; see docs/addons/extension-points.md.
 */
interface BotCheck
{
    /** Name the script registers itself under in window.minpinBotChecks: letters, digits, "-" and "_". */
    public function id(): string;

    /** Address of the script the form loads. */
    public function scriptUrl(): string;

    /** @return array<string, mixed> public settings the script gets, such as the site key */
    public function formData(): array;

    /**
     * Whether the service accepts the token. True as well when the service itself does not answer:
     * its outage must not stop bookings.
     *
     * @param string $attempt the same for a request repeated after a lost answer: most services accept
     *                        a token once, but the repeated request must pass again
     */
    public function passes(#[\SensitiveParameter] string $token, string $ip, string $attempt): bool;
}
