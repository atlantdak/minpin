<?php

declare(strict_types=1);

namespace MinPin\WordPress\Capabilities;

use MinPin\Core\Capabilities\CapabilitiesManager;

/**
 * Retained so Plugin::boot()'s call site keeps working.
 *
 * All grants moved to CapabilityRegistry, applied by
 * AppointmentCapabilitiesProvider. Deliberately empty: a second granting path
 * is exactly the drift C6 describes.
 */
class CoreCapabilitiesProvider
{
    public static function register(CapabilitiesManager $manager): void
    {
        // Intentionally empty — see CapabilityRegistry.
    }
}
