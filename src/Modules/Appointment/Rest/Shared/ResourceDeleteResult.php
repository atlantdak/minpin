<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Shared;

final class ResourceDeleteResult
{
    /** @param array<string, mixed>|null $previous */
    private function __construct(
        public readonly int $id,
        public readonly bool $force,
        public readonly ?array $previous,
    ) {
    }

    /** @param array<string, mixed>|null $previous */
    public static function soft(int $id, ?array $previous = null): self
    {
        return new self($id, false, $previous);
    }

    /** @param array<string, mixed>|null $previous */
    public static function force(int $id, ?array $previous = null): self
    {
        return new self($id, true, $previous);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $out = ['deleted' => true, 'id' => $this->id, 'force' => $this->force];
        if ($this->previous !== null) {
            $out['previous'] = $this->previous;
        }
        return $out;
    }
}
