<?php

declare(strict_types=1);

namespace MinPin\Core;

/** Failures nobody sees on the screen, for the PHP error log of the site. */
final class Log
{
    public static function error(string $message): void
    {
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Only failures: without a line in the log a lost email or refund could not be explained.
        error_log($message);
    }
}
