<?php

declare(strict_types=1);

namespace MinPin\Core\Payments;

/**
 * The gateway answered that the operation was NOT carried out. Anything else thrown by
 * a gateway means the outcome is unknown: the payment or refund stays pending.
 *
 * The message goes to logs and to staff, so it never carries keys or customer data. The customer
 * sees $forCustomer, a translated text like "The bank declined the card."; empty: a general one.
 */
final class GatewayRejectedException extends \RuntimeException
{
    public function __construct(string $message = '', int $code = 0, ?\Throwable $previous = null, public readonly string $forCustomer = '')
    {
        parent::__construct($message, $code, $previous);
    }
}
