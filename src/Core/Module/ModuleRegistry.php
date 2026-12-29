<?php
declare(strict_types=1);
namespace MinPin\Core\Module;

use MinPin\Core\Contracts\ModuleInterface;
use MinPin\Core\Schema\SchemaManager;

class ModuleRegistry
{
    /** @var array<string, ModuleInterface> */
    private array $modules = [];

    private SchemaManager $schemaManager;

    public function __construct(SchemaManager $schemaManager)
    {
        $this->schemaManager = $schemaManager;
    }

    public function register(ModuleInterface $module): void
    {
        $this->modules[$module->getId()] = $module;

        // Register module's table schemas
        $tables = $module->getTables();
        if (!empty($tables)) {
            $this->schemaManager->registerSchemas($tables);
        }
    }

    public function get(string $id): ?ModuleInterface
    {
        return $this->modules[$id] ?? null;
    }

    public function has(string $id): bool
    {
        return isset($this->modules[$id]);
    }

    /** @return ModuleInterface[] */
    public function getAll(): array
    {
        return $this->modules;
    }

    /** @return list<ModuleInterface> */
    public function getModules(): array
    {
        return array_values($this->modules);
    }

    /**
     * Boot all registered modules.
     */
    public function boot(): void
    {
        foreach ($this->modules as $module) {
            $module->register();
        }
    }
}
