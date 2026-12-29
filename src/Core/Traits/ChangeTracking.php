<?php

declare(strict_types=1);

namespace MinPin\Core\Traits;

trait ChangeTracking
{
    private array $changes = [];

    protected function trackChange(string $property, mixed $oldValue, mixed $newValue): void
    {
        if ($oldValue !== $newValue) {
            // Preserve the original old value if already tracked
            $originalOld = $this->changes[$property]['old'] ?? $oldValue;
            if ($originalOld === $newValue) {
                // Reverted to original — no net change
                unset($this->changes[$property]);
            } else {
                $this->changes[$property] = [
                    'old' => $originalOld,
                    'new' => $newValue,
                ];
            }
        }
    }

    public function getChanges(): array
    {
        return $this->changes;
    }

    /**
     * @return array<string, mixed>
     */
    public function getChangedValues(): array
    {
        $values = [];

        foreach ($this->changes as $property => $change) {
            $values[$property] = $change['new'];
        }

        return $values;
    }

    public function hasChanges(): bool
    {
        return !empty($this->changes);
    }

    public function markClean(): void
    {
        $this->changes = [];
    }
}
