<?php

declare(strict_types=1);

namespace MinPin\Core\DateTime;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Detect DST-invalid / ambiguous local times before converting to UTC.
 *
 * Strategy:
 *  - Non-existent detection: construct DateTimeImmutable in the target tz, then
 *    re-format back to local; if the re-formatted string differs from the input,
 *    PHP silently shifted forward → nonexistent.
 *  - Ambiguous detection: query timestamps for both transitions in the ~6h window
 *    around the requested local time. If two distinct UTC instants both format to
 *    the same local string, the input is ambiguous.
 */
class DstGuard
{
    public function resolve(
        string $date,
        string $time,
        string $tz,
        ?string $disambiguation,
    ): DstResolution|DstError {
        $timezone = new DateTimeZone($tz);
        $localInput = "$date $time:00";

        // Non-existent detection
        $candidate = new DateTimeImmutable($localInput, $timezone);
        $roundTrip = $candidate->format('Y-m-d H:i:s');
        if ($roundTrip !== $localInput) {
            return new DstError('minpin_dst_nonexistent');
        }

        // Ambiguous detection: check DST transitions near this date for repeats.
        $occurrences = $this->findAllMatchingInstants($date, $time, $timezone);

        if (count($occurrences) > 1) {
            if ($disambiguation === 'earlier') {
                return new DstResolution($occurrences[0]);
            }
            if ($disambiguation === 'later') {
                return new DstResolution(end($occurrences));
            }
            return new DstError('minpin_dst_ambiguous', array_map(
                static fn(DateTimeImmutable $d): string => $d->setTimezone(new DateTimeZone('UTC'))->format('c'),
                $occurrences
            ));
        }

        return new DstResolution($occurrences[0]->setTimezone(new DateTimeZone('UTC')));
    }

    /**
     * @return DateTimeImmutable[] Sorted ascending by UTC instant.
     */
    private function findAllMatchingInstants(string $date, string $time, DateTimeZone $tz): array
    {
        $targetLocal = "$date $time:00";

        // Explore a ±12h window in UTC centered on the naive UTC reading.
        $naive = new DateTimeImmutable($targetLocal, $tz);
        $utcNaive = $naive->setTimezone(new DateTimeZone('UTC'));
        $windowStart = $utcNaive->modify('-12 hours');
        $windowEnd = $utcNaive->modify('+12 hours');

        // Use DST transitions to enumerate distinct offsets in the window.
        $transitions = $tz->getTransitions($windowStart->getTimestamp(), $windowEnd->getTimestamp());

        $offsets = [];
        foreach ($transitions as $t) {
            $offsets[$t['offset']] = true;
        }

        $matches = [];
        foreach (array_keys($offsets) as $offsetSeconds) {
            // Build the local time with this specific offset and check it round-trips.
            $offsetStr = $this->formatOffset((int) $offsetSeconds);
            $withOffset = new DateTimeImmutable("{$targetLocal}{$offsetStr}");
            $utc = $withOffset->setTimezone(new DateTimeZone('UTC'));
            $localRepr = $utc->setTimezone($tz)->format('Y-m-d H:i:s');
            if ($localRepr === $targetLocal) {
                $matches[$utc->getTimestamp()] = $utc;
            }
        }

        if ($matches === []) {
            // Fallback: treat as the naive interpretation (should be unreachable
            // because nonexistent is caught earlier).
            return [$naive];
        }

        ksort($matches);
        return array_values($matches);
    }

    private function formatOffset(int $seconds): string
    {
        $sign = $seconds >= 0 ? '+' : '-';
        $abs = abs($seconds);
        $h = intdiv($abs, 3600);
        $m = intdiv($abs % 3600, 60);
        return sprintf('%s%02d:%02d', $sign, $h, $m);
    }
}
