<?php

declare(strict_types=1);

namespace MinPin\Core\Payments;

use MinPin\Core\Contracts\PaymentGatewayDescriptor;
use MinPin\Core\Contracts\PaymentGatewayInterface;
use MinPin\Core\Contracts\PaymentMethodSettings;

/**
 * Registry for all registered payment gateways.
 *
 * Spec §4.4: Each registered gateway MUST implement both PaymentGatewayInterface (actions)
 * and PaymentGatewayDescriptor (metadata). The intersection type is enforced via the
 * register() parameter: `PaymentGatewayInterface & PaymentGatewayDescriptor`.
 */
class GatewayRegistry
{
    /** @var array<string, PaymentGatewayInterface&PaymentGatewayDescriptor> */
    private array $gateways = [];

    /** @var array<string, PaymentMethodSettings> */
    private array $settings = [];

    /**
     * Register a gateway. The gateway must implement both action and descriptor interfaces.
     *
     * @param PaymentGatewayInterface&PaymentGatewayDescriptor $gateway
     * @param PaymentMethodSettings|null $settings its name and its card on the "Payments" screen
     */
    public function register(PaymentGatewayInterface&PaymentGatewayDescriptor $gateway, ?PaymentMethodSettings $settings = null): void
    {
        $this->gateways[$gateway->getId()] = $gateway;
        if ($settings !== null) {
            $this->settings[$gateway->getId()] = $settings;
        }
    }

    /** @return (PaymentGatewayInterface&PaymentGatewayDescriptor)|null */
    public function get(string $id): ?PaymentGatewayInterface
    {
        return $this->gateways[$id] ?? null;
    }

    /**
     * The gateway a refund of this payment goes through, even when it is off for new ones; null when
     * MinPin can only record the refund.
     *
     * @return (PaymentGatewayInterface&PaymentGatewayDescriptor)|null
     */
    public function refunding(Payment $payment): ?PaymentGatewayInterface
    {
        $gateway = ($payment->getGatewayPaymentId() ?? '') !== '' ? $this->get($payment->getGateway()) : null;

        return $gateway?->supportsRefunds() === true ? $gateway : null;
    }

    public function has(string $id): bool
    {
        return isset($this->gateways[$id]);
    }

    /** @return array<string, PaymentGatewayInterface&PaymentGatewayDescriptor> */
    public function getAll(): array
    {
        return $this->gateways;
    }

    /** @return array<string, PaymentGatewayInterface&PaymentGatewayDescriptor> */
    public function getActive(): array
    {
        return array_filter($this->gateways, fn(PaymentGatewayDescriptor $g) => $g->isActive());
    }

    /** @return array<string, PaymentMethodSettings> by gateway id */
    public function settings(): array
    {
        return $this->settings;
    }

    /** @return list<string> */
    public function listIds(): array
    {
        return array_keys($this->gateways);
    }
}
