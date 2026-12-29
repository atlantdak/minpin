<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest;

use MinPin\Modules\Appointment\Entities\Service;
use MinPin\Modules\Appointment\Rest\Shared\AbstractResourceSerializer;

class ServicesSerializer extends AbstractResourceSerializer
{
    public function schema(): array
    {
        return [
            '$schema' => 'http://json-schema.org/draft-04/schema#',
            'title'   => 'service',
            'type'    => 'object',
            'properties' => [
                'id'                    => ['type' => 'integer', 'context' => ['view', 'edit', 'embed']],
                'status'                => ['type' => 'string',  'enum' => ['draft', 'published', 'trashed'], 'context' => ['view', 'edit']],
                'name'                  => ['type' => 'string',  'context' => ['view', 'edit', 'embed']],
                'description'           => ['type' => 'string',  'context' => ['view', 'edit']],
                'image_url'             => ['type' => ['string', 'null'], 'context' => ['view', 'edit']],
                'type'                  => ['type' => 'string',  'enum' => ['on_premise', 'online'], 'context' => ['view', 'edit']],
                'duration_minutes'      => ['type' => 'integer', 'context' => ['view', 'edit', 'embed']],
                'buffer_before_minutes' => ['type' => 'integer', 'context' => ['view', 'edit']],
                'buffer_after_minutes'  => ['type' => 'integer', 'context' => ['view', 'edit']],
                'capacity_mode'         => ['type' => 'string',  'enum' => ['private', 'group'], 'context' => ['view', 'edit']],
                'min_capacity'          => ['type' => 'integer', 'context' => ['view', 'edit']],
                'max_capacity'          => ['type' => 'integer', 'context' => ['view', 'edit']],
                'multiply_price'        => ['type' => 'boolean', 'context' => ['view', 'edit']],
                'quantity_label'        => ['type' => 'string',  'context' => ['view', 'edit']],
                'price'                 => ['type' => 'string',  'context' => ['view', 'edit', 'embed']],
                // What the booking form has to say before it takes money; null when there is no deposit.
                'deposit'               => [
                    'type'       => ['object', 'null'],
                    'context'    => ['view'],
                    'properties' => [
                        'type'   => ['type' => 'string', 'enum' => ['fixed', 'percentage']],
                        'amount' => ['type' => 'string'],
                    ],
                ],
                // Not for the public: the free times already follow the limits, and a note may hold a door code.
                'color'                 => ['type' => 'string',  'context' => ['edit']],
                'sort_order'            => ['type' => 'integer', 'context' => ['edit']],
                'deposit_type'          => ['type' => 'string',  'enum' => ['disabled', 'fixed', 'percentage'], 'context' => ['edit']],
                'deposit_amount'        => ['type' => 'string',  'context' => ['edit']],
                'min_booking_advance'   => ['type' => ['integer', 'null'], 'context' => ['edit']],
                'max_booking_advance'   => ['type' => ['integer', 'null'], 'context' => ['edit']],
                'time_step_override'    => ['type' => 'integer', 'context' => ['edit']],
                'notification_notice_1' => ['type' => 'string',  'context' => ['edit']],
                'notification_notice_2' => ['type' => 'string',  'context' => ['edit']],
                'cost_basis'            => ['type' => ['string', 'null'], 'context' => ['edit'], 'required_cap' => 'minpin_manage_services'],
                'default_timezone'      => ['type' => ['string', 'null'], 'context' => ['view', 'edit']],
                'default_employee_id'   => ['type' => ['integer', 'null'], 'context' => ['view', 'edit']],
                'default_location_id'   => ['type' => ['integer', 'null'], 'context' => ['view', 'edit']],
                'category_id'           => ['type' => ['integer', 'null'], 'context' => ['view', 'edit']],
                'employees'             => ['type' => 'array',   'items' => ['type' => 'integer'], 'context' => ['view', 'edit']],
                // Employees whose price, duration or number of people differs; null inside is "as the service".
                'employee_overrides'    => ['type' => 'array', 'context' => ['view', 'edit'], 'items' => [
                    'type'       => 'object',
                    'properties' => [
                        'employee_id'      => ['type' => 'integer'],
                        'price'            => ['type' => ['string', 'null']],
                        'duration_minutes' => ['type' => ['integer', 'null']],
                        'min_capacity'     => ['type' => ['integer', 'null']],
                        'max_capacity'     => ['type' => ['integer', 'null']],
                    ],
                ]],
                'locations'             => ['type' => 'array',   'items' => ['type' => 'integer'], 'context' => ['view', 'edit']],
                'date_created'          => ['type' => ['string', 'null'], 'context' => ['view', 'edit']],
                'date_created_gmt'      => ['type' => ['string', 'null'], 'context' => ['view', 'edit']],
                'date_modified_gmt'     => ['type' => ['string', 'null'], 'context' => ['view', 'edit']],
            ],
        ];
    }

    public function toArray(object $entity, string $context): array
    {
        /** @var Service $entity */
        $data = [
            'id'                    => $entity->getId(),
            'status'                => $entity->getStatus(),
            'name'                  => $entity->getTitle(),
            'description'           => $entity->getDescription(),
            'type'                  => $entity->getType(),
            'duration_minutes'      => $entity->getDuration(),
            'buffer_before_minutes' => $entity->getBufferTimeBefore(),
            'buffer_after_minutes'  => $entity->getBufferTimeAfter(),
            'capacity_mode'         => $entity->isGroupService() ? 'group' : 'private',
            'price'                 => $entity->getPrice()->getAmount(),
            'deposit'               => $entity->getDepositType()->isEnabled() && $entity->getDepositAmount()->isPositive()
                ? ['type' => $entity->getDepositType()->value, 'amount' => $entity->getDepositAmount()->getAmount()]
                : null,
            'cost_basis'            => $entity->getCostBasis()?->getAmount(),
            'default_timezone'      => $entity->getDefaultTimezone(),
            'default_employee_id'   => $entity->getDefaultEmployeeId(),
            'default_location_id'   => $entity->getDefaultLocationId(),
            'category_id'           => $entity->getCategoryId(),
            'employees'             => $entity->getEmployeeIds(),
            'employee_overrides'    => EmployeeOverrides::of($entity),
            'locations'             => $entity->getLocationIds(),
            'date_created'          => $entity->getDateCreatedLocal(),
            'date_created_gmt'      => $entity->getDateCreatedGmt(),
            'date_modified_gmt'     => $entity->getDateModifiedGmt(),
        ] + ServiceFields::of($entity);

        return $this->stripByContext($data, $context);
    }
}
