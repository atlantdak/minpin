<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Enums;

enum CancelledBy: string
{
    case Customer = 'customer';
    case Staff    = 'staff';
    case System   = 'system';

    public function label(): string
    {
        return match ($this) {
            self::Customer => __('Customer', 'minpin'),
            self::Staff    => __('Staff', 'minpin'),
            self::System   => __('Automatically', 'minpin'),
        };
    }
}
