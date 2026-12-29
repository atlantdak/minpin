<?php

declare(strict_types=1);

namespace MinPin\WordPress\Event;

use MinPin\Core\Contracts\EventDispatcherInterface;

class WpEventDispatcher implements EventDispatcherInterface
{
    private string $prefix;

    public function __construct(string $prefix = 'minpin_')
    {
        $this->prefix = $prefix;
    }

    public function dispatch(string $eventName, object $event): void
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- The prefix starts with minpin_.
        do_action($this->prefix . $eventName, $event);
    }

    public function listen(string $eventName, callable $listener, int $priority = 10): void
    {
        add_action($this->prefix . $eventName, $listener, $priority);
    }
}
