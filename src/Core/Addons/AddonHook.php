<?php

declare(strict_types=1);

namespace MinPin\Core\Addons;

use MinPin\Core\Log;
/** Reads what add-ons (other plugins) register in a filter. Described in docs/addons/extension-points.md. */
final class AddonHook
{
    /** @return array<int|string, mixed>|null null: an add-on broke the list, so nothing of it can be trusted */
    public static function read(string $filter): ?array
    {
        try {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Each caller passes a name that starts with minpin_.
            $entries = apply_filters($filter, []);
        } catch (\Throwable $e) {
            self::report($filter, $e);

            return null;
        }
        if (is_array($entries)) {
            return $entries;
        }
        Log::error("MinPin: {$filter} must return an array, an add-on returned " . get_debug_type($entries));

        return null;
    }

    /** Names of tags and add-ons: 'pet_name'. */
    public static function isName(int|string $key): bool
    {
        return preg_match('/^[a-z][a-z0-9_]*$/', (string) $key) === 1;
    }

    /** Where it broke and not why: the message may have data of the customer. */
    public static function report(string $where, \Throwable $e): void
    {
        Log::error(sprintf('MinPin: an add-on failed in %s: %s at %s:%d', $where, $e::class, basename($e->getFile()), $e->getLine()));
    }
}
