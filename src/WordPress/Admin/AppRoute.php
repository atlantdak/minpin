<?php
// src/WordPress/Admin/AppRoute.php
declare(strict_types=1);

namespace MinPin\WordPress\Admin;

final class AppRoute
{
    /**
     * @param array<string, string> $params Filter/sort/pagination params only
     *                                       (reserved keys page/module/view/tab/id are excluded)
     */
    public function __construct(
        public readonly string $module,
        public readonly string $view,
        public readonly ?string $tab = null,
        public readonly ?int $entityId = null,
        public readonly array $params = [],
    ) {}

    public function toArray(): array
    {
        return [
            'module' => $this->module,
            'view' => $this->view,
            'tab' => $this->tab,
            'entityId' => $this->entityId,
            'params' => $this->params ?: (object) [],
        ];
    }
}
