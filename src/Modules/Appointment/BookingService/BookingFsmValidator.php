<?php

declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.

namespace MinPin\Modules\Appointment\BookingService;

use MinPin\Modules\Appointment\Enums\BookingStatus;
use MinPin\Modules\Appointment\Exceptions\InvalidStatusTransitionException;

/**
 * Validates booking status transitions against the spec §1.1 FSM matrix.
 *
 * Thin wrapper around {@see BookingStatus::canTransitionTo()} that converts
 * a failed check into an {@see InvalidStatusTransitionException} carrying
 * the from/to/allowed fields the REST layer needs to build a 400 error.
 *
 * @see /wp-content/plugins/minpin/src/WordPress/Rest/ErrorFactory.php invalidStatusTransition()
 */
final class BookingFsmValidator
{
    /**
     * Validate that transitioning $from → $to is permitted by the FSM.
     * Same-status transitions (no change) are silently allowed as noops.
     *
     * @throws InvalidStatusTransitionException on disallowed transition.
     */
    public function validate(BookingStatus $from, BookingStatus $to): void
    {
        // Same status → no transition → always allowed.
        if ($from === $to) {
            return;
        }

        if (!$from->canTransitionTo($to)) {
            throw InvalidStatusTransitionException::forTransition($from, $to);
        }
    }

    /**
     * Alias of {@see validate()} used explicitly in update paths to make the
     * calling code intent clear ("we're transitioning, not creating").
     *
     * @throws InvalidStatusTransitionException on disallowed transition.
     */
    public function validateTransition(BookingStatus $from, BookingStatus $to): void
    {
        $this->validate($from, $to);
    }

    /**
     * Called during booking creation — no "from" status exists, FSM check is
     * skipped. The initial status is accepted as-is (admin creates Draft/Confirmed/etc).
     *
     * This method exists as an explicit no-op so the pipeline can call it
     * without an if-branch.
     */
    public function validateOnCreate(BookingStatus $initialStatus): void
    {
        // No from → nothing to validate.
    }
}
