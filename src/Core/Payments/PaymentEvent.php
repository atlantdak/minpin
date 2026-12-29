<?php

declare(strict_types=1);

namespace MinPin\Core\Payments;

use MinPin\Core\Entity\AbstractEntity;

class PaymentEvent extends AbstractEntity
{
    private int $paymentId = 0;
    private string $eventType = '';
    /**
     * Spec §4.4 kind taxonomy: 'payment_captured', 'payment_authorized', 'payment_failed', 'payment_voided',
     *                           'refund_pending', 'refund_completed', 'refund_failed'.
     * Set by gateway::handleWebhook(); used by PaymentService::recordEvent() routing.
     */
    private string $kind = '';
    private ?string $statusFrom = null;
    private ?string $statusTo = null;
    private ?string $amount = null;
    private ?string $gatewayEventId = null;
    private ?string $metadata = null;
    private ?string $createdAt = null;
    /** What the gateway says about its object; compared before use, never stored. */
    private ?GatewayEventDetails $details = null;

    public function __construct(?int $id = null)
    {
        parent::__construct($id);
    }

    public function getPaymentId(): int
    {
        return $this->paymentId;
    }

    public function setPaymentId(int $paymentId): void
    {
        $old = $this->paymentId;
        $this->trackChange('payment_id', $old, $paymentId);
        $this->paymentId = $paymentId;
    }

    public function getEventType(): string
    {
        return $this->eventType;
    }

    public function setEventType(string $eventType): void
    {
        $old = $this->eventType;
        $this->trackChange('event_type', $old, $eventType);
        $this->eventType = $eventType;
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function setKind(string $kind): void
    {
        $old = $this->kind;
        $this->trackChange('kind', $old, $kind);
        $this->kind = $kind;
    }

    public function getStatusFrom(): ?string
    {
        return $this->statusFrom;
    }

    public function setStatusFrom(?string $statusFrom): void
    {
        $old = $this->statusFrom;
        $this->trackChange('status_from', $old, $statusFrom);
        $this->statusFrom = $statusFrom;
    }

    public function getStatusTo(): ?string
    {
        return $this->statusTo;
    }

    public function setStatusTo(?string $statusTo): void
    {
        $old = $this->statusTo;
        $this->trackChange('status_to', $old, $statusTo);
        $this->statusTo = $statusTo;
    }

    public function getAmount(): ?string
    {
        return $this->amount;
    }

    public function setAmount(?string $amount): void
    {
        $old = $this->amount;
        $this->trackChange('amount', $old, $amount);
        $this->amount = $amount;
    }

    public function getGatewayEventId(): ?string
    {
        return $this->gatewayEventId;
    }

    public function setGatewayEventId(?string $gatewayEventId): void
    {
        $old = $this->gatewayEventId;
        $this->trackChange('gateway_event_id', $old, $gatewayEventId);
        $this->gatewayEventId = $gatewayEventId;
    }

    public function getMetadata(): ?string
    {
        return $this->metadata;
    }

    public function setMetadata(?string $metadata): void
    {
        $old = $this->metadata;
        $this->trackChange('metadata', $old, $metadata);
        $this->metadata = $metadata;
    }

    public function getDetails(): ?GatewayEventDetails
    {
        return $this->details;
    }

    public function setDetails(?GatewayEventDetails $details): void
    {
        $this->details = $details;
    }

    public function getCreatedAt(): ?string
    {
        return $this->createdAt;
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'payment_id' => $this->paymentId,
            'event_type' => $this->eventType,
            'kind' => $this->kind,
            'status_from' => $this->statusFrom,
            'status_to' => $this->statusTo,
            'amount' => $this->amount,
            'gateway_event_id' => $this->gatewayEventId,
            'metadata' => $this->metadata,
            'created_at' => $this->createdAt,
        ];
    }

    public static function fromRow(array $row): self
    {
        $event = new self(isset($row['id']) ? (int) $row['id'] : null);
        $event->paymentId = (int) ($row['payment_id'] ?? 0);
        $event->eventType = (string) ($row['event_type'] ?? '');
        $event->kind = (string) ($row['kind'] ?? '');
        $event->statusFrom = $row['status_from'] ?? null;
        $event->statusTo = $row['status_to'] ?? null;
        $event->amount = $row['amount'] ?? null;
        $event->gatewayEventId = $row['gateway_event_id'] ?? null;
        $event->metadata = $row['metadata'] ?? null;
        $event->createdAt = $row['created_at'] ?? null;
        $event->markClean();

        return $event;
    }
}
