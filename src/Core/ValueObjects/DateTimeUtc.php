<?php

declare(strict_types=1);

namespace MinPin\Core\ValueObjects;

final class DateTimeUtc
{
    private function __construct(
        private readonly \DateTimeImmutable $utc,
        private readonly \DateTimeImmutable $local,
        private readonly \DateTimeZone $timezone,
    ) {
    }

    public static function fromLocalInput(string $localDateTime, string $timezoneId): self
    {
        $timezone = new \DateTimeZone($timezoneId);
        $local = new \DateTimeImmutable($localDateTime, $timezone);
        $utc = $local->setTimezone(new \DateTimeZone('UTC'));

        return new self($utc, $local, $timezone);
    }

    /**
     * The instant itself, with its wall-clock value in $timezoneId. Unlike fromLocalInput(),
     * nothing is re-resolved from a local string, so both occurrences of a repeated DST hour
     * keep their own instant (PHP resolves the ambiguous local string to only one of them).
     */
    public static function fromInstant(\DateTimeImmutable $instant, string $timezoneId): self
    {
        $timezone = new \DateTimeZone($timezoneId);

        return new self($instant->setTimezone(new \DateTimeZone('UTC')), $instant->setTimezone($timezone), $timezone);
    }

    public static function fromDbColumns(array $row, string $prefix = ''): self
    {
        $utcKey = $prefix . 'utc';
        $localKey = $prefix . 'local';
        $timezoneKey = $prefix . 'timezone';

        $timezone = new \DateTimeZone($row[$timezoneKey]);
        $utc = new \DateTimeImmutable($row[$utcKey], new \DateTimeZone('UTC'));
        $local = new \DateTimeImmutable($row[$localKey], $timezone);

        return new self($utc, $local, $timezone);
    }

    public static function now(string $timezoneId = 'UTC'): self
    {
        $timezone = new \DateTimeZone($timezoneId);
        $local = new \DateTimeImmutable('now', $timezone);
        $utc = $local->setTimezone(new \DateTimeZone('UTC'));

        return new self($utc, $local, $timezone);
    }

    public function getUtc(): \DateTimeImmutable
    {
        return $this->utc;
    }

    public function getLocal(): \DateTimeImmutable
    {
        return $this->local;
    }

    public function getTimezone(): \DateTimeZone
    {
        return $this->timezone;
    }

    public function getTimezoneId(): string
    {
        return $this->timezone->getName();
    }

    /**
     * @return array<string, string>
     */
    public function toDbColumns(string $prefix = ''): array
    {
        return [
            $prefix . 'utc' => $this->utc->format('Y-m-d H:i:s'),
            $prefix . 'local' => $this->local->format('Y-m-d H:i:s'),
            $prefix . 'timezone' => $this->timezone->getName(),
        ];
    }

    public function equals(self $other): bool
    {
        return $this->utc->getTimestamp() === $other->utc->getTimestamp();
    }

    public function isBefore(self $other): bool
    {
        return $this->utc < $other->utc;
    }

    public function isAfter(self $other): bool
    {
        return $this->utc > $other->utc;
    }
}
