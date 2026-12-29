<?php

declare(strict_types=1);

namespace MinPin\Core\Contracts;

/** A gateway that takes only some currencies. For a booking in another one customers do not see it. */
interface LimitsCurrencies
{
    /** @return list<string> ISO 4217 codes, "UAH" */
    public function currencies(): array;
}
