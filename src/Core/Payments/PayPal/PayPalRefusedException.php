<?php

declare(strict_types=1);

namespace MinPin\Core\Payments\PayPal;

/** PayPal answered that the request was not carried out. The message carries no customer data. */
final class PayPalRefusedException extends \RuntimeException
{
    public function __construct(public readonly int $httpStatus, public readonly string $issue, string $debugId = '')
    {
        parent::__construct(sprintf('PayPal answered %d %s%s', $httpStatus, $issue, $debugId !== '' ? " (debug id {$debugId})" : ''));
    }
}
