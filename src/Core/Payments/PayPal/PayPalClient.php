<?php

declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.

namespace MinPin\Core\Payments\PayPal;

/**
 * The PayPal REST calls we use, over the WordPress HTTP API.
 *
 * A PayPalRefusedException means PayPal did not do it. Any other exception means nobody knows:
 * a timeout, a lost connection, a server error or a parallel request with the same key.
 */
final class PayPalClient
{
    /** WordPress allows 5 seconds by default; a capture may take longer. */
    private const TIMEOUT = 30;

    /** Answers that say nothing about the outcome. */
    private const UNKNOWN_STATUSES = [408, 409, 425, 429];

    /** @var \Closure(string, array<string, mixed>): mixed */
    private readonly \Closure $http;

    /** @param (\Closure(string, array<string, mixed>): mixed)|null $http wp_remote_request() by default */
    public function __construct(
        private readonly PayPalConfig $config,
        private readonly PayPalTokens $tokens,
        ?\Closure $http = null,
    ) {
        $this->http = $http ?? \wp_remote_request(...);
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    public function createOrder(array $body, string $requestId): array
    {
        return $this->call('POST', '/v2/checkout/orders', (string) json_encode($body), $requestId);
    }

    /** @return array<string, mixed> */
    public function getOrder(string $orderId): array
    {
        return $this->call('GET', '/v2/checkout/orders/' . rawurlencode($orderId));
    }

    /** @return array<string, mixed> */
    public function captureOrder(string $orderId, string $requestId): array
    {
        return $this->call('POST', '/v2/checkout/orders/' . rawurlencode($orderId) . '/capture', '{}', $requestId);
    }

    /** @return array<string, mixed> */
    public function getCapture(string $captureId): array
    {
        return $this->call('GET', '/v2/payments/captures/' . rawurlencode($captureId));
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    public function refundCapture(string $captureId, array $body, string $requestId): array
    {
        return $this->call('POST', '/v2/payments/captures/' . rawurlencode($captureId) . '/refund', (string) json_encode($body), $requestId);
    }

    /**
     * Asks PayPal whether it signed this event for our webhook.
     *
     * @param array<string, string> $signature auth_algo, cert_url, transmission_id, transmission_sig, transmission_time
     * @param string                $rawBody   valid JSON, exactly as received: encoded again, it would not match
     */
    public function isGenuineEvent(array $signature, string $rawBody): bool
    {
        $fields = (string) json_encode($signature + ['webhook_id' => $this->config->webhookId], JSON_UNESCAPED_SLASHES);
        $answer = $this->call(
            'POST',
            '/v1/notifications/verify-webhook-signature',
            substr($fields, 0, -1) . ',"webhook_event":' . $rawBody . '}',
        );

        return ($answer['verification_status'] ?? null) === 'SUCCESS';
    }

    /** @return array<string, mixed> */
    private function call(string $method, string $path, ?string $body = null, ?string $requestId = null): array
    {
        $saved = $this->tokens->get($this->config);
        try {
            return $this->send($method, $path, $body, $requestId, $saved ?? $this->newToken());
        } catch (PayPalRefusedException $e) {
            if ($e->httpStatus !== 401 || $saved === null) {
                throw $e;
            }
        }
        $this->tokens->forget(); // revoked before its time

        return $this->send($method, $path, $body, $requestId, $this->newToken());
    }

    /** @return array<string, mixed> */
    private function send(string $method, string $path, ?string $body, ?string $requestId, #[\SensitiveParameter] string $token): array
    {
        $headers = ['Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json', 'Prefer' => 'return=representation'];
        if ($requestId !== null) {
            $headers['PayPal-Request-Id'] = $requestId;
        }

        return $this->request($method, $path, $headers, $body);
    }

    private function newToken(): string
    {
        $answer = $this->request('POST', '/v1/oauth2/token', [
            'Authorization' => 'Basic ' . base64_encode($this->config->clientId . ':' . $this->config->secret),
            'Content-Type'  => 'application/x-www-form-urlencoded',
        ], 'grant_type=client_credentials');
        $token = $answer['access_token'] ?? null;
        if (!is_string($token) || $token === '') {
            throw new \RuntimeException('PayPal answered without an access token.');
        }
        $seconds = (int) ($answer['expires_in'] ?? 0) - 120;
        if ($seconds > 0) {
            $this->tokens->put($this->config, $token, $seconds);
        }

        return $token;
    }

    /**
     * @param array<string, string> $headers
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, #[\SensitiveParameter] array $headers, ?string $body): array
    {
        $answer = ($this->http)($this->config->apiHost() . $path, [
            'method'      => $method,
            'headers'     => $headers,
            'body'        => $body,
            'timeout'     => self::TIMEOUT,
            'redirection' => 0,
        ]);
        if (!is_array($answer)) {
            throw new \RuntimeException('PayPal could not be reached: ' . ($answer instanceof \WP_Error ? $answer->get_error_message() : 'no answer'));
        }

        $status = (int) ($answer['response']['code'] ?? 0);
        $data   = json_decode((string) ($answer['body'] ?? ''), true);
        if ($status >= 200 && $status < 300) {
            return is_array($data) ? $data : throw new \RuntimeException('PayPal answered with something that is not JSON.');
        }

        $data  = is_array($data) ? $data : [];
        $issue = $data['details'][0]['issue'] ?? $data['name'] ?? $data['error'] ?? '';
        $issue = is_string($issue) ? substr($issue, 0, 80) : '';
        if (
            $status >= 400 && $status < 500
            && !in_array($status, self::UNKNOWN_STATUSES, true) && $issue !== 'PREVIOUS_REQUEST_IN_PROGRESS'
        ) {
            throw new PayPalRefusedException($status, $issue, is_string($data['debug_id'] ?? null) ? $data['debug_id'] : '');
        }

        throw new \RuntimeException(sprintf('PayPal answered %d %s', $status, $issue));
    }
}
