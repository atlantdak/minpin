<?php
declare(strict_types=1);
namespace MinPin\Core\Contracts;

interface ModuleInterface
{
    public function getId(): string;
    public function getName(): string;
    public function getVersion(): string;
    public function getTables(): array;
    public function getApiNamespace(): string;
    public function register(): void;
    public function activate(): void;
    public function deactivate(): void;
    public function bookingExists(int $id): bool;
}
