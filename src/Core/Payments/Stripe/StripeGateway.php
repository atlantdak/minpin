<?php

declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.

namespace MinPin\Core\Payments\Stripe;

use MinPin\Core\Contracts\CancelsAttempt;
use MinPin\Core\Contracts\PaymentGatewayDescriptor;
use MinPin\Core\Contracts\PaymentGatewayInterface;
use MinPin\Core\Contracts\ReportsGatewayMode;
use MinPin\Core\Payments\GatewayEventDetails;
use MinPin\Core\Payments\GatewayRejectedException;
use MinPin\Core\Payments\IntentResult;
use MinPin\Core\Payments\Payment;
use MinPin\Core\Payments\PaymentEvent;
use MinPin\Core\Payments\RefundResult;
use MinPin\Core\ValueObjects\Money;
use Stripe\WebhookSignature;

/**
 * Stripe Payment Intents on minpin/v1 (docs.stripe.com, checked 2026-12-25).
 *
 * Our payment id and the booking uid travel in the metadata of the intent: the webhook finds the
 * payment by them even when the intent id was never stored.
 */
final class StripeGateway implements PaymentGatewayInterface, PaymentGatewayDescriptor, ReportsGatewayMode, CancelsAttempt
{
    public const ID = 'stripe';

    /** Seconds a signed event stays acceptable; Stripe's own recommendation. */
    private const SIGNATURE_TOLERANCE = 300;

    private const META_PAYMENT = 'minpin_payment_id';
    private const META_BOOKING = 'minpin_booking_uid';
    private const META_REFUND  = 'minpin_refund_id';

    private const PAYMENT_KINDS = [
        'payment_intent.succeeded'      => 'payment_captured',
        'payment_intent.processing'     => 'payment_processing',
        // Not the end: after a declined card the same intent can still succeed.
        'payment_intent.payment_failed' => 'payment_attempt_failed',
        'payment_intent.canceled'       => 'payment_voided',
    ];

    /** Accounts on an API version before 2024-10-28 send the charge.refund.* name. */
    private const REFUND_EVENTS = ['refund.created', 'refund.updated', 'refund.failed', 'charge.refund.updated'];

    /**
     * @param \Closure(): StripeConfig            $config read on every use: options may change
     * @param (\Closure(string): StripeApi)|null  $api    builds the client for a secret key
     */
    public function __construct(
        private readonly \Closure $config,
        private readonly ?\Closure $api = null,
    ) {
    }

    // --- Descriptor ---

    public function getId(): string
    {
        return self::ID;
    }

    public function getName(): string
    {
        $title = trim($this->config()->title);

        return $title !== '' ? $title : 'Stripe';
    }

    public function isActive(): bool
    {
        $config = $this->config();

        return $config->enabled && $config->isComplete();
    }

    public function supportsRefunds(): bool
    {
        return true;
    }

    /** The settings live in the "payments" settings group. */
    public function getSettingsFields(): array
    {
        return [];
    }

    public function getMode(): string
    {
        return $this->config()->testMode ? self::TEST : self::LIVE;
    }

    // --- Actions ---

    public function createIntent(Payment $payment, array $options = []): IntentResult
    {
        $config     = $this->callableConfig();
        $bookingUid = (string) ($options['booking_uid'] ?? '');
        if ($payment->getId() === null || $bookingUid === '') {
            throw new \LogicException('A payment intent needs a stored payment and its booking uid.');
        }

        $params = [
            'amount'                    => StripeAmount::toMinor($payment->getAmount()),
            'currency'                  => strtolower($payment->getAmount()->getCurrency()),
            'automatic_payment_methods' => ['enabled' => true],
            'description'               => sprintf('Booking #%d', $payment->getModuleBookingId()),
            'metadata'                  => [
                self::META_PAYMENT => (string) $payment->getId(),
                self::META_BOOKING => $bookingUid,
            ],
        ];
        if (str_starts_with($config->paymentMethodConfiguration, 'pmc_')) {
            $params['payment_method_configuration'] = $config->paymentMethodConfiguration;
        }

        $intent = $this->api($config)->createPaymentIntent(
            $params,
            sprintf('minpin-payment-%d-%s', $payment->getId(), $bookingUid),
        );
        if (!isset($intent['id'], $intent['client_secret'])) {
            throw new \RuntimeException('Stripe answered without an intent id.');
        }

        return new IntentResult((int) $payment->getId(), (string) $intent['id'], [
            'client_secret'   => (string) $intent['client_secret'],
            'publishable_key' => $config->publishableKey,
            'test_mode'       => $config->testMode,
        ]);
    }

    public function cancelAttempt(Payment $payment): void
    {
        $config   = $this->callableConfig();
        $intentId = (string) $payment->getGatewayPaymentId();
        if ($intentId === '' || $payment->getGatewayMode() !== $this->getMode()) {
            throw new GatewayRejectedException('The payment has no Stripe id in this mode.');
        }
        $this->api($config)->cancelPaymentIntent($intentId);
    }

    public function handleWebhook(string $rawBody, string $signatureHeader): ?PaymentEvent
    {
        $secret = $this->config()->webhookSecret;
        if (!str_starts_with($secret, 'whsec_')) {
            // An empty secret would make the signature computable by anyone.
            throw new \RuntimeException('The webhook signing secret is not set.');
        }
        if (preg_match('/^[a-z0-9]+=[^,]*(,[a-z0-9]+=[^,]*)*$/', $signatureHeader) !== 1) {
            throw new \RuntimeException('The signature header is malformed.'); // the SDK would emit PHP warnings
        }
        WebhookSignature::verifyHeader($rawBody, $signatureHeader, $secret, self::SIGNATURE_TOLERANCE);

        $event  = json_decode($rawBody, true);
        $object = is_array($event) ? ($event['data']['object'] ?? null) : null;
        if (!is_array($object) || !is_string($event['id'] ?? null) || !is_string($event['type'] ?? null)) {
            throw new \RuntimeException('The event cannot be read.');
        }
        $mode = ($event['livemode'] ?? false) === true ? self::LIVE : self::TEST;

        return match (true) {
            isset(self::PAYMENT_KINDS[$event['type']])           => $this->paymentEvent($event, $object, $mode),
            in_array($event['type'], self::REFUND_EVENTS, true) => $this->refundEvent($event, $object, $mode),
            default                                              => null,
        };
    }

    /**
     * Stripe forgets an idempotency key after 24 hours, so a repeat first looks for the refund it
     * may have created before: the money never goes back twice.
     */
    public function refund(Payment $payment, Money $amount, ?string $reason = null, ?int $refundId = null): RefundResult
    {
        $config   = $this->callableConfig();
        $intentId = (string) $payment->getGatewayPaymentId();
        if ($intentId === '' || $refundId === null) {
            throw new GatewayRejectedException('The payment has no Stripe id to refund.');
        }
        if ($payment->getGatewayMode() !== $this->getMode()) {
            throw new GatewayRejectedException(sprintf('The payment was made in the %s mode.', $payment->getGatewayMode()));
        }

        $api    = $this->api($config);
        $refund = null;
        foreach ($api->listRefunds($intentId) as $candidate) {
            if (($candidate['metadata'][self::META_REFUND] ?? null) === (string) $refundId) {
                $refund = $candidate;
                break;
            }
        }
        // The admin's free-text reason stays with us: Stripe accepts only its own three words.
        $refund ??= $api->createRefund(
            [
                'payment_intent' => $intentId,
                'amount'         => StripeAmount::toMinor($amount),
                'metadata'       => [
                    self::META_REFUND  => (string) $refundId,
                    self::META_PAYMENT => (string) $payment->getId(),
                ],
            ],
            sprintf('minpin-refund-%d-%s', $refundId, $intentId),
        );

        $status = (string) ($refund['status'] ?? '');
        if (!isset($refund['id'])) {
            throw new \RuntimeException('Stripe answered without a refund id.');
        }
        if (in_array($status, ['failed', 'canceled'], true)) {
            throw new GatewayRejectedException(sprintf('Stripe refund %s.', $status));
        }

        return new RefundResult(
            (string) $refund['id'],
            $status === 'succeeded' ? 'completed' : 'pending',
            ['id' => (string) $refund['id'], 'status' => $status],
        );
    }

    // --- Webhook parsing ---

    /**
     * @param array<string, mixed> $event
     * @param array<string, mixed> $intent
     */
    private function paymentEvent(array $event, array $intent, string $mode): ?PaymentEvent
    {
        $metadata  = is_array($intent['metadata'] ?? null) ? $intent['metadata'] : [];
        $paymentId = (int) ($metadata[self::META_PAYMENT] ?? 0);
        if ($paymentId <= 0) {
            return null; // another product on the same Stripe account
        }

        $captured = $event['type'] === 'payment_intent.succeeded';
        $minor    = (int) ($captured ? ($intent['amount_received'] ?? 0) : ($intent['amount'] ?? 0));
        $notes    = ['stripe_event' => $event['type'], 'gateway_payment_id' => (string) ($intent['id'] ?? '')];
        if (isset($intent['last_payment_error']['code'])) {
            $notes['error'] = (string) $intent['last_payment_error']['code'];
        }

        return $this->event($event, self::PAYMENT_KINDS[$event['type']], $paymentId, $notes, new GatewayEventDetails(
            gateway: self::ID,
            gatewayPaymentId: (string) ($intent['id'] ?? ''),
            mode: $mode,
            amount: StripeAmount::fromMinor($minor, (string) ($intent['currency'] ?? '')),
            bookingUid: (string) ($metadata[self::META_BOOKING] ?? ''),
        ));
    }

    /**
     * A refund made in the Stripe dashboard has no metadata of ours: payment id 0, and
     * PaymentService looks the payment up by the intent id.
     *
     * @param array<string, mixed> $event
     * @param array<string, mixed> $refund
     */
    private function refundEvent(array $event, array $refund, string $mode): ?PaymentEvent
    {
        $intentId = is_string($refund['payment_intent'] ?? null) ? $refund['payment_intent'] : '';
        if ($intentId === '' || !isset($refund['id'])) {
            return null;
        }
        $metadata = is_array($refund['metadata'] ?? null) ? $refund['metadata'] : [];
        $refundId = (int) ($metadata[self::META_REFUND] ?? 0);
        $kind     = match ((string) ($refund['status'] ?? '')) {
            'succeeded'          => 'refund_completed',
            'failed', 'canceled' => 'refund_failed',
            default              => 'refund_pending',
        };

        return $this->event(
            $event,
            $kind,
            (int) ($metadata[self::META_PAYMENT] ?? 0),
            ['stripe_event' => $event['type'], 'gateway_refund_id' => (string) $refund['id']],
            new GatewayEventDetails(
                gateway: self::ID,
                gatewayPaymentId: $intentId,
                mode: $mode,
                amount: StripeAmount::fromMinor((int) ($refund['amount'] ?? 0), (string) ($refund['currency'] ?? '')),
                gatewayRefundId: (string) $refund['id'],
                refundId: $refundId > 0 ? $refundId : null,
            ),
        );
    }

    /**
     * @param array<string, mixed>  $event
     * @param array<string, string> $notes kept with the event row; no customer data
     */
    private function event(array $event, string $kind, int $paymentId, array $notes, GatewayEventDetails $details): PaymentEvent
    {
        $result = new PaymentEvent();
        $result->setKind($kind);
        $result->setPaymentId($paymentId);
        $result->setGatewayEventId((string) $event['id']);
        $result->setAmount($details->amount?->getAmount());
        $result->setMetadata((string) json_encode($notes + ['currency' => $details->amount?->getCurrency()]));
        $result->setDetails($details);

        return $result;
    }

    // --- Helpers ---

    private function config(): StripeConfig
    {
        return ($this->config)();
    }

    private function callableConfig(): StripeConfig
    {
        $config = $this->config();
        if (!$config->canCallStripe()) {
            throw new GatewayRejectedException('Stripe keys are missing or belong to the other mode.');
        }

        return $config;
    }

    private function api(StripeConfig $config): StripeApi
    {
        return $this->api !== null ? ($this->api)($config->secretKey) : new StripeSdkApi($config->secretKey);
    }
}
