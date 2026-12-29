<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest;

use MinPin\Modules\Appointment\Entities\ScheduleEntry;
use MinPin\Modules\Appointment\Rest\Shared\AbstractResourceSerializer;

/**
 * Serializes a ScheduleEntry entity into a REST response array.
 *
 * Shape matches ScheduleEntry::toArray() — exactly 9 fields, no timestamps
 * (the entity has none). All fields are available in view/edit/embed contexts.
 *
 * Per spec §2.2 (B-2 schedules amendment): aggregate rules/exceptions refactor
 * is deferred; this serializer covers the live per-entry shape only.
 */
class SchedulesSerializer extends AbstractResourceSerializer
{
    public function schema(): array
    {
        // BranchSchedule adds `restricted: true` to a row it narrows; no other row carries the key.
        return [
            '$schema'    => 'http://json-schema.org/draft-04/schema#',
            'title'      => 'schedule_entry',
            'type'       => 'object',
            'properties' => [
                'id'          => ['type' => ['integer', 'null'],  'context' => ['view', 'edit', 'embed']],
                'employee_id' => ['type' => 'integer',            'context' => ['view', 'edit', 'embed']],
                'location_id' => ['type' => ['integer', 'null'],  'context' => ['view', 'edit', 'embed']],
                'day_of_week' => ['type' => ['integer', 'null'],  'context' => ['view', 'edit', 'embed']],
                'start_date'  => ['type' => ['string',  'null'],  'context' => ['view', 'edit', 'embed']],
                'end_date'    => ['type' => ['string',  'null'],  'context' => ['view', 'edit', 'embed']],
                'start_time'  => ['type' => ['string',  'null'],  'context' => ['view', 'edit', 'embed']],
                'end_time'    => ['type' => ['string',  'null'],  'context' => ['view', 'edit', 'embed']],
                'type'        => ['type' => 'string', 'enum' => ['work', 'break', 'lunch', 'day_off'], 'context' => ['view', 'edit', 'embed']],
                'restricted'  => ['type' => 'boolean', 'context' => ['view', 'edit', 'embed']],
            ],
        ];
    }

    public function toArray(object $entity, string $context): array
    {
        /** @var ScheduleEntry $entity */
        $data = [
            'id'          => $entity->id,
            'employee_id' => $entity->employeeId,
            'location_id' => $entity->locationId,
            'day_of_week' => $entity->dayOfWeek,
            'start_date'  => $entity->startDate,
            'end_date'    => $entity->endDate,
            'start_time'  => $entity->startTime,
            'end_time'    => $entity->endTime,
            'type'        => $entity->type->value,
        ];

        return $this->stripByContext($data, $context);
    }
}
