<?php

declare(strict_types=1);

namespace MinPin\Core\Payments;

use MinPin\Core\Entity\AbstractEntity;
use MinPin\Core\ValueObjects\Money;

/**
 * Refund entity — immutable WC-style child resource tied to a Payment.
 *
 * Spec: B-2 design §1.3 (Refund resource).
 *
 * Status values (3-state M9 model):
 *   pending   — gateway call made; awaiting async confirmation webhook.
 *   completed — refund confirmed (either sync gateway or webhook promotion).
 *   failed    — gateway-rejected refund OR admin-voided pending refund.
 *
 *               The 'failed' status covers two distinct business cases in the M9 model:
 *                 1. Gateway rejection: the external payment gateway declined or errored.
 *                 2. Admin void (DELETE /refunds/{id}): an admin cancels a pending refund
 *                    before it completes. The row is kept for audit purposes.
 *               A dedicated 'cancelled' status may be introduced in a future milestone
 *               to distinguish these two paths; for now 'failed' serves both.
 *
 * Immutable after creation: no PUT endpoint. Status advances only via webhook
 * (refund_completed → PaymentService::recordEvent) or manual reconciliation.
 * Completed refunds cannot be deleted (permanent audit trail).
 *
 * @see \MinPin\Core\Schema\Tables\RefundsTableSchema
 * @see \MinPin\Core\Payments\RefundIssuanceService
 */
class Refund extends AbstractEntity
{
    private int $paymentId = 0;
    private int $bookingId = 0;
    private Money $amount;
    private string $status = 'pending';
    private string $reason = '';
    private ?string $gatewayRefundId = null;
    private ?int $createdBy = null;
    private ?string $metadata = null;
    private ?string $dateCreatedGmt = null;
    private ?string $dateCompletedGmt = null;

    public function __construct(?int $id = null)
    {
        parent::__construct($id);
        $this->amount = Money::zero();
    }

    // -----------------------------------------------------------------------
    // Getters
    // -----------------------------------------------------------------------

    public function getPaymentId(): int { return $this->paymentId; }
    public function getBookingId(): int { return $this->bookingId; }
    public function getAmount(): Money { return $this->amount; }
    public function getStatus(): string { return $this->status; }
    public function getReason(): string { return $this->reason; }
    public function getGatewayRefundId(): ?string { return $this->gatewayRefundId; }
    public function getCreatedBy(): ?int { return $this->createdBy; }
    public function getMetadata(): ?string { return $this->metadata; }
    public function getDateCreatedGmt(): ?string { return $this->dateCreatedGmt; }
    public function getDateCompletedGmt(): ?string { return $this->dateCompletedGmt; }

    // -----------------------------------------------------------------------
    // Setters — all ChangeTracking-wired
    // -----------------------------------------------------------------------

    public function setPaymentId(int $v): void
    {
        $this->trackChange('payment_id', $this->paymentId, $v);
        $this->paymentId = $v;
    }

    public function setBookingId(int $v): void
    {
        $this->trackChange('booking_id', $this->bookingId, $v);
        $this->bookingId = $v;
    }

    public function setAmount(Money $v): void
    {
        $this->trackChange('amount', $this->amount->getAmount(), $v->getAmount());
        $this->amount = $v;
    }

    /**
     * Set refund status directly.
     *
     * Valid values: 'pending' | 'completed' | 'failed'.
     */
    public function setStatus(string $v): void
    {
        $this->trackChange('status', $this->status, $v);
        $this->status = $v;
    }

    public function setReason(string $v): void
    {
        $this->trackChange('reason', $this->reason, $v);
        $this->reason = $v;
    }

    public function setGatewayRefundId(?string $v): void
    {
        $this->trackChange('gateway_refund_id', $this->gatewayRefundId, $v);
        $this->gatewayRefundId = $v;
    }

    public function setCreatedBy(?int $v): void
    {
        $this->trackChange('created_by', $this->createdBy, $v);
        $this->createdBy = $v;
    }

    public function setMetadata(?string $v): void
    {
        $this->trackChange('metadata', $this->metadata, $v);
        $this->metadata = $v;
    }

    public function setDateCreatedGmt(?string $v): void
    {
        $this->trackChange('date_created_gmt', $this->dateCreatedGmt, $v);
        $this->dateCreatedGmt = $v;
    }

    public function setDateCompletedGmt(?string $v): void
    {
        $this->trackChange('date_completed_gmt', $this->dateCompletedGmt, $v);
        $this->dateCompletedGmt = $v;
    }

    /** Whether the visit stays although everything paid went back; see RefundRepository::lastKeepsBooking(). */
    public function keepsBooking(): bool
    {
        return (json_decode((string) $this->metadata, true)['keep_booking'] ?? false) === true;
    }

    public function setKeepsBooking(bool $keep): void
    {
        if ($keep === $this->keepsBooking()) {
            return;
        }
        $metadata = (array) json_decode((string) $this->metadata, true);
        unset($metadata['keep_booking']);
        $metadata = $keep ? ['keep_booking' => true] + $metadata : $metadata;
        $this->setMetadata($metadata === [] ? null : (string) json_encode($metadata));
    }

    // -----------------------------------------------------------------------
    // Status helpers
    // -----------------------------------------------------------------------

    public function isPending(): bool { return $this->status === 'pending'; }
    public function isCompleted(): bool { return $this->status === 'completed'; }
    public function isFailed(): bool { return $this->status === 'failed'; }

    // -----------------------------------------------------------------------
    // Serialization
    // -----------------------------------------------------------------------

    public function toArray(): array
    {
        return [
            'id'                => $this->id,
            'payment_id'        => $this->paymentId,
            'booking_id'        => $this->bookingId,
            'amount'            => $this->amount->getAmount(),
            'currency'          => $this->amount->getCurrency(),
            'status'            => $this->status,
            'reason'            => $this->reason,
            'gateway_refund_id' => $this->gatewayRefundId,
            'created_by'        => $this->createdBy,
            'metadata'          => $this->metadata,
            'date_created_gmt'  => $this->dateCreatedGmt,
            'date_completed_gmt' => $this->dateCompletedGmt,
        ];
    }

    public static function fromRow(array $row, string $currency = 'USD'): self
    {
        $entity = new self(isset($row['id']) ? (int) $row['id'] : null);
        $entity->paymentId = (int) ($row['payment_id'] ?? 0);
        $entity->bookingId = (int) ($row['booking_id'] ?? 0);
        $entity->amount = Money::from(
            (string) ($row['amount'] ?? '0'),
            (string) ($row['currency'] ?? $currency),
        );
        $entity->status = (string) ($row['status'] ?? 'pending');
        $entity->reason = (string) ($row['reason'] ?? '');
        $entity->gatewayRefundId = $row['gateway_refund_id'] ?? null;
        $entity->createdBy = isset($row['created_by']) ? (int) $row['created_by'] : null;
        $entity->metadata = $row['metadata'] ?? null;
        $entity->dateCreatedGmt = $row['date_created_gmt'] ?? null;
        $entity->dateCompletedGmt = $row['date_completed_gmt'] ?? null;
        $entity->markClean();

        return $entity;
    }
}
