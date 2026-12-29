<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\BookingService;

/**
 * Who writes a booking through BookingWritePipeline.
 *
 * admin          — capability check, working-period slot check,
 *                  a matched customer's profile is updated only with minpin_manage_customers.
 * publicCustomer — access is decided by the public controller; only offered slots;
 *                  a matched customer is linked, never edited; internal keys refused,
 *                  including confirm_break_overlap (the form never books into a break, §17.3).
 */
final class BookingWriteActor
{
    private const PUBLIC_FORBIDDEN_KEYS = ['id', 'customer_id', 'coupon_id', 'status', 'totals', 'confirm_break_overlap', 'customer_notes', 'internal_notes', 'cancellation'];

    private function __construct(private readonly bool $public)
    {
    }

    public static function admin(): self
    {
        return new self(false);
    }

    public static function publicCustomer(): self
    {
        return new self(true);
    }

    public function isPublic(): bool
    {
        return $this->public;
    }

    public function requiresCapability(): bool
    {
        return !$this->public;
    }

    public function slotCheckMode(): SlotCheckMode
    {
        return $this->public ? SlotCheckMode::OfferedSlot : SlotCheckMode::WorkingPeriod;
    }

    public function mayUpdateMatchedCustomer(): bool
    {
        return !$this->public;
    }

    public function activityActorType(): string
    {
        return $this->public ? 'customer' : 'user';
    }

    public function idempotencyKeyPrefix(): string
    {
        return $this->public ? 'public:' : '';
    }

    /** @return string[] */
    public function forbiddenPayloadKeys(): array
    {
        return $this->public ? self::PUBLIC_FORBIDDEN_KEYS : [];
    }
}
