<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Enums;

enum DepositType: string
{
    case Disabled = 'disabled';
    case Fixed = 'fixed';
    case Percentage = 'percentage';

    public function isEnabled(): bool
    {
        return $this !== self::Disabled;
    }
}
