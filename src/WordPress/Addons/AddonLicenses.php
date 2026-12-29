<?php

declare(strict_types=1);

namespace MinPin\WordPress\Addons;

use MinPin\Core\Addons\Addon;

/** A key is given once: the add-ons themselves find out which of them it is for. */
final class AddonLicenses
{
    /** @param array<string, Addon> $addons AddonRegistry::all() */
    public function __construct(private readonly array $addons)
    {
    }

    /** @return array{activated: list<string>, answered: bool, reasons: list<string>} names of the add-ons it was for */
    public function activate(#[\SensitiveParameter] string $key): array
    {
        $waiting  = array_filter($this->addons, static fn (Addon $addon): bool => ($addon->license()['state'] ?? 'active') !== 'active');
        $answered = true;
        $reasons  = [];
        foreach ($waiting as $addon) {
            $answer = $addon->activateLicense($key);
            // A key of the bundle has gone to the other add-ons by now.
            if ($answer['accepted']) {
                $reasons = [];
                break;
            }
            $reasons[] = $answer['reason'];
            if (!$answer['answered']) {
                $answered = false;
                break;
            }
        }
        $activated = array_filter($waiting, static fn (Addon $addon): bool => ($addon->license()['state'] ?? '') === 'active');

        return [
            'activated' => array_values(array_map(static fn (Addon $addon): string => $addon->name, $activated)),
            'answered'  => $answered,
            'reasons'   => array_values(array_unique(array_filter($reasons))),
        ];
    }
}
