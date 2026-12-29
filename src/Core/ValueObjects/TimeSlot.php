<?php

declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.

namespace MinPin\Core\ValueObjects;

final class TimeSlot
{
    private function __construct(
        private readonly string $startTime,
        private readonly string $endTime,
    ) {
    }

    public static function create(string $startTime, string $endTime): self
    {
        self::validateFormat($startTime);
        self::validateFormat($endTime);

        if ($startTime >= $endTime) {
            throw new \InvalidArgumentException(
                sprintf('Start time "%s" must be before end time "%s".', $startTime, $endTime)
            );
        }

        return new self($startTime, $endTime);
    }

    public function getStartTime(): string
    {
        return $this->startTime;
    }

    public function getEndTime(): string
    {
        return $this->endTime;
    }

    public function overlaps(self $other): bool
    {
        return $this->startTime < $other->endTime && $other->startTime < $this->endTime;
    }

    public function contains(\DateTimeImmutable $time): bool
    {
        $timeStr = $time->format('H:i:s');

        return $timeStr >= $this->startTime && $timeStr < $this->endTime;
    }

    public function getDurationMinutes(): int
    {
        $start = new \DateTimeImmutable($this->startTime);
        $end = new \DateTimeImmutable($this->endTime);
        $diff = $end->getTimestamp() - $start->getTimestamp();

        return (int) ($diff / 60);
    }

    public function adjacentTo(self $other): bool
    {
        return $this->endTime === $other->startTime || $other->endTime === $this->startTime;
    }

    public function equals(self $other): bool
    {
        return $this->startTime === $other->startTime && $this->endTime === $other->endTime;
    }

    /**
     * @return array{start_time: string, end_time: string}
     */
    public function toArray(): array
    {
        return [
            'start_time' => $this->startTime,
            'end_time' => $this->endTime,
        ];
    }

    private static function validateFormat(string $time): void
    {
        if (!preg_match('/^\d{2}:\d{2}:\d{2}$/', $time)) {
            throw new \InvalidArgumentException(
                sprintf('Time "%s" must be in HH:MM:SS format.', $time)
            );
        }

        $parts = explode(':', $time);
        $hours = (int) $parts[0];
        $minutes = (int) $parts[1];
        $seconds = (int) $parts[2];

        if ($hours < 0 || $hours > 23 || $minutes < 0 || $minutes > 59 || $seconds < 0 || $seconds > 59) {
            throw new \InvalidArgumentException(
                sprintf('Time "%s" contains invalid hour, minute, or second values.', $time)
            );
        }
    }
}
