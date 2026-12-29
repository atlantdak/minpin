<?php

declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.

namespace MinPin\Core\Payments\PayPal;

use MinPin\Core\Contracts\CapturesOnServer;
use MinPin\Core\Contracts\GivesFormData;
use MinPin\Core\Contracts\PaymentGatewayDescriptor;
use MinPin\Core\Contracts\PaymentGatewayInterface;
use MinPin\Core\Contracts\ReadsWebhookHeaders;
use MinPin\Core\Contracts\ReportsGatewayMode;
use MinPin\Core\Payments\GatewayEventDetails;
use MinPin\Core\Payments\GatewayRejectedException;
use MinPin\Core\Payments\IntentResult;
use MinPin\Core\Payments\Payment;
use MinPin\Core\Payments\PaymentEvent;
use MinPin\Core\Payments\PaymentNotApprovedException;
use MinPin\Core\Payments\RefundResult;
use MinPin\Core\Payments\WebhookThrottledException;
use MinPin\Core\ValueObjects\Money;

/**
 * PayPal Orders v2 on minpin/v1 (developer.paypal.com, checked 2026-12-25).
 *
 * The order is created and captured by the server; the browser only lets the customer approve it.
 * The browser can change an order it has the id of, so sum, booking and payee are compared before
 * the capture and once more after it. gateway_payment_id holds the order id.
 *
 * A webhook only says that something happened: what happened to a capture is read from the order.
 * So the answer to a capture, the webhook and the cron all end in captureEvent().
 */
final class PayPalGateway implements
    PaymentGatewayInterface,
    PaymentGatewayDescriptor,
    ReportsGatewayMode,
    CapturesOnServer,
    ReadsWebhookHeaders,
    GivesFormData
{
    public const ID = 'paypal';

    /** DENIED is the name older accounts use. */
    private const CAPTURE_EVENTS = [
        'PAYMENT.CAPTURE.COMPLETED', 'PAYMENT.CAPTURE.PENDING', 'PAYMENT.CAPTURE.DECLINED', 'PAYMENT.CAPTURE.DENIED',
    ];

    /** REVERSED: PayPal took the money back, for example after a dispute. */
    private const REFUND_EVENTS = [
        'PAYMENT.CAPTURE.REFUNDED', 'PAYMENT.CAPTURE.REVERSED', 'PAYMENT.REFUND.PENDING', 'PAYMENT.REFUND.FAILED',
    ];

    /** The money came in also when it was given back since: that is told by refund events. */
    private const CAPTURE_KINDS = [
        'COMPLETED'          => 'payment_captured',
        'PARTIALLY_REFUNDED' => 'payment_captured',
        'REFUNDED'           => 'payment_captured',
        'PENDING'            => 'payment_processing',
        'DECLINED'           => 'payment_failed',
        'FAILED'             => 'payment_failed',
    ];

    /**
     * @param \Closure(): PayPalConfig             $config read on every use: options may change
     * @param \Closure(PayPalConfig): PayPalClient $client
     * @param \Closure(): bool                     $mayVerify whether one more event may be sent to PayPal for a check
     * @param ?\Closure(): void                    $verified  the event of the last $mayVerify is genuine
     */
    public function __construct(
        private readonly \Closure $config,
        private readonly \Closure $client,
        private readonly \Closure $mayVerify,
        private readonly ?\Closure $verified = null,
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

        return $title !== '' ? $title : 'PayPal';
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

    public function formData(): array
    {
        $config = $this->config();

        return ['client_id' => $config->clientId, 'test_mode' => $config->testMode];
    }

    // --- Payment ---

    public function createIntent(Payment $payment, array $options = []): IntentResult
    {
        $bookingUid = (string) ($options['booking_uid'] ?? '');
        if ($payment->getId() === null || $bookingUid === '') {
            throw new \LogicException('A PayPal order needs a stored payment and its booking uid.');
        }
        $amount = PayPalAmount::toApi($payment->getAmount());
        $client = $this->client();

        try {
            $order = $client->createOrder([
                'intent'         => 'CAPTURE',
                'purchase_units' => [[
                    'custom_id'   => (string) new PayPalReference($payment->getId(), $bookingUid),
                    'description' => sprintf('Booking #%d', $payment->getModuleBookingId()),
                    'amount'      => $amount,
                ]],
                'payment_source' => ['paypal' => ['experience_context' => [
                    // A booking waits minutes for its money, an eCheck takes days.
                    'payment_method_preference' => 'IMMEDIATE_PAYMENT_REQUIRED',
                    'shipping_preference'       => 'NO_SHIPPING',
                    'user_action'               => 'PAY_NOW',
                ]]],
            ], sprintf('minpin-order-%d-%s', $payment->getId(), $bookingUid));
        } catch (PayPalRefusedException $e) {
            throw new GatewayRejectedException($e->getMessage(), previous: $e);
        }

        // Read before any browser has seen the order: this is who must get the money.
        $payee = $order['purchase_units'][0]['payee']['merchant_id'] ?? null;
        if (!is_string($order['id'] ?? null) || !is_string($payee) || $payee === '') {
            throw new \RuntimeException('PayPal answered without an order id or a payee.');
        }

        return new IntentResult((int) $payment->getId(), $order['id'], ['test_mode' => $this->config()->testMode], ['payee' => $payee]);
    }

    public function checkApproved(Payment $payment, string $bookingUid): ?PaymentEvent
    {
        // With other keys PayPal does not know the order, and that says nothing about the money.
        if ($payment->getGatewayMode() !== $this->getMode() || !$this->config()->canCallPayPal()) {
            throw new \RuntimeException('The PayPal keys this payment was made with are not set.');
        }
        try {
            $order = $this->client()->getOrder((string) $payment->getGatewayPaymentId());
        } catch (PayPalRefusedException $e) {
            if ($e->httpStatus === 404) {
                throw new GatewayRejectedException('The PayPal order has expired.', previous: $e);
            }
            throw new \RuntimeException($e->getMessage(), previous: $e); // wrong keys say nothing about the order
        }

        $event = $this->captureEvent($order);
        if ($event !== null) {
            return $event;
        }
        $status = $order['status'] ?? '';
        if (in_array($status, ['CREATED', 'SAVED', 'PAYER_ACTION_REQUIRED'], true)) {
            throw new PaymentNotApprovedException('The customer has not approved the PayPal order.');
        }
        if ($status !== 'APPROVED') {
            throw new GatewayRejectedException('The PayPal order can no longer be captured.');
        }

        $unit = $order['purchase_units'][0] ?? [];
        if (
            ($order['intent'] ?? null) !== 'CAPTURE'
            || count((array) ($order['purchase_units'] ?? [])) !== 1
            || !PayPalAmount::fromApi($unit['amount'] ?? null)->equals($payment->getAmount())
            || ($unit['custom_id'] ?? null) !== (string) new PayPalReference((int) $payment->getId(), $bookingUid)
            || ($unit['payee']['merchant_id'] ?? '') !== $payment->getGatewayNote('payee')
        ) {
            throw new GatewayRejectedException('The PayPal order was changed after we created it.');
        }

        return null;
    }

    public function capture(Payment $payment, string $bookingUid): PaymentEvent
    {
        $this->assertSameMode($payment);
        $client  = $this->client();
        $orderId = (string) $payment->getGatewayPaymentId();
        $refused = null;
        try {
            $order = $client->captureOrder($orderId, sprintf('minpin-capture-%d-%s', (int) $payment->getId(), $bookingUid));
        } catch (PayPalRefusedException $e) {
            // Perhaps captured by a parallel request; the order knows.
            $refused = $e;
            $order   = $client->getOrder($orderId);
        }
        $event = $this->captureEvent($order);
        if ($event !== null) {
            return $event;
        }
        if ($refused !== null) {
            throw new GatewayRejectedException($refused->getMessage(), previous: $refused);
        }

        throw new \RuntimeException('PayPal answered a capture without its result.');
    }

    /**
     * PayPal keeps request ids for a limited time, so a repeat first looks for the refund it may
     * have made before: the money never goes back twice.
     */
    public function refund(Payment $payment, Money $amount, ?string $reason = null, ?int $refundId = null): RefundResult
    {
        $orderId = (string) $payment->getGatewayPaymentId();
        if ($orderId === '' || $refundId === null) {
            throw new GatewayRejectedException('The payment has no PayPal order to refund.');
        }
        $this->assertSameMode($payment);

        $client = $this->client();
        try {
            [$captureId, $customId, $made] = $this->refundableCapture($client, $payment);
            $reference = PayPalReference::parse($customId);
            $ours      = (string) new PayPalReference((int) $payment->getId(), $reference?->bookingUid ?? 'unknown', $refundId);
            $refund    = null;
            foreach ($made as $candidate) {
                if (($candidate['custom_id'] ?? null) === $ours) {
                    $refund = $candidate;
                }
            }
            // The admin's free-text reason stays with us: PayPal would show it to the customer.
            $refund ??= $client->refundCapture(
                $captureId,
                ['amount' => PayPalAmount::toApi($amount), 'custom_id' => $ours],
                sprintf('minpin-refund-%d-%s', $refundId, $captureId),
            );
        } catch (PayPalRefusedException $e) {
            throw new GatewayRejectedException($e->getMessage(), previous: $e);
        }

        if (!is_string($refund['id'] ?? null)) {
            throw new \RuntimeException('PayPal answered without a refund id.');
        }
        $status = (string) ($refund['status'] ?? '');
        if (in_array($status, ['FAILED', 'CANCELLED'], true)) {
            throw new GatewayRejectedException(sprintf('PayPal refund %s.', strtolower($status)));
        }

        return new RefundResult($refund['id'], $status === 'COMPLETED' ? 'completed' : 'pending', ['id' => $refund['id'], 'status' => $status]);
    }

    // --- Webhook ---

    public function webhookHeaders(): array
    {
        return array_keys(PayPalWebhook::HEADERS);
    }

    public function handleWebhook(string $rawBody, string $signatureHeader): ?PaymentEvent
    {
        $config = $this->config();
        if (!$config->canVerifyWebhooks()) {
            throw new \RuntimeException('The PayPal keys or the webhook id are not set.');
        }
        $webhook = PayPalWebhook::read($rawBody, $signatureHeader);

        // Not about our payments: true or forged, there is nothing to do and nothing to ask PayPal.
        $isCapture = in_array($webhook->type, self::CAPTURE_EVENTS, true);
        $customId  = $webhook->resource['custom_id'] ?? null;
        if (
            (!$isCapture && !in_array($webhook->type, self::REFUND_EVENTS, true))
            || ($isCapture || $customId !== null) && PayPalReference::parse($customId) === null
        ) {
            return null;
        }

        if (!($this->mayVerify)()) {
            throw new WebhookThrottledException('Too many events to check.');
        }
        if (!$this->client()->isGenuineEvent($webhook->signature, $webhook->body)) {
            throw new \RuntimeException('PayPal did not sign this event for our webhook.');
        }
        ($this->verified ?? static fn () => null)();

        return $isCapture ? $this->capturedNow($webhook) : $this->refundEvent($webhook);
    }

    private function capturedNow(PayPalWebhook $webhook): PaymentEvent
    {
        $client  = $this->client();
        $capture = $webhook->resource;
        $orderId = $capture['supplementary_data']['related_ids']['order_id']
            ?? $client->getCapture((string) ($capture['id'] ?? ''))['supplementary_data']['related_ids']['order_id']
            ?? '';
        $event = $this->captureEvent($client->getOrder((string) $orderId), $webhook);
        if ($event === null || ($webhook->type === 'PAYMENT.CAPTURE.COMPLETED' && $event->getKind() !== 'payment_captured')) {
            throw new \RuntimeException('The PayPal order does not show this capture yet.'); // delivered again later
        }

        return $event;
    }

    /**
     * A refund knows its capture, and the capture knows the order and our payment. One made in the
     * PayPal dashboard is found the same way.
     */
    private function refundEvent(PayPalWebhook $webhook): ?PaymentEvent
    {
        $resource  = $webhook->resource;
        $captureId = '';
        foreach ((array) ($resource['links'] ?? []) as $link) {
            if (
                in_array($link['rel'] ?? null, ['up', 'self'], true)
                && preg_match('#/v2/payments/captures/([A-Z0-9]+)$#D', (string) ($link['href'] ?? ''), $m) === 1
            ) {
                $captureId = $m[1];
            }
        }
        if ($captureId === '' || !is_string($resource['id'] ?? null)) {
            throw new \RuntimeException('The PayPal refund does not name its capture.');
        }
        $capture   = $this->client()->getCapture($captureId);
        $reference = PayPalReference::parse($capture['custom_id'] ?? null);
        if ($reference === null) {
            return null; // another product on the same PayPal account
        }

        $kind = $webhook->type === 'PAYMENT.CAPTURE.REVERSED' ? 'refund_completed' : match ((string) ($resource['status'] ?? '')) {
            'COMPLETED'           => 'refund_completed',
            'FAILED', 'CANCELLED' => 'refund_failed',
            default               => 'refund_pending',
        };

        return $this->event($kind, $webhook->id, $reference->paymentId, [
            'paypal_event' => $webhook->type, 'gateway_refund_id' => $resource['id'],
        ], new GatewayEventDetails(
            gateway: self::ID,
            gatewayPaymentId: (string) ($capture['supplementary_data']['related_ids']['order_id'] ?? ''),
            mode: $this->getMode(),
            amount: PayPalAmount::fromApi($resource['amount'] ?? null),
            bookingUid: $reference->bookingUid,
            gatewayRefundId: $resource['id'],
            refundId: PayPalReference::parse($resource['custom_id'] ?? null)?->refundId,
        ));
    }

    // --- Reading PayPal's answers ---

    /**
     * What happened to the money of this order; null when it was never captured.
     *
     * Without a webhook the event id is made of the capture and its outcome, so a repeated answer
     * is recorded once.
     *
     * @param array<string, mixed> $order
     */
    private function captureEvent(array $order, ?PayPalWebhook $webhook = null): ?PaymentEvent
    {
        $unit = $order['purchase_units'][0] ?? [];
        $best = null;
        foreach ((array) ($unit['payments']['captures'] ?? []) as $capture) {
            $rank = array_search($capture['status'] ?? null, array_keys(self::CAPTURE_KINDS), true);
            if ($rank === false) {
                throw new \RuntimeException('PayPal answered with an unknown capture status.');
            }
            if ($best === null || $rank < $best[0]) {
                $best = [$rank, $capture];
            }
        }
        if ($best === null) {
            return null;
        }

        $capture   = $best[1];
        $captureId = (string) ($capture['id'] ?? '');
        $kind      = self::CAPTURE_KINDS[$capture['status']];
        $reference = PayPalReference::parse($capture['custom_id'] ?? $unit['custom_id'] ?? null);
        $notes     = ['gateway_payment_id' => (string) ($order['id'] ?? ''), 'gateway_capture_id' => $captureId];
        if ($webhook !== null) {
            $notes['paypal_event'] = $webhook->type;
        }
        if (is_string($capture['status_details']['reason'] ?? null)) {
            $notes['reason'] = $capture['status_details']['reason'];
        }

        return $this->event($kind, $webhook?->id ?? "paypal:{$captureId}:{$kind}", $reference?->paymentId ?? 0, $notes, new GatewayEventDetails(
            gateway: self::ID,
            gatewayPaymentId: (string) ($order['id'] ?? ''),
            mode: $this->getMode(),
            amount: PayPalAmount::fromApi($capture['amount'] ?? null),
            bookingUid: $reference?->bookingUid ?? '',
            payee: (string) ($capture['payee']['merchant_id'] ?? $unit['payee']['merchant_id'] ?? ''),
            captureId: $captureId,
        ));
    }

    /**
     * @return array{string, mixed, list<array<string, mixed>>} capture id, its custom_id, refunds made so far
     */
    private function refundableCapture(PayPalClient $client, Payment $payment): array
    {
        $saved = $payment->getGatewayNote('capture_id');
        try {
            $unit = $client->getOrder((string) $payment->getGatewayPaymentId())['purchase_units'][0] ?? [];
            foreach ((array) ($unit['payments']['captures'] ?? []) as $capture) {
                if ($saved === null ? ($capture['status'] ?? '') !== 'DECLINED' : ($capture['id'] ?? null) === $saved) {
                    return [(string) $capture['id'], $capture['custom_id'] ?? $unit['custom_id'] ?? null, array_values((array) ($unit['payments']['refunds'] ?? []))];
                }
            }
            throw new GatewayRejectedException('The PayPal order has no captured money to refund.');
        } catch (PayPalRefusedException $e) {
            if ($e->httpStatus !== 404 || $saved === null) {
                throw $e;
            }
        }

        // PayPal no longer shows the order. An untouched capture proves that we have not refunded yet.
        $capture = $client->getCapture($saved);
        if (($capture['status'] ?? '') !== 'COMPLETED') {
            throw new \RuntimeException('PayPal does not show earlier refunds of this payment. Check it there.');
        }

        return [$saved, $capture['custom_id'] ?? null, []];
    }

    /** @param array<string, string> $notes kept with the event row; no customer data */
    private function event(string $kind, string $id, int $paymentId, array $notes, GatewayEventDetails $details): PaymentEvent
    {
        $event = new PaymentEvent();
        $event->setKind($kind);
        $event->setPaymentId($paymentId);
        $event->setGatewayEventId($id);
        $event->setAmount($details->amount?->getAmount());
        $event->setMetadata((string) json_encode($notes + ['currency' => $details->amount?->getCurrency()]));
        $event->setDetails($details);

        return $event;
    }

    // --- Helpers ---

    private function assertSameMode(Payment $payment): void
    {
        if ($payment->getGatewayMode() !== $this->getMode()) {
            throw new GatewayRejectedException(sprintf('The payment was made in the %s mode.', $payment->getGatewayMode()));
        }
    }

    private function config(): PayPalConfig
    {
        return ($this->config)();
    }

    private function client(): PayPalClient
    {
        $config = $this->config();
        if (!$config->canCallPayPal()) {
            throw new GatewayRejectedException('The PayPal client id or secret is missing.');
        }

        return ($this->client)($config);
    }
}
