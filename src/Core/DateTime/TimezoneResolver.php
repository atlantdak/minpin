<?php

declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.

namespace MinPin\Core\DateTime;

use DateTimeZone;
use InvalidArgumentException;

class TimezoneResolver
{
    public function __construct(private readonly string $siteTimezone)
    {
    }

    public function resolve(
        ?string $override = null,
        ?string $location = null,
        ?string $service = null,
        ?string $employee = null,
    ): TimezoneDecision {
        $candidates = [
            ['source' => 'override', 'tz' => $override],
            ['source' => 'location', 'tz' => $location],
            ['source' => 'service', 'tz' => $service],
            ['source' => 'employee', 'tz' => $employee],
            ['source' => 'site', 'tz' => $this->siteTimezone],
        ];

        foreach ($candidates as $c) {
            if ($c['tz'] === null || $c['tz'] === '') {
                continue;
            }
            $this->assertValidIana($c['tz']);
            return new TimezoneDecision($c['tz'], $c['source']);
        }

        // Unreachable if siteTimezone is always a non-empty string.
        throw new InvalidArgumentException('No timezone candidate found (site tz missing?)');
    }

    private function assertValidIana(string $tz): void
    {
        try {
            new DateTimeZone($tz);
        } catch (\Throwable) {
            throw new InvalidArgumentException("Invalid IANA timezone: {$tz}");
        }
    }
}
