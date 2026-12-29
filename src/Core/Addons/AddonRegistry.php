<?php

declare(strict_types=1);

namespace MinPin\Core\Addons;

use MinPin\Core\Log;
use MinPin\WordPress\Brand\Brand;

/** The add-ons that are switched on. Read when asked: they may be loaded before MinPin or after it. */
final class AddonRegistry
{
    public const FILTER = 'minpin_addons';

    /** @return array<string, Addon> by id */
    public static function all(): array
    {
        $addons = [];
        foreach (AddonHook::read(self::FILTER) ?? [] as $id => $entry) {
            $addon = AddonHook::isName($id) && is_array($entry) ? self::addon((string) $id, $entry) : null;
            if ($addon === null) {
                Log::error(sprintf('MinPin: the add-on "%s" is described wrong in %s', $id, self::FILTER));
                continue;
            }
            $addons[$addon->id] = $addon;
        }

        return $addons;
    }

    /** Our add-ons are "MinPin Invoices", as on the Plugins screen: under another brand just "Invoices". */
    private static function shownName(string $name): string
    {
        return Brand::name() === Brand::NAME ? $name : (string) preg_replace('/^' . Brand::NAME . ' (?=\S)/', '', $name);
    }

    /** @param array<mixed> $entry */
    private static function addon(string $id, array $entry): ?Addon
    {
        foreach (['name', 'version', 'requires', 'file'] as $field) {
            if (!is_string($entry[$field] ?? null) || $entry[$field] === '') {
                return null;
            }
        }
        $settingsUrl = $entry['settings_url'] ?? null;
        $licensing   = $entry['licensing'] ?? null;

        return new Addon(
            id: $id,
            name: self::shownName($entry['name']),
            version: $entry['version'],
            requires: $entry['requires'],
            plugin: plugin_basename($entry['file']),
            settingsUrl: is_string($settingsUrl) && $settingsUrl !== '' ? $settingsUrl : null,
            licensing: is_callable($licensing['state'] ?? null) && is_callable($licensing['activate'] ?? null) ? $licensing : null,
        );
    }
}
