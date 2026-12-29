<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Settings;

class SettingsGroupRegistry
{
    /** @var array<string, GroupHandlerInterface> */
    private array $handlers = [];

    public function register(GroupHandlerInterface $handler): void
    {
        $this->handlers[$handler->groupId()] = $handler;
    }

    public function has(string $groupId): bool
    {
        return isset($this->handlers[$groupId]);
    }

    /**
     * Registers add-on groups: skips anything that is not a GroupHandlerInterface
     * and ids already taken (core groups cannot be replaced). Order is kept.
     *
     * Takes the raw filter result: a non-array becomes [$candidates]. Not
     * (array): casting would turn a single handler object into an array of its
     * properties, and it would silently disappear. null registers nothing.
     */
    public function registerExtensions(mixed $candidates): void
    {
        if ($candidates === null) {
            return;
        }
        if (!is_array($candidates)) {
            $candidates = [$candidates];
        }

        foreach ($candidates as $candidate) {
            if (!$candidate instanceof GroupHandlerInterface) {
                continue;
            }
            if ($this->has($candidate->groupId())) {
                continue;
            }
            $this->register($candidate);
        }
    }

    public function get(string $groupId): ?GroupHandlerInterface
    {
        return $this->handlers[$groupId] ?? null;
    }

    /** @return list<string> */
    public function listGroups(): array
    {
        return array_keys($this->handlers);
    }

    /** @return list<GroupHandlerInterface> */
    public function all(): array
    {
        return array_values($this->handlers);
    }
}
