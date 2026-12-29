<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Enums;

/**
 * WC-aligned 9-status booking FSM.
 *
 * All 9 canonical values are accepted via self::from(). Unknown values throw \ValueError.
 * Graceful degradation (fallback to Draft) is handled by the caller (e.g. Booking::fromRow).
 */
enum BookingStatus: string
{
    case Draft     = 'draft';
    case Pending   = 'pending';
    case OnHold    = 'on-hold';
    case Confirmed = 'confirmed';
    case Completed = 'completed';
    case NoShow    = 'no-show';
    case Cancelled = 'cancelled';
    case Failed    = 'failed';
    case Refunded  = 'refunded';

    // -----------------------------------------------------------------------
    // FSM
    // -----------------------------------------------------------------------

    /**
     * Allowed FSM transitions per root spec §1.1 (WC-aligned 9-status matrix).
     *
     *
     * Matrix (source → allowed targets):
     *   draft     → pending, on-hold, confirmed, cancelled
     *   pending   → on-hold, confirmed, cancelled, failed
     *   on-hold   → confirmed, cancelled, failed
     *   confirmed → pending, completed, no-show, cancelled, refunded
     *   completed → confirmed (pressed too early), refunded
     *   no-show   → confirmed, completed, refunded
     *   cancelled → pending, refunded
     *   failed    → pending, cancelled
     *   refunded  → pending (the money went back, the visit stays)
     *
     * @return BookingStatus[]
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft     => [self::Pending, self::OnHold, self::Confirmed, self::Cancelled],
            self::Pending   => [self::OnHold, self::Confirmed, self::Cancelled, self::Failed],
            self::OnHold    => [self::Confirmed, self::Cancelled, self::Failed],
            self::Confirmed => [self::Pending, self::Completed, self::NoShow, self::Cancelled, self::Refunded],
            self::Completed => [self::Confirmed, self::Refunded],
            self::NoShow    => [self::Confirmed, self::Completed, self::Refunded],
            self::Cancelled => [self::Pending, self::Refunded],
            self::Failed    => [self::Pending, self::Cancelled],
            self::Refunded  => [self::Pending],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    public function isFinal(): bool
    {
        return empty($this->allowedTransitions());
    }

    public function isBlocking(): bool
    {
        return in_array($this, self::blockingStatuses(), true);
    }

    /**
     * Statuses that occupy capacity slots and block availability queries.
     *
     * Includes NoShow per spec §3.2 — a no-show reservation already consumed
     * the slot and must continue to block retroactive availability queries.
     *
     * @return BookingStatus[]
     */
    public static function blockingStatuses(): array
    {
        return [self::Pending, self::OnHold, self::Confirmed, self::NoShow];
    }

    /** The visit is still expected to happen: awaiting confirmation or confirmed. */
    public function isActive(): bool
    {
        return in_array($this, self::activeStatuses(), true);
    }

    /** @return BookingStatus[] */
    public static function activeStatuses(): array
    {
        return [self::Pending, self::OnHold, self::Confirmed];
    }

    // -----------------------------------------------------------------------
    // Presentation
    // -----------------------------------------------------------------------

    public function label(): string
    {
        $label = match ($this) {
            self::Draft     => __('Draft', 'minpin'),
            self::Pending   => __('Pending', 'minpin'),
            self::OnHold    => __('On Hold', 'minpin'),
            self::Confirmed => __('Confirmed', 'minpin'),
            self::Completed => __('Completed', 'minpin'),
            self::NoShow    => __('No Show', 'minpin'),
            self::Cancelled => __('Cancelled', 'minpin'),
            self::Failed    => __('Failed', 'minpin'),
            self::Refunded  => __('Refunded', 'minpin'),
        };

        if (function_exists('apply_filters')) {
            return apply_filters('minpin_booking_status_label', $label, $this);
        }

        return $label;
    }

    public function color(): string
    {
        $color = match ($this) {
            self::Draft     => '#adb5bd',
            self::Pending   => '#f0ad4e',
            self::OnHold    => '#5bc0de',
            self::Confirmed => '#5cb85c',
            self::Completed => '#337ab7',
            self::NoShow    => '#868e96',
            self::Cancelled => '#d9534f',
            self::Failed    => '#c9302c',
            self::Refunded  => '#6f42c1',
        };

        if (function_exists('apply_filters')) {
            return apply_filters('minpin_booking_status_color', $color, $this);
        }

        return $color;
    }

    // -----------------------------------------------------------------------
    // Serialization
    // -----------------------------------------------------------------------

    /**
     * @return array{value: string, label: string, color: string}
     */
    public function toArray(): array
    {
        return [
            'value' => $this->value,
            'label' => $this->label(),
            'color' => $this->color(),
        ];
    }

    /**
     * @return string[]
     */
    public static function schema(): array
    {
        return array_map(
            static fn (self $case): string => $case->value,
            self::cases(),
        );
    }
}
