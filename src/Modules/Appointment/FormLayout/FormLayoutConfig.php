<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\FormLayout;

/**
 * What a form preset keeps: the steps with their fields in order, and the design. The block, the
 * shortcode and every other place that shows the form start from it.
 *
 * Version 2 has "design" (FormDesign). Version 1 had "fieldOverrides" and "appearance", which nothing read.
 */
class FormLayoutConfig
{
    public const VERSION = 1;

    /**
     * @param array<int, array{id: string, title: string, fieldGroups: string[]}> $steps
     */
    public function __construct(
        private readonly string $mode,
        private readonly array $steps,
        private readonly FormDesign $design,
    ) {
    }

    public static function fromArray(array $data): self
    {
        return new self(
            mode: (string) ($data['mode'] ?? 'wizard'),
            steps: $data['steps'] ?? [],
            design: FormDesign::from(is_array($data['design'] ?? null) ? $data['design'] : []),
        );
    }

    public function getMode(): string
    {
        return $this->mode;
    }

    public function getSteps(): array
    {
        return $this->steps;
    }

    public function getDesign(): FormDesign
    {
        return $this->design;
    }

    /**
     * @return string[]
     */
    public function getAllFieldGroupIds(): array
    {
        $ids = [];
        foreach ($this->steps as $step) {
            foreach ($step['fieldGroups'] ?? [] as $groupId) {
                $ids[] = $groupId;
            }
        }
        return $ids;
    }

    public function withSteps(array $steps): self
    {
        return new self($this->mode, $steps, $this->design);
    }

    public function toArray(): array
    {
        return [
            'version' => self::VERSION,
            'mode' => $this->mode,
            'steps' => $this->steps,
            'design' => $this->design->toArray(),
        ];
    }
}
