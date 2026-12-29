<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Settings\Fields;

/**
 * One choice of a select/radio field.
 */
final class FieldOption
{
    public function __construct(
        public readonly string $value,
        public readonly string $label,
        public readonly ?string $description = null,
        /** Group in the list (time zones: "Europe", "Manual offsets"). */
        public readonly ?string $group = null,
    ) {
    }

    /** @return array{value:string,label:string,description:?string,group:?string} */
    public function toArray(): array
    {
        return [
            'value'       => $this->value,
            'label'       => $this->label,
            'description' => $this->description,
            'group'       => $this->group,
        ];
    }
}
