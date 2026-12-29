<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails;

/**
 * Language of emails. The admin app sends "_locale=user", so without this a
 * customer gets an email in the profile language of whoever changed the booking.
 *
 * WordPress filters get_locale() by its switcher: a language chosen in
 * "minpin_set_language_before_send_*" is the one returned, and it stays.
 */
final class EmailLocale
{
    /** @var \Closure(): string */
    private readonly \Closure $chosen;

    /** @var \Closure(string): bool */
    private readonly \Closure $switchTo;

    /** @var \Closure(): mixed */
    private readonly \Closure $restore;

    /**
     * @param (\Closure(): string)|null     $chosen   language for emails; null → get_locale()
     * @param (\Closure(string): bool)|null $switchTo false when nothing was switched; null → switch_to_locale()
     * @param (\Closure(): mixed)|null      $restore  null → restore_previous_locale()
     */
    public function __construct(
        ?\Closure $chosen = null,
        ?\Closure $switchTo = null,
        ?\Closure $restore = null,
    ) {
        $this->chosen   = $chosen ?? static fn (): string => (string) get_locale();
        $this->switchTo = $switchTo ?? static fn (string $locale): bool => switch_to_locale($locale);
        $this->restore  = $restore ?? static fn (): mixed => restore_previous_locale();
    }

    /**
     * @template T
     * @param \Closure(): T $callback
     * @return T
     */
    public function run(\Closure $callback): mixed
    {
        $switched = ($this->switchTo)(($this->chosen)());
        try {
            return $callback();
        } finally {
            if ($switched) {
                ($this->restore)();
            }
        }
    }
}
