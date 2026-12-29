<?php

declare(strict_types=1);

namespace MinPin\Core\Contracts;

/**
 * A gateway of an add-on: its own script shows the way to pay in the booking form
 * (docs/addons/payment-gateways.md). The form loads it only when the customer chooses the gateway.
 */
interface GivesFormScript
{
    /** The full address of the script, fixed by the code of the add-on: never taken from a request. */
    public function formScriptUrl(): string;
}
