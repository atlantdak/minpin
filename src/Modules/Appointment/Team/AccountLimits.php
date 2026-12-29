<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Team;

use MinPin\Core\Security\RateLimiter;
use MinPin\WordPress\Rest\ErrorFactory;
use WP_Error;

/** How often emails about accounts are sent and the present password is tried. */
final class AccountLimits
{
    private const HOUR = 3600;

    public function __construct(private readonly RateLimiter $limiter)
    {
    }

    /** One more email from this user to this address. */
    public function email(int $senderId, string $to): ?WP_Error
    {
        return $this->check('account-mail:from:' . $senderId, 30, self::HOUR)
            ?? $this->check('account-mail:to:' . strtolower($to), 3, self::HOUR);
    }

    public function password(int $userId): ?WP_Error
    {
        return $this->check('account-password:' . $userId, 5, 900);
    }

    private function check(string $bucket, int $limit, int $seconds): ?WP_Error
    {
        $decision = $this->limiter->check($bucket, $limit, $seconds);
        if ($decision->allowed) {
            return null;
        }
        $minutes = (int) ceil($decision->retryAfter / 60);

        return ErrorFactory::custom(
            'minpin_rate_limited',
            /* translators: %d: number of minutes. */
            sprintf(_n('Too many attempts. Try again in %d minute.', 'Too many attempts. Try again in %d minutes.', $minutes, 'minpin'), $minutes),
            429,
            ['retry_after' => $decision->retryAfter],
        );
    }
}
