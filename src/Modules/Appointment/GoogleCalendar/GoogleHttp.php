<?php

declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.

namespace MinPin\Modules\Appointment\GoogleCalendar;

/** One request to Google. */
final class GoogleHttp
{
    /**
     * @param array<string, mixed> $args
     * @return array{status: int, data: array<string, mixed>}
     */
    public static function send(string $method, string $url, #[\SensitiveParameter] array $args, int $timeout = 10): array
    {
        $response = wp_remote_request($url, $args + ['method' => $method, 'timeout' => $timeout, 'redirection' => 0]);
        if (is_wp_error($response)) {
            throw new GoogleError('unavailable', true);
        }
        $status = (int) wp_remote_retrieve_response_code($response);
        if ($status === 429) {
            throw new GoogleError('limit', true, self::secondsToWait((string) wp_remote_retrieve_header($response, 'retry-after')));
        }
        if ($status >= 500 || $status === 408 || $status === 0) {
            throw new GoogleError('unavailable', true);
        }
        $data = json_decode((string) wp_remote_retrieve_body($response), true);

        return ['status' => $status, 'data' => is_array($data) ? $data : []];
    }

    /** Seconds or a date; a day at most. */
    private static function secondsToWait(string $header): ?int
    {
        $seconds = ctype_digit($header) ? (int) $header : (int) strtotime($header) - time();

        return $seconds > 0 ? min($seconds, DAY_IN_SECONDS) : null;
    }
}
