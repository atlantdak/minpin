<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Payments\Methods;

use MinPin\Core\Contracts\PaymentGatewayDescriptor;
use MinPin\Core\Contracts\PaymentGatewayInterface;
use MinPin\Core\Contracts\PaymentMethodSettings;
use MinPin\Plugin;

/** A payment method of MinPin itself. Methods of add-ons come with their gateways and erase their data themselves. */
interface PaymentMethod extends PaymentMethodSettings
{
    /** The id of its gateway, kept with every payment: never change it. */
    public function id(): string;

    /** Its gateway, registered on every request, switched on or not. */
    public function gateway(Plugin $plugin): PaymentGatewayInterface&PaymentGatewayDescriptor;

    /** @return list<string> every option it stores, erased with the site's data */
    public function options(): array;

    /** @return list<string> every transient it stores */
    public function transients(): array;
}
