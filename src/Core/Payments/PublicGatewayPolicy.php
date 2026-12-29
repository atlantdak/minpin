<?php

declare(strict_types=1);

namespace MinPin\Core\Payments;

use MinPin\Core\Contracts\GivesFormData;
use MinPin\Core\Contracts\GivesFormScript;
use MinPin\Core\Contracts\LimitsCurrencies;
use MinPin\Core\Contracts\PaymentGatewayDescriptor;
use MinPin\Core\Contracts\PaymentGatewayInterface;

/**
 * Which gateways an anonymous customer may pay through: registered, active and able to
 * take the currency (LimitsCurrencies).
 * "Active" includes the site owner's on/off switch and the keys, both read by the gateway.
 *
 * One policy for the payment intent, the initial booking status (D4) and the booking form.
 */
class PublicGatewayPolicy
{
    /** @param string $currency of the site; '' leaves the check to accepts() */
    public function __construct(private readonly GatewayRegistry $registry, private readonly string $currency = '')
    {
    }

    public static function accepts(PaymentGatewayDescriptor $gateway, string $currency): bool
    {
        return !$gateway instanceof LimitsCurrencies || $currency === '' || in_array(strtoupper($currency), $gateway->currencies(), true);
    }

    /** @return (PaymentGatewayInterface&PaymentGatewayDescriptor)|null */
    public function find(string $id): ?PaymentGatewayInterface
    {
        $gateway = $this->registry->get($id);

        return $gateway !== null && $gateway->isActive() && self::accepts($gateway, $this->currency) ? $gateway : null;
    }

    public function hasAny(): bool
    {
        return $this->active() !== [];
    }

    /**
     * @param string $first the default gateway: the form offers the first one; ignored when it is not active
     * @return list<array<string, string|bool>> id, name, the script of an add-on (GivesFormScript) and what the button needs (GivesFormData)
     */
    public function listForForm(string $first = ''): array
    {
        $list   = [];
        $active = $this->active();
        foreach (array_intersect_key($active, [$first => true]) + $active as $gateway) {
            $list[] = ['id' => $gateway->getId(), 'name' => $gateway->getName()]
                + ($gateway instanceof GivesFormScript ? ['script_url' => $gateway->formScriptUrl()] : [])
                + ($gateway instanceof GivesFormData ? $gateway->formData() : []);
        }

        return $list;
    }

    /** @return array<string, PaymentGatewayInterface&PaymentGatewayDescriptor> */
    private function active(): array
    {
        return array_filter($this->registry->getActive(), fn (PaymentGatewayDescriptor $gateway): bool => self::accepts($gateway, $this->currency));
    }
}
