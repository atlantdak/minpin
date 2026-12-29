<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Payments\Methods;

use MinPin\Core\Contracts\PaymentGatewayDescriptor;
use MinPin\Core\Contracts\PaymentMethodSettings;
use MinPin\Plugin;

/** The payment methods of the booking form: those of MinPin first, then those of add-ons. */
final class PaymentMethods
{
    /** @return list<PaymentMethod> the methods of MinPin itself */
    public static function core(): array
    {
        return [new StripeMethod(), new PayPalMethod(), OfflineMethod::onSite(), OfflineMethod::transfer()];
    }

    /** @return array<string, PaymentMethodSettings> by gateway id; an add-on cannot replace a method of MinPin */
    public static function all(): array
    {
        $methods = [];
        foreach (self::core() as $method) {
            $methods[$method->id()] = $method;
        }

        return $methods + Plugin::instance()->gateways()->settings();
    }

    /**
     * Names by gateway id, also of payments taken by hand. A gateway that is not here, for example
     * of an add-on switched off since, is called by its id: nameOf(), usePaymentMethodLabel() in the admin app.
     *
     * @return array<string, string>
     */
    public static function names(): array
    {
        return [
            'cash'          => __('Cash', 'minpin'),
            'card_on_site'  => __('Card on site', 'minpin'),
            'manual'        => __('Manual', 'minpin'),
            'pay_at_office' => __('Pay at office', 'minpin'),
        ] + array_map(static fn (PaymentMethodSettings $method): string => $method->name(), self::all())
            // Registered without a card on the "Payments" screen.
            + array_map(static fn (PaymentGatewayDescriptor $gateway): string => $gateway->getName(), Plugin::instance()->gateways()->getAll());
    }

    public static function nameOf(string $gateway): string
    {
        return self::names()[$gateway] ?? ucfirst(trim((string) preg_replace('/[_-]+/', ' ', $gateway)));
    }
}
