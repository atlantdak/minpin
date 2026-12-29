<?php

declare(strict_types=1);

namespace MinPin\Core\Contracts;

/**
 * Metadata/descriptor contract for a payment gateway.
 *
 * Spec §4.4: Gateway metadata (id, name, active flag, refund support, settings fields)
 * is separated from actions (createIntent, handleWebhook, refund) which live on
 * PaymentGatewayInterface.
 *
 * A concrete gateway typically implements BOTH interfaces.
 *
 * @see PaymentGatewayInterface
 */
interface PaymentGatewayDescriptor
{
    /**
     * Unique machine-readable identifier for this gateway (e.g. 'stripe', 'paypal').
     * Used as the registry key and the `gateway` field on payment rows.
     */
    public function getId(): string;

    /**
     * Human-readable display name (e.g. 'Stripe', 'PayPal').
     */
    public function getName(): string;

    /**
     * Whether this gateway is currently enabled and configured.
     * GatewayRegistry::getActive() returns only active gateways.
     */
    public function isActive(): bool;

    /**
     * Whether this gateway supports issuing refunds via the gateway API.
     * When false, RefundIssuanceService falls back to manual/offline path.
     */
    public function supportsRefunds(): bool;

    /**
     * Return an array of settings field definitions for the admin UI.
     * Shape is intentionally untyped — each gateway defines its own fields.
     *
     * @return array<string, mixed>
     */
    public function getSettingsFields(): array;
}
