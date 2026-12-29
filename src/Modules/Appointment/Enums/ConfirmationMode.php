<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Enums;

enum ConfirmationMode: string
{
    case Auto = 'auto';
    case Manual = 'manual';
    case Payment = 'payment';
}
