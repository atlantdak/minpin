<?php

declare(strict_types=1);

namespace MinPin\Core\Payments;

/** The customer has not approved the payment at the gateway yet; nothing changed. */
final class PaymentNotApprovedException extends \RuntimeException
{
}
