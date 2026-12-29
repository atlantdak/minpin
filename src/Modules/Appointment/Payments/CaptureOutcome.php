<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Payments;

enum CaptureOutcome: string
{
    case Completed = 'completed';

    /** The money is on its way, or nobody knows yet: the webhook or the cron will tell. */
    case Processing = 'processing';

    /** No money moved; the customer may pay again. */
    case Failed = 'failed';

    case NotApproved = 'not_approved';

    /** The booking is closed, paid already or costs something else now. */
    case NotPayable = 'not_payable';

    /** Another payment of this booking may be taking money right now. */
    case Busy = 'busy';

    /** The gateway could not be asked; nothing was started. */
    case Unavailable = 'unavailable';
}
