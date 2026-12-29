<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Enums;

/** The ready reasons to choose from. The admin has the same list in bookingCancellation.ts. */
enum CancelReason: string
{
    case PlansChanged        = 'plans_changed';
    case OtherTime           = 'other_time';
    case Mistake             = 'mistake';
    case CustomerRequest     = 'customer_request';
    case EmployeeUnavailable = 'employee_unavailable';
    case NoContact           = 'no_contact';
    case Unpaid              = 'unpaid';

    /** @return list<self> what the customer chooses from */
    public static function forCustomer(): array
    {
        return [self::PlansChanged, self::OtherTime, self::Mistake];
    }

    /** @return list<self> what staff chooses from */
    public static function forStaff(): array
    {
        return [self::CustomerRequest, self::EmployeeUnavailable, self::NoContact, self::Mistake];
    }

    public function label(): string
    {
        return match ($this) {
            self::PlansChanged        => __('Plans changed', 'minpin'),
            self::OtherTime           => __('Another time is needed', 'minpin'),
            self::Mistake             => __('Booked by mistake', 'minpin'),
            self::CustomerRequest     => __('The customer asked', 'minpin'),
            self::EmployeeUnavailable => __('The employee is unavailable', 'minpin'),
            self::NoContact           => __('The customer could not be reached', 'minpin'),
            self::Unpaid              => __('Not paid in time', 'minpin'),
        };
    }
}
