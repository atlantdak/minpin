<?php

declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.

namespace MinPin\Modules\Appointment\Entities;

use MinPin\Core\Entity\AbstractEntity;
use MinPin\Core\Exceptions\InvalidTransitionException;
use MinPin\Core\Log;
use MinPin\Core\ValueObjects\Money;
use MinPin\Modules\Appointment\Enums\BookingOrigin;
use MinPin\Modules\Appointment\Enums\BookingStatus;
use MinPin\Modules\Appointment\Enums\CancelledBy;
use MinPin\Modules\Appointment\Enums\CancelReason;

class Booking extends AbstractEntity
{
    private string $uid = '';
    private ?int $customerId = null;
    private BookingStatus $status = BookingStatus::Draft;
    private string $customerNotes = '';
    /** For staff only: never in emails, public answers or the export of personal data. */
    private string $internalNotes = '';
    private string $customerName = '';
    private string $customerEmail = '';
    private string $customerPhone = '';
    private ?int $couponId = null;
    private string $couponCode = '';
    /** Id of the coupon this booking has already counted; null = none counted. */
    private ?int $couponUsageCountedId = null;
    private ?int $expectingPaymentId = null;
    private bool $isAdminBooking = false;
    private ?int $createdBy = null;
    private ?BookingOrigin $origin = null;
    private ?string $createdAt = null;
    private ?string $updatedAt = null;

    // Canonical money fields (columns of the same names)
    private string $currency = 'USD';
    private Money $subtotal;
    private Money $discount;
    private Money $tax;
    private Money $total;
    private ?string $dateCreatedGmt = null;
    private ?string $dateModifiedGmt = null;
    private ?string $datePaidGmt = null;
    private ?string $dateCancelledGmt = null;
    /** null: not cancelled, or cancelled before this was recorded. */
    private ?Cancellation $cancellation = null;
    /** UTC deadline of an online payment; the booking is released after it. */
    private ?string $paymentDueGmt = null;
    /** UTC moment the customer accepted the terms page; null = was not asked. */
    private ?string $termsAcceptedGmt = null;

    // Amendment G: Lazy loaders
    private ?\Closure $reservationsLoader = null;
    private ?\Closure $paymentsLoader = null;
    private ?array $cachedReservations = null;

    public function __construct(?int $id = null)
    {
        parent::__construct($id);
        $this->subtotal = Money::zero($this->currency);
        $this->discount = Money::zero($this->currency);
        $this->tax = Money::zero($this->currency);
        $this->total = Money::zero($this->currency);
    }

    // --- Getters ---

    public function getUid(): string { return $this->uid; }
    public function getCustomerId(): ?int { return $this->customerId; }
    public function getStatus(): BookingStatus { return $this->status; }
    public function getCustomerNotes(): string { return $this->customerNotes; }
    public function getInternalNotes(): string { return $this->internalNotes; }
    public function getCustomerName(): string { return $this->customerName; }
    public function getCustomerEmail(): string { return $this->customerEmail; }
    public function getCustomerPhone(): string { return $this->customerPhone; }
    public function getCouponId(): ?int { return $this->couponId; }
    public function getCouponCode(): string { return $this->couponCode; }
    public function getCouponUsageCountedId(): ?int { return $this->couponUsageCountedId; }
    public function getExpectingPaymentId(): ?int { return $this->expectingPaymentId; }
    public function isAdminBooking(): bool { return $this->isAdminBooking; }
    public function getCreatedBy(): ?int { return $this->createdBy; }
    /** null: unknown. */
    public function getOrigin(): ?BookingOrigin { return $this->origin; }
    public function getCreatedAt(): ?string { return $this->createdAt; }
    public function getUpdatedAt(): ?string { return $this->updatedAt; }

    // Canonical money getters
    public function getCurrency(): string { return $this->currency; }
    public function getSubtotal(): Money { return $this->subtotal; }
    public function getDiscount(): Money { return $this->discount; }
    public function getTax(): Money { return $this->tax; }
    public function getTotal(): Money { return $this->total; }
    public function getDateCreatedGmt(): ?string { return $this->dateCreatedGmt; }
    public function getDateModifiedGmt(): ?string { return $this->dateModifiedGmt; }
    public function getDatePaidGmt(): ?string { return $this->datePaidGmt; }
    public function getDateCancelledGmt(): ?string { return $this->dateCancelledGmt; }
    public function getCancellation(): ?Cancellation { return $this->cancellation; }
    public function getPaymentDueGmt(): ?string { return $this->paymentDueGmt; }
    public function getTermsAcceptedGmt(): ?string { return $this->termsAcceptedGmt; }

    // --- Setters ---

    public function setUid(string $v): void { $this->trackChange('uid', $this->uid, $v); $this->uid = $v; }
    public function setCustomerId(?int $v): void { $this->trackChange('customer_id', $this->customerId, $v); $this->customerId = $v; }
    public function setCustomerNotes(string $v): void { $this->trackChange('customer_notes', $this->customerNotes, $v); $this->customerNotes = $v; }
    public function setInternalNotes(string $v): void { $this->trackChange('internal_notes', $this->internalNotes, $v); $this->internalNotes = $v; }
    public function setCustomerName(string $v): void { $this->trackChange('customer_name', $this->customerName, $v); $this->customerName = $v; }
    public function setCustomerEmail(string $v): void { $this->trackChange('customer_email', $this->customerEmail, $v); $this->customerEmail = $v; }
    public function setCustomerPhone(string $v): void { $this->trackChange('customer_phone', $this->customerPhone, $v); $this->customerPhone = $v; }
    public function setCouponId(?int $v): void { $this->trackChange('coupon_id', $this->couponId, $v); $this->couponId = $v; }
    public function setCouponCode(string $v): void { $this->trackChange('coupon_code', $this->couponCode, $v); $this->couponCode = $v; }
    public function setCouponUsageCountedId(?int $v): void { $this->trackChange('coupon_usage_counted_id', $this->couponUsageCountedId, $v); $this->couponUsageCountedId = $v; }
    public function setIsAdminBooking(bool $v): void { $this->trackChange('is_admin_booking', $this->isAdminBooking ? 1 : 0, $v ? 1 : 0); $this->isAdminBooking = $v; }
    public function setCreatedBy(?int $v): void { $this->trackChange('created_by', $this->createdBy, $v); $this->createdBy = $v; }
    public function setOrigin(BookingOrigin $v): void { $this->trackChange('origin', (string) $this->origin?->value, $v->value); $this->origin = $v; }

    // Canonical money setters
    public function setCurrency(string $v): void { $this->trackChange('currency', $this->currency, $v); $this->currency = $v; }
    public function setSubtotal(Money $v): void { $this->trackChange('subtotal', $this->subtotal->getAmount(), $v->getAmount()); $this->subtotal = $v; }
    public function setDiscount(Money $v): void { $this->trackChange('discount', $this->discount->getAmount(), $v->getAmount()); $this->discount = $v; }
    public function setTax(Money $v): void { $this->trackChange('tax', $this->tax->getAmount(), $v->getAmount()); $this->tax = $v; }
    public function setTotal(Money $v): void { $this->trackChange('total', $this->total->getAmount(), $v->getAmount()); $this->total = $v; }
    public function setDateCreatedGmt(?string $v): void { $this->trackChange('date_created_gmt', $this->dateCreatedGmt, $v); $this->dateCreatedGmt = $v; }
    public function setDateModifiedGmt(?string $v): void { $this->trackChange('date_modified_gmt', $this->dateModifiedGmt, $v); $this->dateModifiedGmt = $v; }
    public function setDatePaidGmt(?string $v): void { $this->trackChange('date_paid_gmt', $this->datePaidGmt, $v); $this->datePaidGmt = $v; }
    public function setDateCancelledGmt(?string $v): void { $this->trackChange('date_cancelled_gmt', $this->dateCancelledGmt, $v); $this->dateCancelledGmt = $v; }
    public function setPaymentDueGmt(?string $v): void { $this->trackChange('payment_due_gmt', $this->paymentDueGmt, $v); $this->paymentDueGmt = $v; }
    public function setTermsAcceptedGmt(?string $v): void { $this->trackChange('terms_accepted_gmt', $this->termsAcceptedGmt, $v); $this->termsAcceptedGmt = $v; }

    public function setCancellation(?Cancellation $v): void
    {
        $old = self::cancellationColumns($this->cancellation);
        foreach (self::cancellationColumns($v) as $column => $value) {
            $this->trackChange($column, $old[$column], $value);
        }
        $this->cancellation = $v;
    }

    // --- Status ---

    public function transitionTo(BookingStatus $new): void
    {
        if (!$this->status->canTransitionTo($new)) {
            throw InvalidTransitionException::forStatus($this->status->value, $new->value);
        }
        $previous = $this->status;
        $this->trackChange('status', $this->status->value, $new->value);
        $this->status = $new;
        $this->syncDateCancelled($previous, $new);
        // Only a pending booking waits for payment: a stale deadline would release it again
        // the moment somebody puts it back to pending.
        if ($new !== BookingStatus::Pending) {
            $this->setPaymentDueGmt(null);
        }
    }

    /**
     * Keeps date_cancelled_gmt (UTC) in step with the status — the activity feed's
     * "booking cancelled" event reads it. Entering cancelled stamps it once (an existing
     * value is kept); reinstating a cancelled booking (cancelled → pending) clears it, with who
     * cancelled and why, so
     * an active booking does not show as cancelled and a later cancel gets a fresh time.
     * cancelled → refunded keeps it: the booking was cancelled, then refunded.
     */
    private function syncDateCancelled(BookingStatus $previous, BookingStatus $new): void
    {
        if ($new === BookingStatus::Cancelled) {
            if ($this->dateCancelledGmt === null || $this->dateCancelledGmt === '') {
                $this->setDateCancelledGmt(gmdate('Y-m-d H:i:s'));
            }
            return;
        }
        if ($previous === BookingStatus::Cancelled && $new === BookingStatus::Pending) {
            $this->setDateCancelledGmt(null);
            $this->setCancellation(null);
        }
    }

    /**
     * Set initial status directly without FSM validation.
     *
     * MUST only be called on new (unsaved) bookings to establish their initial
     * status. Using this on a persisted booking bypasses the transition guard
     * and is forbidden — callers should use transitionTo() for state changes.
     *
     * @throws \LogicException if called on a persisted booking (id != null)
     */
    public function setInitialStatus(BookingStatus $status): void
    {
        if (!$this->isNew()) {
            throw new \LogicException(
                'setInitialStatus() must only be called on new (unsaved) bookings. '
                . 'Use transitionTo() for status changes on existing bookings.',
            );
        }
        $previous = $this->status;
        $this->trackChange('status', $this->status->value, $status->value);
        $this->status = $status;
        $this->syncDateCancelled($previous, $status);
    }

    public function isDraft(): bool { return $this->status === BookingStatus::Draft; }
    public function isPending(): bool { return $this->status === BookingStatus::Pending; }
    public function isOnHold(): bool { return $this->status === BookingStatus::OnHold; }
    public function isConfirmed(): bool { return $this->status === BookingStatus::Confirmed; }
    public function isCompleted(): bool { return $this->status === BookingStatus::Completed; }
    public function isNoShow(): bool { return $this->status === BookingStatus::NoShow; }
    public function isCancelled(): bool { return $this->status === BookingStatus::Cancelled; }
    public function isFailed(): bool { return $this->status === BookingStatus::Failed; }
    public function isRefunded(): bool { return $this->status === BookingStatus::Refunded; }

    // --- Payment expectation ---

    public function expectPayment(int $paymentId): void
    {
        $this->trackChange('expecting_payment_id', $this->expectingPaymentId, $paymentId);
        $this->expectingPaymentId = $paymentId;
    }

    public function isExpectsPayment(): bool
    {
        return $this->expectingPaymentId !== null;
    }

    public function clearExpectingPayment(): void
    {
        $this->trackChange('expecting_payment_id', $this->expectingPaymentId, null);
        $this->expectingPaymentId = null;
    }

    // --- Coupon ---

    public function hasCoupon(): bool
    {
        return $this->couponId !== null && $this->couponId > 0;
    }

    // --- Amendment G: Lazy loaders ---

    public function setReservationsLoader(\Closure $loader): void
    {
        $this->reservationsLoader = $loader;
        $this->cachedReservations = null;
    }

    /** @return Reservation[] */
    public function getReservations(): array
    {
        if ($this->cachedReservations === null && $this->reservationsLoader !== null) {
            $this->cachedReservations = ($this->reservationsLoader)();
        }
        return $this->cachedReservations ?? [];
    }

    public function setPaymentsLoader(\Closure $loader): void
    {
        $this->paymentsLoader = $loader;
    }

    public function getPayments(): array
    {
        if ($this->paymentsLoader !== null) {
            return ($this->paymentsLoader)();
        }
        return [];
    }

    public function getPaidPrice(): Money
    {
        $paid = Money::zero($this->total->getCurrency());
        foreach ($this->getPayments() as $payment) {
            if ($payment->getStatus() === \MinPin\Core\Enums\PaymentStatus::Completed) {
                $paid = $paid->add($payment->getAmount());
            }
        }
        return $paid;
    }

    public function getToPayPrice(): Money
    {
        return $this->total->subtract($this->getPaidPrice());
    }

    // Amendment L4: array_values for sequential keys
    /** @return int[] */
    public function getServiceIds(): array
    {
        return array_values(array_unique(array_map(
            fn (Reservation $r) => $r->getServiceId(),
            $this->getReservations()
        )));
    }

    /** @return int[] */
    public function getEmployeeIds(): array
    {
        return array_values(array_unique(array_map(
            fn (Reservation $r) => $r->getEmployeeId(),
            $this->getReservations()
        )));
    }

    /** @return int[] */
    public function getLocationIds(): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn (Reservation $r) => $r->getLocationId(),
            $this->getReservations()
        ))));
    }

    // --- Serialization ---

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'uid' => $this->uid,
            'customer_id' => $this->customerId,
            'status' => $this->status->value,
            'customer_notes' => $this->customerNotes,
            'internal_notes' => $this->internalNotes,
            'customer_name' => $this->customerName,
            'customer_email' => $this->customerEmail,
            'customer_phone' => $this->customerPhone,
            'coupon_id' => $this->couponId,
            'coupon_code' => $this->couponCode,
            'coupon_usage_counted_id' => $this->couponUsageCountedId,
            'expecting_payment_id' => $this->expectingPaymentId,
            'is_admin_booking' => $this->isAdminBooking ? 1 : 0,
            'created_by' => $this->createdBy,
            'origin' => (string) $this->origin?->value,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
            'currency' => $this->currency,
            'subtotal' => $this->subtotal->getAmount(),
            'discount' => $this->discount->getAmount(),
            'tax' => $this->tax->getAmount(),
            'total' => $this->total->getAmount(),
            'date_created_gmt' => $this->dateCreatedGmt,
            'date_modified_gmt' => $this->dateModifiedGmt,
            'date_paid_gmt' => $this->datePaidGmt,
            'date_cancelled_gmt' => $this->dateCancelledGmt,
            'payment_due_gmt' => $this->paymentDueGmt,
            'terms_accepted_gmt' => $this->termsAcceptedGmt,
        ] + self::cancellationColumns($this->cancellation);
    }

    /** @return array{cancelled_by: string, cancelled_by_user: ?int, cancel_reason: string, cancel_note: string, cancel_customer_shown: int} */
    private static function cancellationColumns(?Cancellation $cancellation): array
    {
        return [
            'cancelled_by'          => (string) $cancellation?->by->value,
            'cancelled_by_user'     => $cancellation?->userId,
            'cancel_reason'         => (string) $cancellation?->reason?->value,
            'cancel_note'           => (string) $cancellation?->note,
            'cancel_customer_shown' => (int) $cancellation?->isCustomerShown,
        ];
    }

    public static function fromRow(array $row, string $currency = 'USD'): self
    {
        $entity = new self(isset($row['id']) ? (int) $row['id'] : null);
        $entity->uid = (string) ($row['uid'] ?? '');
        $entity->customerId = isset($row['customer_id']) ? (int) $row['customer_id'] : null;
        try {
            $entity->status = BookingStatus::from((string) ($row['status'] ?? 'draft'));
        } catch (\ValueError) {
            $entity->status = BookingStatus::Draft;
            $bookingId = $row['id'] ?? 'unknown';
            Log::error(sprintf(
                '[MinPin WARNING] Booking::fromRow(): unknown status "%s" for booking id=%s, falling back to draft.',
                $row['status'] ?? '',
                $bookingId,
            ));
        }
        $entity->customerNotes = (string) ($row['customer_notes'] ?? '');
        $entity->internalNotes = (string) ($row['internal_notes'] ?? '');
        $entity->customerName = (string) ($row['customer_name'] ?? '');
        $entity->customerEmail = (string) ($row['customer_email'] ?? '');
        $entity->customerPhone = (string) ($row['customer_phone'] ?? '');
        $entity->couponId = isset($row['coupon_id']) ? (int) $row['coupon_id'] : null;
        $entity->couponCode = (string) ($row['coupon_code'] ?? '');
        $entity->couponUsageCountedId = isset($row['coupon_usage_counted_id']) ? (int) $row['coupon_usage_counted_id'] : null;
        $entity->expectingPaymentId = isset($row['expecting_payment_id']) ? (int) $row['expecting_payment_id'] : null;
        $entity->isAdminBooking = (bool) ($row['is_admin_booking'] ?? false);
        $entity->createdBy = isset($row['created_by']) ? (int) $row['created_by'] : null;
        $entity->origin = BookingOrigin::tryFrom((string) ($row['origin'] ?? ''));
        $entity->createdAt = $row['created_at'] ?? null;
        $entity->updatedAt = $row['updated_at'] ?? null;

        $entity->currency = (string) ($row['currency'] ?? $currency);
        $entity->subtotal = Money::from((string) ($row['subtotal'] ?? '0'), $entity->currency);
        $entity->discount = Money::from((string) ($row['discount'] ?? '0'), $entity->currency);
        $entity->tax = Money::from((string) ($row['tax'] ?? '0'), $entity->currency);
        $entity->total = Money::from((string) ($row['total'] ?? '0'), $entity->currency);

        $entity->dateCreatedGmt   = $row['date_created_gmt']   ?? null;
        $entity->dateModifiedGmt  = $row['date_modified_gmt']  ?? null;
        $entity->datePaidGmt      = $row['date_paid_gmt']      ?? null;
        $entity->dateCancelledGmt = $row['date_cancelled_gmt'] ?? null;
        $entity->paymentDueGmt    = $row['payment_due_gmt']    ?? null;
        $entity->termsAcceptedGmt = $row['terms_accepted_gmt'] ?? null;

        $cancelledBy = CancelledBy::tryFrom((string) ($row['cancelled_by'] ?? ''));
        if ($cancelledBy !== null) {
            $entity->cancellation = new Cancellation(
                $cancelledBy,
                isset($row['cancelled_by_user']) ? (int) $row['cancelled_by_user'] : null,
                CancelReason::tryFrom((string) ($row['cancel_reason'] ?? '')),
                (string) ($row['cancel_note'] ?? ''),
                (bool) ($row['cancel_customer_shown'] ?? false),
            );
        }

        $entity->markClean();

        return $entity;
    }
}
