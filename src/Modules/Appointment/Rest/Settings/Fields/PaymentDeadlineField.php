<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Settings\Fields;

/** Spec D15: how long a website booking waits for its payment. Shown in Booking and in Payments. */
final class PaymentDeadlineField
{
    public static function create(): SettingField
    {
        return new SettingField(
            key: 'pending_payment_minutes',
            type: 'number',
            label: __('Time to pay', 'minpin'),
            storage: new OptionFieldStorage('minpin_pending_payment_time'),
            default: 60,
            help: __('With “Confirm after payment”: a website booking that is not paid within this time is cancelled.', 'minpin'),
            min: 5,
            max: 1440,
            unit: __('min', 'minpin'),
        );
    }
}
