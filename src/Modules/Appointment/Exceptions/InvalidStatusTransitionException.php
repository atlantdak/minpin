<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Exceptions;

use MinPin\Modules\Appointment\Enums\BookingStatus;

/**
 * Thrown by {@see BookingFsmValidator} when a requested booking status transition
 * is not permitted by the spec §1.1 FSM matrix.
 *
 * Carries from/to/allowed for REST 400 conversion via ErrorFactory::invalidStatusTransition().
 *
 * @see /wp-content/plugins/minpin/src/WordPress/Rest/ErrorFactory.php
 */
final class InvalidStatusTransitionException extends \RuntimeException
{
    /** @param string[] $allowed */
    public function __construct(
        private readonly string $from,
        private readonly string $to,
        private readonly array $allowed,
        string $message = '',
        ?\Throwable $previous = null,
    ) {
        parent::__construct(
            $message !== '' ? $message
                : sprintf('Cannot transition booking status from "%s" to "%s".', $from, $to),
            0,
            $previous,
        );
    }

    public function getFrom(): string
    {
        return $this->from;
    }

    public function getTo(): string
    {
        return $this->to;
    }

    /** @return string[] */
    public function getAllowed(): array
    {
        return $this->allowed;
    }

    public static function forTransition(BookingStatus $from, BookingStatus $to): self
    {
        $allowed = array_map(
            static fn (BookingStatus $s): string => $s->value,
            $from->allowedTransitions(),
        );

        return new self($from->value, $to->value, $allowed);
    }
}
