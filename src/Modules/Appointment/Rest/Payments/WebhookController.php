<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Payments;

use MinPin\Core\Contracts\AnswersWebhook;
use MinPin\Core\Contracts\ReadsWebhookHeaders;
use MinPin\Core\Contracts\PaymentGatewayInterface;
use MinPin\Core\Log;
use MinPin\Core\Payments\GatewayRegistry;
use MinPin\Core\Payments\PaymentService;
use MinPin\Core\Payments\WebhookThrottledException;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * WebhookController — POST /minpin/v1/webhooks/{gateway}
 *
 * Public endpoint (no auth). Gateway signature header is the sole integrity
 * mechanism — verification is delegated to the gateway::handleWebhook() method.
 *
 * Processing:
 *   1. Look up gateway via GatewayRegistry::get($slug) → 404 if not registered.
 *   2. Read RAW body bytes via $request->get_body() — required for gateway HMAC verification.
 *      Decoded arrays (get_json_params()) MUST NOT be used: re-encoding changes key ordering
 *      and whitespace, invalidating HMAC signatures computed by the gateway provider.
 *   3. Forward raw body + signature header to $gateway->handleWebhook().
 *      The gateway decodes the body internally and verifies the HMAC.
 *      On signature failure the gateway MUST throw — controller maps any exception to 400.
 *   4. Forward returned PaymentEvent to PaymentService::recordEvent().
 *      Duplicate events (same external_event_id) are silently ignored (idempotent).
 *   5. Return 200 on success, 400 on signature failure / gateway error.
 *
 * Idempotency:
 *   The gateway should include a unique event_id in the webhook payload.
 *   PaymentService::recordEvent() is idempotent on external_event_id — replaying
 *   the same webhook twice produces a single DB row (the second call is a no-op).
 *
 * Error codes:
 *   minpin_webhook_gateway_not_found  — 404  unregistered gateway slug
 *   minpin_webhook_signature_invalid  — 400  gateway threw on signature check
 *   minpin_rate_limited               — 429  too many events to check; the gateway delivers again
 *   minpin_webhook_processing_failed  — 400  unexpected gateway error
 *
 * Spec §4.4, plan §Task 56.
 *
 */
class WebhookController extends WP_REST_Controller
{
    /** Followed by md5(gateway id); listed in StoredData. */
    public const REJECTION_TRANSIENT = 'minpin_webhook_rejected_';

    public function __construct(
        private readonly GatewayRegistry $gatewayRegistry,
        private readonly PaymentService  $paymentService,
    ) {
        $this->namespace = 'minpin/v1';
        $this->rest_base = 'webhooks';
    }

    public function register_routes(): void
    {
        register_rest_route($this->namespace, '/' . $this->rest_base . '/(?P<gateway>[a-zA-Z0-9_-]+)', [
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'handle_webhook'],
                'permission_callback' => '__return_true', // public — auth via gateway signature
                'args'                => [
                    'gateway' => [
                        'required'          => true,
                        'type'              => 'string',
                        'sanitize_callback' => 'sanitize_text_field',
                        'description'       => 'Gateway slug (e.g. stripe, paypal).',
                    ],
                ],
            ],
        ]);
    }

    // -----------------------------------------------------------------------
    // POST /webhooks/{gateway}
    // -----------------------------------------------------------------------

    public function handle_webhook(WP_REST_Request $request): WP_REST_Response
    {
        $gatewayId = (string) $request->get_param('gateway');

        // 1. Resolve gateway
        $gateway = $this->gatewayRegistry->get($gatewayId);
        if ($gateway === null) {
            return new WP_REST_Response(
                ['code' => 'minpin_webhook_gateway_not_found', 'message' => 'Unknown gateway: ' . $gatewayId],
                404,
            );
        }

        // 2. Read RAW body bytes — MUST use get_body(), NOT get_json_params().
        //    Gateway HMAC signatures are computed against the raw bytes; re-encoding
        //    the decoded array would change key ordering / whitespace and break verification.
        $rawBody = (string) $request->get_body();

        // 3. Extract signature header
        //    Common header names: Stripe-Signature, X-Signature, X-Hub-Signature-256, etc.
        //    The gateway is responsible for reading the correct header — we pass the raw
        //    value of the most commonly used header; the gateway can also read others via globals.
        $signatureHeader = (string) (
            $request->get_header('stripe-signature')    // Stripe
            ?? $request->get_header('x-hub-signature-256')  // GitHub/generic HMAC-SHA256
            ?? $request->get_header('x-signature')      // Generic fallback
            ?? ''
        );
        if ($gateway instanceof ReadsWebhookHeaders) {
            $headers = [];
            foreach ($gateway->webhookHeaders() as $name) {
                $headers[$name] = $request->get_header($name);
            }
            $signatureHeader = (string) json_encode($headers);
        }

        // 4. Delegate to gateway — signature verification is the gateway's responsibility
        try {
            $event = $gateway->handleWebhook($rawBody, $signatureHeader);
        } catch (WebhookThrottledException $e) {
            $this->logRejection($gatewayId, $e->getMessage());
            $response = new WP_REST_Response(
                ['code' => 'minpin_rate_limited', 'message' => 'Too many events. Try again later.'],
                429,
            );
            $response->header('Retry-After', (string) WebhookThrottledException::RETRY_AFTER);
            return $response;
        } catch (\Throwable $e) {
            $this->logRejection($gatewayId, $e->getMessage());
            return new WP_REST_Response(
                ['code' => 'minpin_webhook_signature_invalid', 'message' => 'Signature verification failed.'],
                400,
            );
        }

        if ($event === null) {
            return self::accepted($gateway, $rawBody, 'ignored');
        }

        // 5. Record the event — idempotent on external_event_id
        try {
            $this->paymentService->recordEvent($event);
        } catch (\Throwable $e) {
            Log::error(sprintf(
                '[MinPin] WebhookController: recordEvent failed for gateway "%s": %s',
                $gatewayId,
                $e->getMessage(),
            ));
            return new WP_REST_Response(
                ['code' => 'minpin_webhook_processing_failed', 'message' => 'Webhook processing failed.'],
                400,
            );
        }

        return self::accepted($gateway, $rawBody, 'ok');
    }

    private static function accepted(PaymentGatewayInterface $gateway, string $rawBody, string $status): WP_REST_Response
    {
        return new WP_REST_Response($gateway instanceof AnswersWebhook ? $gateway->webhookAnswer($rawBody) : ['status' => $status], 200);
    }

    /**
     * Anyone can post here, so a rejected request is logged at most once an hour per registered
     * gateway: enough to notice a wrong signing secret. If the limit cannot be stored, nothing
     * is logged. Failures of verified events are not limited: only the gateway can cause them.
     */
    private function logRejection(string $gatewayId, string $reason): void
    {
        $key = self::REJECTION_TRANSIENT . md5($gatewayId);
        if (get_transient($key) !== false || !set_transient($key, 1, 3600)) {
            return;
        }

        Log::error(sprintf(
            '[MinPin] WebhookController: gateway "%s" rejected webhook: %s Further rejections are not logged for an hour.',
            $gatewayId,
            $reason,
        ));
    }
}
