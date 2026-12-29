<?php

declare(strict_types=1);

namespace MinPin\Core\Addons;

/**
 * What an add-on says about itself in the filter minpin_addons.
 *
 * @phpstan-type License array{state: string, expires: ?string, bundle: bool, manage_url: string}
 */
final class Addon
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $version,
        /** The oldest MinPin it works with. */
        public readonly string $requires,
        /** As WordPress names it: "minpin-invoices/minpin-invoices.php". */
        public readonly string $plugin,
        public readonly ?string $settingsUrl,
        /** @var array{state: callable, activate: callable}|null null: it is not sold, or licensing is off */
        private readonly ?array $licensing = null,
    ) {
    }

    public function isCompatible(): bool
    {
        return version_compare(\MinPin\VERSION, $this->requires, '>=');
    }

    /** @return License|null null: there is no license to speak of; state: none, active or expired */
    public function license(): ?array
    {
        $license = $this->ask('state');
        if ($license === null || !in_array($license['state'] ?? null, ['none', 'active', 'expired'], true)) {
            return null;
        }

        return [
            'state'      => $license['state'],
            'expires'    => is_string($license['expires'] ?? null) ? $license['expires'] : null,
            'bundle'     => ($license['bundle'] ?? false) === true,
            'manage_url' => is_string($license['manage_url'] ?? null) ? $license['manage_url'] : '',
        ];
    }

    /**
     * Sends the key to the shop of the add-on.
     *
     * @return array{accepted: bool, answered: bool, reason: string} answered: false when the shop is silent
     */
    public function activateLicense(#[\SensitiveParameter] string $key): array
    {
        $answer = $this->ask('activate', $key) ?? [];

        return [
            'accepted' => ($answer['accepted'] ?? false) === true,
            'answered' => ($answer['answered'] ?? true) === true,
            'reason'   => is_string($answer['reason'] ?? null) ? $answer['reason'] : '',
        ];
    }

    /** @return array<mixed>|null */
    private function ask(string $what, #[\SensitiveParameter] string ...$with): ?array
    {
        if ($this->licensing === null) {
            return null;
        }
        try {
            $answer = ($this->licensing[$what])(...$with);
        } catch (\Throwable $e) {
            AddonHook::report("licensing.{$what} ({$this->id})", $e);

            return null;
        }

        return is_array($answer) ? $answer : null;
    }
}
