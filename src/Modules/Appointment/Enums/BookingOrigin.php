<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Enums;

/**
 * Where a booking came from. A new way to book (a form on another site, Google) is one more case:
 * the column takes any code of up to 20 characters. A booking without a known code is "unknown".
 */
enum BookingOrigin: string
{
    /** The filter value of bookings whose origin was not recorded. */
    public const UNKNOWN = 'unknown';

    case Form  = 'form';
    case Staff = 'staff';
    case Api   = 'api';

    public function label(): string
    {
        return match ($this) {
            self::Form  => __('Booking form', 'minpin'),
            self::Staff => __('Added by staff', 'minpin'),
            self::Api   => __('API', 'minpin'),
        };
    }

    /** @return list<string> */
    public static function filterValues(): array
    {
        return [...array_column(self::cases(), 'value'), self::UNKNOWN];
    }
}
