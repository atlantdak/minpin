<?php

declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.

namespace MinPin\Modules\Appointment\Rest\Settings\Fields;

/**
 * Server-side description of one settings group: its sections and fields.
 */
final class SettingsGroupDescriptor
{
    /** @var array<string, SettingField> */
    private readonly array $fieldsByKey;

    /** @param list<SettingSection> $sections */
    public function __construct(
        public readonly string $id,
        public readonly string $label,
        public readonly ?string $description,
        public readonly bool $developer,
        public readonly array $sections,
        /** About the whole group: shown above its sections. */
        public readonly ?string $warning = null,
    ) {
        $byKey = [];
        foreach ($sections as $section) {
            if (!$section instanceof SettingSection) {
                throw new \InvalidArgumentException('Group sections must be SettingSection instances.');
            }
            foreach ($section->fields as $field) {
                if (isset($byKey[$field->key])) {
                    throw new \InvalidArgumentException(sprintf('Duplicate setting key "%s".', $field->key));
                }
                $byKey[$field->key] = $field;
            }
        }
        $this->fieldsByKey = $byKey;
    }

    /** @return array<string, SettingField> by key, in section order */
    public function fields(): array
    {
        return $this->fieldsByKey;
    }

    /**
     * @param (\Closure(SettingField): bool)|null $isReadOnly defaults to "everything is editable"
     * @return array{id:string,label:string,description:?string,developer:bool,sections:list<array<string,mixed>>,warning:?string}
     */
    public function toArray(?\Closure $isReadOnly = null): array
    {
        $isReadOnly ??= static fn (SettingField $field): bool => false;

        return [
            'id'          => $this->id,
            'label'       => $this->label,
            'description' => $this->description,
            'developer'   => $this->developer,
            'sections'    => array_map(
                static fn (SettingSection $section): array => $section->toArray($isReadOnly),
                array_values($this->sections),
            ),
            'warning'     => $this->warning,
        ];
    }
}
