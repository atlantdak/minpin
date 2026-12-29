<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Scope;

use MinPin\WordPress\Rest\CapChecker;
use MinPin\WordPress\Rest\ErrorFactory;
use Closure;
use WP_Error;

/**
 * Keeps a scoped user off the site-wide surfaces.
 *
 * Payments, refunds and managing customers are unscoped: their capability reaches every row. Plan
 * decision 11 keeps them away from every registry role that holds a scope capability, but a
 * site owner can still combine roles or grant a capability per user. A user who holds a scope
 * capability (minpin_read_own_bookings / minpin_read_location_bookings) is a scoped user, and a
 * scoped user must not reach rows outside their scope through a capability-only route, so these
 * routes refuse them whatever else they hold. Same precedence as CurrentUserBookingScope: the
 * scope capability narrows, the multisite super admin alone is exempt.
 *
 * Needs only the CapChecker the controllers already hold, so no wiring can switch it off.
 */
final class UnscopedSurfaceGate
{
    private const MANAGE_CUSTOMERS_CAP = 'minpin_manage_customers';
    private const READ_CUSTOMERS_CAP = 'minpin_read_customers';

    private const READ_PAYMENTS_CAP = 'minpin_read_payments';
    private const MANAGE_PAYMENTS_CAP = 'minpin_manage_payments';

    /** What check() refuses a scoped user: the capability is held but opens nothing. */
    private const WITHHELD_CAPS = ['minpin_manage_customers', 'minpin_erase_customers', 'minpin_manage_payments', 'minpin_view_audit_log'];

    /** @var Closure(): bool */
    private readonly Closure $isSuperAdmin;

    /** @param (Closure(): bool)|null $isSuperAdmin defaults to is_multisite() && is_super_admin() */
    public function __construct(private readonly CapChecker $capChecker, ?Closure $isSuperAdmin = null)
    {
        $this->isSuperAdmin = $isSuperAdmin
            ?? static fn (): bool => function_exists('is_multisite') && is_multisite()
                && function_exists('is_super_admin') && is_super_admin();
    }

    public function isScopedUser(): bool
    {
        if (($this->isSuperAdmin)()) {
            return false;
        }

        return $this->capChecker->can(BookingScope::CAP_OWN) || $this->capChecker->can(BookingScope::CAP_LOCATION);
    }

    /**
     * The authority CurrentUserBookingScope resolves to unrestricted: the multisite super admin,
     * or a user with no scope capability who holds both minpin_read_bookings and
     * minpin_read_all_bookings. A scope capability takes precedence over the broad one. For
     * surfaces that hand out every booking.
     */
    public function hasUnrestrictedBookingAuthority(): bool
    {
        if (($this->isSuperAdmin)()) {
            return true;
        }
        if ($this->isScopedUser()) {
            return false;
        }

        return $this->capChecker->can('minpin_read_bookings') && $this->capChecker->can('minpin_read_all_bookings');
    }

    /**
     * May this scoped user read the customers of the bookings in their locations? The one customer
     * surface a scope opens: reading only, through ScopedCustomerRepository. The own-bookings
     * scope does not open it, and without a scope the capability opens nothing.
     */
    public function mayReadCustomersInScope(): bool
    {
        return $this->isScopedUser()
            && $this->capChecker->can(BookingScope::CAP_LOCATION)
            && $this->capChecker->can(self::READ_CUSTOMERS_CAP);
    }

    /** The capability that opens the Customers screen for this viewer. */
    public function customersCapability(): string
    {
        return $this->mayReadCustomersInScope() ? self::READ_CUSTOMERS_CAP : self::MANAGE_CUSTOMERS_CAP;
    }

    /**
     * The capability that opens the Payments screen for this viewer, the rule of GET /payments:
     * reading is enough for who sees every booking. A scoped viewer holds minpin_read_payments for
     * their own bookings, so for them the screen asks for managing, which their scope withholds.
     */
    public function paymentsCapability(): string
    {
        return $this->capChecker->can(self::READ_PAYMENTS_CAP) && $this->hasUnrestrictedBookingAuthority()
            ? self::READ_PAYMENTS_CAP
            : self::MANAGE_PAYMENTS_CAP;
    }

    /** Does the viewer's scope take this capability away? For menus and links. */
    public function withholds(string $cap): bool
    {
        if ($cap === self::READ_CUSTOMERS_CAP) {
            return !$this->mayReadCustomersInScope();
        }

        return in_array($cap, self::WITHHELD_CAPS, true) && $this->isScopedUser();
    }

    /** Null when the viewer may use an unscoped surface; a 403 when they are a scoped user. */
    public function check(): ?WP_Error
    {
        if (!$this->isScopedUser()) {
            return null;
        }

        return ErrorFactory::custom(
            'minpin_scoped_user_forbidden',
            __('This area is not available to an account limited to its own bookings.', 'minpin'),
            403,
        );
    }
}
