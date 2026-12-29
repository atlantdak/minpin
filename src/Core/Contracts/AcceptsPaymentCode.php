<?php

declare(strict_types=1);

namespace MinPin\Core\Contracts;

/**
 * A gateway whose form in the browser gives a one-time code of the card, and our server takes the
 * money with it (Square). createIntent() gets the code in $options[self::OPTION]; no other gateway does.
 *
 * The code is a secret. MinPin stores and logs it nowhere; the gateway must not put it into
 * IntentResult, PaymentEvent or notes.
 *
 * The money may move as soon as createIntent() is called, so such a payment is "processing" from the
 * start, and no other payment of the booking starts while it is not settled:
 *   - GatewayRejectedException: no money moved, the customer may try again with a new code;
 *   - any other exception: the outcome is unknown, the webhook has to settle the payment;
 *   - already paid: return the event in IntentResult::$event.
 */
interface AcceptsPaymentCode
{
    public const OPTION = 'payment_code';
}
