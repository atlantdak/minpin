<?php

declare(strict_types=1);

namespace MinPin\WordPress\Rest;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Converts retryable minpin_* WP_Error responses (minpin_rate_limited → 429,
 * minpin_slot_busy and minpin_payment_in_progress → 409) into WP_REST_Responses with the mandatory
 * Retry-After HTTP header.
 *
 * Private API routes (BookingWritePipeline, etc.) return WP_Error from their
 * controllers. WP's default WP_Error → response conversion serializes error-data
 * into the JSON body but does not translate retry_after into the HTTP header.
 * This filter runs via rest_request_after_callbacks, inspects the returned
 * value, and builds the response with the header ourselves so clients can
 * honor the standard Retry-After protocol.
 *
 * Wired in AppointmentModule::register() via:
 *   add_filter('rest_request_after_callbacks', [$filter, 'apply'], 10, 3);
 *
 * @see /wp-content/plugins/minpin/src/WordPress/Rest/ErrorFactory.php::rateLimited
 * @see /wp-content/plugins/minpin/src/WordPress/Rest/ErrorFactory.php::slotBusy
 * @see /wp-content/plugins/minpin/src/Modules/Appointment/BookingService/BookingWritePipeline.php rateLimitGate
 */
final class RateLimitHeaderFilter
{
    private const DEFAULT_RETRY_AFTER = 60;

    /** Retryable error code => HTTP status of the converted response. */
    private const RETRYABLE_STATUS = [
        'minpin_rate_limited' => 429,
        'minpin_slot_busy'    => 409,
        'minpin_payment_in_progress' => 409,
    ];

    /**
     * @param WP_REST_Response|WP_Error|mixed $response
     * @param array<string, mixed> $handler
     * @return WP_REST_Response|WP_Error|mixed
     */
    public function apply(mixed $response, array $handler, WP_REST_Request $request): mixed
    {
        if (!$response instanceof WP_Error) {
            return $response;
        }

        $code = $response->get_error_code();
        if (!isset(self::RETRYABLE_STATUS[$code])) {
            return $response;
        }
        $status = self::RETRYABLE_STATUS[$code];

        $data = $response->get_error_data();
        $retryAfter = is_array($data) && isset($data['retry_after'])
            ? (int) $data['retry_after']
            : self::DEFAULT_RETRY_AFTER;

        $body = [
            'code'    => $code,
            'message' => $response->get_error_message(),
            'data'    => is_array($data) ? $data : ['status' => $status],
        ];

        $converted = new WP_REST_Response($body, $status);
        $converted->header('Retry-After', (string) $retryAfter);
        return $converted;
    }
}
