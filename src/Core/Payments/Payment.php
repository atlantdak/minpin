<?php

declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.

namespace MinPin\Core\Payments;

use MinPin\Core\Entity\AbstractEntity;
use MinPin\Core\Enums\PaymentStatus;
use MinPin\Core\Exceptions\InvalidTransitionException;
use MinPin\Core\Log;
use MinPin\Core\ValueObjects\Money;

class Payment extends AbstractEntity
{
    private string $moduleType = '';
    private int $moduleBookingId = 0;
    private string $gateway = '';
    private ?string $gatewayPaymentId = null;
    private string $gatewayMode = 'live';
    private Money $amount;
    private PaymentStatus $status = PaymentStatus::Pending;
    private string $paymentType = 'full';
    private ?int $employeeId = null;
    private ?int $customerId = null;
    private string $description = '';
    private ?string $metadata = null;
    private ?string $paidAt = null;
    private ?string $refundedAt = null;
    private ?string $createdAt = null;
    private ?string $updatedAt = null;
    /** M2 schema column: UTC timestamp when the payment row was created. */
    private ?string $dateCreatedGmt = null;
    /** M2 schema column: UTC timestamp when the gateway confirmed the payment (= paid_at equivalent). */
    private ?string $dateProcessedGmt = null;

    public function __construct(?int $id = null)
    {
        parent::__construct($id);
        $this->amount = Money::zero();
    }

    public function getModuleType(): string
    {
        return $this->moduleType;
    }

    public function setModuleType(string $moduleType): void
    {
        $old = $this->moduleType;
        $this->trackChange('module_type', $old, $moduleType);
        $this->moduleType = $moduleType;
    }

    public function getModuleBookingId(): int
    {
        return $this->moduleBookingId;
    }

    public function setModuleBookingId(int $moduleBookingId): void
    {
        $old = $this->moduleBookingId;
        $this->trackChange('module_booking_id', $old, $moduleBookingId);
        $this->moduleBookingId = $moduleBookingId;
    }

    public function getGateway(): string
    {
        return $this->gateway;
    }

    public function setGateway(string $gateway): void
    {
        $old = $this->gateway;
        $this->trackChange('gateway', $old, $gateway);
        $this->gateway = $gateway;
    }

    public function getGatewayPaymentId(): ?string
    {
        return $this->gatewayPaymentId;
    }

    public function setGatewayPaymentId(?string $gatewayPaymentId): void
    {
        $old = $this->gatewayPaymentId;
        $this->trackChange('gateway_payment_id', $old, $gatewayPaymentId);
        $this->gatewayPaymentId = $gatewayPaymentId;
    }

    public function getGatewayMode(): string
    {
        return $this->gatewayMode;
    }

    public function setGatewayMode(string $gatewayMode): void
    {
        $old = $this->gatewayMode;
        $this->trackChange('gateway_mode', $old, $gatewayMode);
        $this->gatewayMode = $gatewayMode;
    }

    public function getAmount(): Money
    {
        return $this->amount;
    }

    public function setAmount(Money $amount): void
    {
        $old = $this->amount;
        $this->trackChange('amount', $old, $amount);
        $this->amount = $amount;
    }

    public function getStatus(): PaymentStatus
    {
        return $this->status;
    }

    public function getPaymentType(): string
    {
        return $this->paymentType;
    }

    public function setPaymentType(string $paymentType): void
    {
        $old = $this->paymentType;
        $this->trackChange('payment_type', $old, $paymentType);
        $this->paymentType = $paymentType;
    }

    public function getEmployeeId(): ?int
    {
        return $this->employeeId;
    }

    public function setEmployeeId(?int $employeeId): void
    {
        $old = $this->employeeId;
        $this->trackChange('employee_id', $old, $employeeId);
        $this->employeeId = $employeeId;
    }

    public function getCustomerId(): ?int
    {
        return $this->customerId;
    }

    public function setCustomerId(?int $customerId): void
    {
        $old = $this->customerId;
        $this->trackChange('customer_id', $old, $customerId);
        $this->customerId = $customerId;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function setDescription(string $description): void
    {
        $old = $this->description;
        $this->trackChange('description', $old, $description);
        $this->description = $description;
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

    /** A fact the gateway told us about this payment; kept in the metadata. */
    public function getGatewayNote(string $name): ?string
    {
        $value = json_decode((string) $this->metadata, true)[$name] ?? null;

        return is_string($value) ? $value : null;
    }

    /** @param array<string, string> $notes added to what the metadata holds */
    public function addGatewayNotes(array $notes): void
    {
        $known = json_decode((string) $this->metadata, true);
        $all   = $notes + (is_array($known) ? $known : []);
        if ($all !== [] && $all != $known) {
            $this->setMetadata((string) json_encode($all));
        }
    }

    /** Declined cards of this one attempt. */
    public function declines(): int
    {
        return (int) $this->getGatewayNote('declines');
    }

    public function countDecline(string $gatewayPaymentId): void
    {
        if (($this->gatewayPaymentId ?? '') === '' && $gatewayPaymentId !== '') {
            $this->setGatewayPaymentId($gatewayPaymentId);
        }
        $this->addGatewayNotes(['declines' => (string) ($this->declines() + 1)]);
    }

    public function getPaidAt(): ?string
    {
        return $this->paidAt;
    }

    public function getRefundedAt(): ?string
    {
        return $this->refundedAt;
    }

    public function getCreatedAt(): ?string
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?string
    {
        return $this->updatedAt;
    }

    public function getDateCreatedGmt(): ?string
    {
        return $this->dateCreatedGmt;
    }

    public function setDateCreatedGmt(?string $dateCreatedGmt): void
    {
        $old = $this->dateCreatedGmt;
        $this->trackChange('date_created_gmt', $old, $dateCreatedGmt);
        $this->dateCreatedGmt = $dateCreatedGmt;
    }

    public function getDateProcessedGmt(): ?string
    {
        return $this->dateProcessedGmt;
    }

    public function setDateProcessedGmt(?string $dateProcessedGmt): void
    {
        $old = $this->dateProcessedGmt;
        $this->trackChange('date_processed_gmt', $old, $dateProcessedGmt);
        $this->dateProcessedGmt = $dateProcessedGmt;
    }

    public function transitionTo(PaymentStatus $new): void
    {
        if (!$this->status->canTransitionTo($new)) {
            throw InvalidTransitionException::forStatus($this->status->value, $new->value);
        }

        $old = $this->status;
        $this->trackChange('status', $old->value, $new->value);
        $this->status = $new;

        if ($new === PaymentStatus::Completed) {
            $this->paidAt = gmdate('Y-m-d H:i:s');
        }

        // Refunds are kept in the minpin_refunds table; refunded_at is not written.
    }

    /**
     * The gateway proved that it holds the money. Unlike transitionTo() this also completes a
     * payment closed on our side meanwhile (failed, cancelled): refusing would lose it (spec F25).
     */
    public function markCaptured(string $gatewayPaymentId): void
    {
        if (($this->gatewayPaymentId ?? '') === '' && $gatewayPaymentId !== '') {
            $this->setGatewayPaymentId($gatewayPaymentId);
        }
        if ($this->status === PaymentStatus::Completed) {
            return;
        }
        $now = gmdate('Y-m-d H:i:s');
        $this->trackChange('status', $this->status->value, PaymentStatus::Completed->value);
        $this->trackChange('paid_at', $this->paidAt, $now);
        $this->status = PaymentStatus::Completed;
        $this->paidAt = $now;
        $this->setDateProcessedGmt($now);
    }

    /**
     * The bank holds the money. Also for a payment closed on our side before: the money is blocked
     * all the same. A hold that has already ended is not brought back by a late message.
     */
    public function markAuthorized(string $gatewayPaymentId, ?int $heldUntil): void
    {
        if ($this->status === PaymentStatus::Completed || $this->wasHeld()) {
            return;
        }
        if (($this->gatewayPaymentId ?? '') === '' && $gatewayPaymentId !== '') {
            $this->setGatewayPaymentId($gatewayPaymentId);
        }
        $this->addGatewayNotes([
            'held_amount' => $this->amount->getAmount(),
            'held_until'  => $heldUntil !== null ? gmdate('Y-m-d H:i:s', $heldUntil) : '',
        ]);
        $this->trackChange('status', $this->status->value, PaymentStatus::Authorized->value);
        $this->status = PaymentStatus::Authorized;
    }

    public function wasHeld(): bool
    {
        return $this->getGatewayNote('held_amount') !== null;
    }

    /** When the hold ends by itself, UTC; null when it is not known. */
    public function getHeldUntilGmt(): ?string
    {
        return $this->getGatewayNote('held_until') ?: null;
    }

    /** Staff received the money without MinPin and writes it down. */
    public function markRecorded(string $paidAtGmt): void
    {
        $this->trackChange('status', $this->status->value, PaymentStatus::Completed->value);
        $this->trackChange('paid_at', $this->paidAt, $paidAtGmt);
        $this->status = PaymentStatus::Completed;
        $this->paidAt = $paidAtGmt;
        $this->setDateProcessedGmt($paidAtGmt);
    }

    /** The record was a mistake: there was no such money. The row stays, as cancelled. */
    public function cancelRecord(): void
    {
        if ($this->status !== PaymentStatus::Completed || !OfflinePayments::isOffline($this)) {
            throw new \LogicException('Only a payment recorded by hand can be cancelled after it is completed.');
        }
        $this->trackChange('status', $this->status->value, PaymentStatus::Cancelled->value);
        $this->status = PaymentStatus::Cancelled;
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'module_type' => $this->moduleType,
            'module_booking_id' => $this->moduleBookingId,
            'gateway' => $this->gateway,
            'gateway_payment_id' => $this->gatewayPaymentId,
            'gateway_mode' => $this->gatewayMode,
            'amount' => $this->amount->getAmount(),
            'currency' => $this->amount->getCurrency(),
            'status' => $this->status->value,
            'payment_type' => $this->paymentType,
            'employee_id' => $this->employeeId,
            'customer_id' => $this->customerId,
            'description' => $this->description,
            'metadata' => $this->metadata,
            'paid_at' => $this->paidAt,
            'refunded_at' => $this->refundedAt,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
            'date_created_gmt' => $this->dateCreatedGmt,
            'date_processed_gmt' => $this->dateProcessedGmt,
        ];
    }

    public static function fromRow(array $row): self
    {
        $payment = new self(isset($row['id']) ? (int) $row['id'] : null);
        $payment->moduleType = (string) ($row['module_type'] ?? '');
        $payment->moduleBookingId = (int) ($row['module_booking_id'] ?? 0);
        $payment->gateway = (string) ($row['gateway'] ?? '');
        $payment->gatewayPaymentId = $row['gateway_payment_id'] ?? null;
        $payment->gatewayMode = (string) ($row['gateway_mode'] ?? 'live');
        $payment->amount = Money::from(
            (string) ($row['amount'] ?? '0'),
            (string) ($row['currency'] ?? 'USD'),
        );
        try {
            $payment->status = PaymentStatus::from((string) ($row['status'] ?? 'pending'));
        } catch (\ValueError) {
            $payment->status = PaymentStatus::Pending;
            $paymentId = $row['id'] ?? 'unknown';
            Log::error(sprintf(
                '[MinPin WARNING] Payment::fromRow(): unknown status "%s" for payment id=%s, falling back to pending.',
                $row['status'] ?? '',
                $paymentId,
            ));
        }
        $payment->paymentType = (string) ($row['payment_type'] ?? 'full');
        $payment->employeeId = isset($row['employee_id']) ? (int) $row['employee_id'] : null;
        $payment->customerId = isset($row['customer_id']) ? (int) $row['customer_id'] : null;
        $payment->description = (string) ($row['description'] ?? '');
        $payment->metadata = $row['metadata'] ?? null;
        $payment->paidAt = $row['paid_at'] ?? null;
        $payment->refundedAt = $row['refunded_at'] ?? null;
        $payment->createdAt = $row['created_at'] ?? null;
        $payment->updatedAt = $row['updated_at'] ?? null;
        $payment->dateCreatedGmt = $row['date_created_gmt'] ?? null;
        $payment->dateProcessedGmt = $row['date_processed_gmt'] ?? null;
        $payment->markClean();

        return $payment;
    }
}
