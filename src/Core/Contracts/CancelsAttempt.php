<?php

declare(strict_types=1);

namespace MinPin\Core\Contracts;

use MinPin\Core\Payments\Payment;

/**
 * A gateway where the customer tries one card after another in the same attempt, past our server.
 * After too many declined cards the attempt is closed there, so that nobody tests stolen cards on it.
 */
interface CancelsAttempt
{
    /**
     * Never called under a database lock, and may be repeated.
     *
     * @throws \RuntimeException when the service did not close it
     */
    public function cancelAttempt(Payment $payment): void;
}
