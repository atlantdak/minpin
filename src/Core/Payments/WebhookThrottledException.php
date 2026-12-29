<?php

declare(strict_types=1);

namespace MinPin\Core\Payments;

/** Too many events to check now. The gateway gets 429 and delivers the event again later. */
final class WebhookThrottledException extends \RuntimeException
{
    public const RETRY_AFTER = 60;
}
