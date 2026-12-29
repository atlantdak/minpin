<?php

declare(strict_types=1);

namespace MinPin\Core\ActivityLog;

final class AuditDiff
{
    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     * @return array<string, array{from: mixed, to: mixed}>
     */
    public static function diff(array $before, array $after): array
    {
        $keys = array_unique(array_merge(array_keys($before), array_keys($after)));
        $out = [];
        foreach ($keys as $key) {
            $hasBefore = array_key_exists($key, $before);
            $hasAfter = array_key_exists($key, $after);

            // Both present AND equal → skip
            if ($hasBefore && $hasAfter && $before[$key] === $after[$key]) {
                continue;
            }

            $out[$key] = [
                'from' => $hasBefore ? $before[$key] : null,
                'to' => $hasAfter ? $after[$key] : null,
            ];
        }
        return $out;
    }
}
