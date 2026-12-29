<?php

declare(strict_types=1);

namespace MinPin\Core\Enums;

/**
 * Payment FSM: the five statuses of WooCommerce, and Authorized.
 *
 * Authorized: the bank holds the money on the card (HoldsMoney). It is not income yet.
 *
 * There is no "refunded" status: refunds are kept in the minpin_refunds table (RefundRepository).
 */
enum PaymentStatus: string
{
    case Pending    = 'pending';
    case Processing = 'processing';
    case Authorized = 'authorized';
    case Completed  = 'completed';
    case Failed     = 'failed';
    case Cancelled  = 'cancelled';

    // -----------------------------------------------------------------------
    // FSM
    // -----------------------------------------------------------------------

    /**
     * @return PaymentStatus[]
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pending    => [self::Processing, self::Authorized, self::Completed, self::Failed, self::Cancelled],
            self::Processing => [self::Authorized, self::Completed, self::Failed, self::Cancelled],
            self::Authorized => [self::Completed, self::Failed, self::Cancelled],
            self::Completed  => [],
            self::Failed     => [],
            self::Cancelled  => [],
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

    // -----------------------------------------------------------------------
    // Presentation
    // -----------------------------------------------------------------------

    public function label(): string
    {
        $label = match ($this) {
            self::Pending    => __('Pending', 'minpin'),
            self::Processing => __('Processing', 'minpin'),
            self::Authorized => __('Money on hold', 'minpin'),
            self::Completed  => __('Completed', 'minpin'),
            self::Failed     => __('Failed', 'minpin'),
            self::Cancelled  => __('Cancelled', 'minpin'),
        };

        if (function_exists('apply_filters')) {
            return apply_filters('minpin_payment_status_label', $label, $this);
        }

        return $label;
    }

    public function color(): string
    {
        $color = match ($this) {
            self::Pending    => '#f0ad4e',
            self::Processing => '#5bc0de',
            self::Authorized => '#f0ad4e',
            self::Completed  => '#5cb85c',
            self::Failed     => '#d9534f',
            self::Cancelled  => '#868e96',
        };

        if (function_exists('apply_filters')) {
            return apply_filters('minpin_payment_status_color', $color, $this);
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
