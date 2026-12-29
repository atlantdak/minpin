<?php

declare(strict_types=1);

namespace MinPin\Core\Contracts;

/** A gateway with separate test and live accounts. Optional: other gateways are always live. */
interface ReportsGatewayMode
{
    public const LIVE = 'live';
    public const TEST = 'sandbox';

    /** self::LIVE or self::TEST; stored on every payment (minpin_payments.gateway_mode). */
    public function getMode(): string;
}
