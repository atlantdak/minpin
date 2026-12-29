<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails;

/**
 * Lets everything that reads options see unsaved values
 * for the time of one callback. The database is not touched.
 */
final class DraftOptionsScope
{
    /** @var \Closure(string, callable, int): mixed */
    private readonly \Closure $addFilter;

    /** @var \Closure(string, callable, int): mixed */
    private readonly \Closure $removeFilter;

    /**
     * @param (\Closure(string, callable, int): mixed)|null $addFilter    null → add_filter()
     * @param (\Closure(string, callable, int): mixed)|null $removeFilter null → remove_filter()
     */
    public function __construct(?\Closure $addFilter = null, ?\Closure $removeFilter = null)
    {
        $this->addFilter    = $addFilter ?? static fn (string $hook, callable $callback, int $priority): bool => add_filter($hook, $callback, $priority);
        $this->removeFilter = $removeFilter ?? static fn (string $hook, callable $callback, int $priority): bool => remove_filter($hook, $callback, $priority);
    }

    /**
     * @template T
     * @param array<string, mixed> $changes option name => value, null for a deleted option (OverlayOptionStore::changes())
     * @param \Closure(): T $callback
     * @return T
     */
    public function run(array $changes, \Closure $callback): mixed
    {
        $added = [];
        try {
            foreach ($changes as $name => $value) {
                // "pre_option_*" cannot say false, which is how code sees a missing
                // option. "option_*" can, and it runs only for an option that
                // exists: a missing one gives the default of the caller anyway.
                [$hook, $seen] = $value === null ? ['option_' . $name, false] : ['pre_option_' . $name, $value];
                $filter        = static fn (): mixed => $seen;
                ($this->addFilter)($hook, $filter, PHP_INT_MAX);
                $added[] = [$hook, $filter];
            }

            return $callback();
        } finally {
            foreach ($added as [$hook, $filter]) {
                ($this->removeFilter)($hook, $filter, PHP_INT_MAX);
            }
        }
    }
}
