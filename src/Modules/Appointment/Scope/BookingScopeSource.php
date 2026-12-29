<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Scope;

/** Supplies the scope of the request's viewer, resolved when first needed. */
interface BookingScopeSource
{
    public function current(): BookingScope;

    /**
     * The viewer's scope re-resolved inside the caller's transaction, from rows read with locking
     * reads that are held until that transaction ends. A write that
     * authorizes against it cannot commit after the grant behind it (the account link, the
     * employee's status, the weekly schedule's locations) was revoked: a revocation that committed
     * first is read here, and one that comes later waits for the write's commit.
     *
     * Must be called inside a transaction. A failed locking read throws, so the write rolls back.
     * Later current() calls in the request return this result.
     *
     * @throws \RuntimeException when a locking read fails
     */
    public function currentLocked(): BookingScope;
}
