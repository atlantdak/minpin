<?php

declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.

namespace MinPin\Core\Payments\Stripe;

use MinPin\Core\Payments\GatewayRejectedException;
use Stripe\Exception\ApiConnectionException;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\IdempotencyException;
use Stripe\HttpClient\CurlClient;
use Stripe\Stripe;
use Stripe\StripeClient;

final class StripeSdkApi implements StripeApi
{
    /** Pinned: the shape of requests and answers must not follow the account's default version. */
    public const API_VERSION = '2023-10-16';

    /** Seconds. The SDK default of 80 would hang the customer's page and a PHP worker. */
    private const TIMEOUT         = 20;
    private const CONNECT_TIMEOUT = 5;

    /** Repeats are safe: each request carries an idempotency key. */
    private const NETWORK_RETRIES = 2;

    public function __construct(#[\SensitiveParameter] private readonly string $secretKey)
    {
    }

    public function createPaymentIntent(array $params, string $idempotencyKey): array
    {
        return $this->call(static fn (StripeClient $stripe): array => $stripe->paymentIntents
            ->create($params, ['idempotency_key' => $idempotencyKey])->toArray());
    }

    public function createRefund(array $params, string $idempotencyKey): array
    {
        return $this->call(static fn (StripeClient $stripe): array => $stripe->refunds
            ->create($params, ['idempotency_key' => $idempotencyKey])->toArray());
    }

    public function cancelPaymentIntent(string $paymentIntentId): array
    {
        return $this->call(static fn (StripeClient $stripe): array => $stripe->paymentIntents
            ->cancel($paymentIntentId, ['cancellation_reason' => 'abandoned'])->toArray());
    }

    public function listRefunds(string $paymentIntentId): array
    {
        return $this->call(static fn (StripeClient $stripe): array => array_values(
            $stripe->refunds->all(['payment_intent' => $paymentIntentId, 'limit' => 100])->toArray()['data'] ?? [],
        ));
    }

    /**
     * @template T of array
     * @param \Closure(StripeClient): T $request
     * @return T
     */
    private function call(\Closure $request): array
    {
        // The SDK keeps these for the whole process, where other plugins may use it.
        $http    = CurlClient::instance();
        $retries = Stripe::getMaxNetworkRetries();
        $before  = [$http->getTimeout(), $http->getConnectTimeout()];
        Stripe::setMaxNetworkRetries(self::NETWORK_RETRIES);
        $http->setTimeout(self::TIMEOUT);
        $http->setConnectTimeout(self::CONNECT_TIMEOUT);

        try {
            return $request(new StripeClient(['api_key' => $this->secretKey, 'stripe_version' => self::API_VERSION]));
        } catch (ApiErrorException $e) {
            throw self::translate($e);
        } finally {
            Stripe::setMaxNetworkRetries($retries);
            $http->setTimeout($before[0]);
            $http->setConnectTimeout($before[1]);
        }
    }

    /**
     * Stripe's own text is left out on purpose: it can quote keys and customer data.
     *
     * 409 (the same key is being processed), an idempotency mismatch, 5xx and a lost connection
     * leave the outcome unknown; every other 4xx means that nothing was created.
     */
    public static function translate(ApiErrorException $e): \RuntimeException
    {
        $status  = (int) $e->getHttpStatus();
        $message = sprintf(
            'Stripe error %s (HTTP %d, request %s).',
            preg_replace('/[^a-z0-9_]/i', '', (string) ($e->getStripeCode() ?? 'unknown')),
            $status,
            preg_replace('/[^a-z0-9_]/i', '', (string) ($e->getRequestId() ?? 'none')),
        );
        $refused = !$e instanceof ApiConnectionException
            && !$e instanceof IdempotencyException
            && $status >= 400 && $status < 500 && $status !== 409;

        return $refused ? new GatewayRejectedException($message) : new \RuntimeException($message);
    }
}
