<?php

declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.

namespace MinPin\Core\Payments\PayPal;

/**
 * An event as it arrived, before anybody has confirmed that PayPal sent it. Everything that can
 * be checked without a request to PayPal is checked here: the address is open to everyone.
 */
final class PayPalWebhook
{
    /** Header => field of verify-webhook-signature. */
    public const HEADERS = [
        'paypal-auth-algo'         => 'auth_algo',
        'paypal-cert-url'          => 'cert_url',
        'paypal-transmission-id'   => 'transmission_id',
        'paypal-transmission-sig'  => 'transmission_sig',
        'paypal-transmission-time' => 'transmission_time',
    ];

    private const PATTERNS = [
        'auth_algo'         => '/^[A-Za-z0-9]{1,100}$/D',
        'cert_url'          => '#^https://api(?:-m)?(?:\.sandbox)?\.paypal\.com/v1/notifications/certs/[A-Za-z0-9_-]{1,200}$#D',
        'transmission_id'   => '/^[A-Za-z0-9-]{10,50}$/D',
        'transmission_sig'  => '#^[A-Za-z0-9+/=]{20,500}$#D',
        'transmission_time' => '/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:\.\d+)?(?:Z|[+-]\d\d:\d\d)$/D',
    ];

    private const MAX_BODY = 262144;

    /**
     * @param array<string, string> $signature fields for verify-webhook-signature
     * @param array<string, mixed>  $resource
     */
    private function __construct(
        public readonly string $body,
        public readonly array $signature,
        public readonly string $id,
        public readonly string $type,
        public readonly array $resource,
    ) {
    }

    /**
     * @param string $headers JSON object {header: value}
     * @throws \RuntimeException when PayPal cannot have sent it
     */
    public static function read(string $body, string $headers): self
    {
        $values    = json_decode($headers, true);
        $signature = [];
        foreach (self::HEADERS as $header => $field) {
            $value = is_array($values) ? ($values[$header] ?? null) : null;
            if (!is_string($value) || preg_match(self::PATTERNS[$field], $value) !== 1) {
                throw new \RuntimeException(sprintf('The header %s is missing or malformed.', $header));
            }
            $signature[$field] = $value;
        }

        $event = strlen($body) <= self::MAX_BODY && str_starts_with(ltrim($body), '{') ? json_decode($body, true) : null;
        if (
            !is_array($event)
            || !is_string($event['id'] ?? null) || preg_match('/^[A-Za-z0-9-]{1,100}$/D', $event['id']) !== 1
            || !is_string($event['event_type'] ?? null)
            || !is_array($event['resource'] ?? null)
        ) {
            throw new \RuntimeException('The event cannot be read.');
        }

        return new self($body, $signature, $event['id'], $event['event_type'], $event['resource']);
    }
}
