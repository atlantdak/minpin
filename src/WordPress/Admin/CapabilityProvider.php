<?php
// src/WordPress/Admin/CapabilityProvider.php
declare(strict_types=1);

namespace MinPin\WordPress\Admin;

use MinPin\Modules\Appointment\Scope\UnscopedSurfaceGate;
use MinPin\WordPress\Rest\CapChecker;
use Closure;

/** What the current user may do in the admin app, by the rules the REST controllers apply. */
final class CapabilityProvider
{
    /** @var callable(string): bool */
    private $checker;

    private readonly UnscopedSurfaceGate $gate;

    /**
     * @param callable(string): bool $checker Defaults to current_user_can().
     *                                        Injected for testability.
     */
    public function __construct(?callable $checker = null)
    {
        $this->checker = $checker ?? static fn(string $cap): bool => \current_user_can($cap);
        $this->gate    = new UnscopedSurfaceGate(new CapChecker(Closure::fromCallable($this->checker)));
    }

    /** True unless the viewer sees every booking (the rule of CurrentUserBookingScope). */
    public function isScoped(): bool
    {
        return !$this->gate->hasUnrestrictedBookingAuthority();
    }

    /**
     * A capability the viewer holds but their scope withholds is false.
     *
     * @param list<string> $knownCaps
     * @return array<string, bool>
     */
    public function buildMap(array $knownCaps): array
    {
        $map = [];
        foreach ($knownCaps as $cap) {
            $map[$cap] = ($this->checker)($cap) && !$this->gate->withholds($cap);
        }
        return $map;
    }
}
