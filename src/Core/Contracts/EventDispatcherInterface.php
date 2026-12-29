<?php
declare(strict_types=1);
namespace MinPin\Core\Contracts;

interface EventDispatcherInterface
{
    public function dispatch(string $eventName, object $event): void;
    public function listen(string $eventName, callable $listener, int $priority = 10): void;
}
