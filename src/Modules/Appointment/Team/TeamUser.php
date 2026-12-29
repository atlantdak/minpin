<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Team;

/** A WordPress user of the current site. */
final class TeamUser
{
    /** @param list<string> $roles role codes on this site */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $email,
        public readonly array $roles,
    ) {
    }
}
