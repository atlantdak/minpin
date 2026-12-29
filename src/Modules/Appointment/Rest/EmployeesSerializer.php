<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest;

use MinPin\Modules\Appointment\Entities\Employee;
use MinPin\Modules\Appointment\Rest\Shared\AbstractResourceSerializer;

class EmployeesSerializer extends AbstractResourceSerializer
{
    public function schema(): array
    {
        return [
            '$schema' => 'http://json-schema.org/draft-04/schema#',
            'title'   => 'employee',
            'type'    => 'object',
            'properties' => [
                'id'          => ['type' => 'integer', 'context' => ['view', 'edit', 'embed']],
                'status'      => ['type' => 'string', 'enum' => ['draft', 'published', 'trashed'], 'context' => ['view', 'edit']],
                'name'        => ['type' => 'string', 'context' => ['view', 'edit', 'embed']],
                'email'       => [
                    'type' => ['string', 'null'], 'context' => ['view', 'edit'],
                    'required_cap' => 'minpin_read_employee_contacts',
                ],
                'phone'       => [
                    'type' => ['string', 'null'], 'context' => ['view', 'edit'],
                    'required_cap' => 'minpin_read_employee_contacts',
                ],
                'wp_user_id'  => [
                    'type' => ['integer', 'null'], 'context' => ['view', 'edit'],
                    // The link grants a data scope; anonymous booking traffic must not
                    // learn WordPress user ids.
                    'required_cap' => 'minpin_manage_employees',
                ],
                'timezone'    => ['type' => ['string', 'null'], 'context' => ['view', 'edit']],
                'color'       => ['type' => ['string', 'null'], 'context' => ['view', 'edit', 'embed']],
                'bio'         => ['type' => ['string', 'null'], 'context' => ['view', 'edit']],
                'avatar_url'  => ['type' => ['string', 'null'], 'context' => ['view', 'edit']],
                'services'    => ['type' => 'array', 'items' => ['type' => 'integer'], 'context' => ['view', 'edit']],
                'default_location_id' => ['type' => ['integer', 'null'], 'context' => ['view', 'edit']],
                'contacts'         => [
                    'type' => 'array', 'context' => ['view', 'edit'],
                    'required_cap' => 'minpin_read_employee_contacts',
                    'items' => ['type' => 'object', 'properties' => ['key' => ['type' => 'string'], 'value' => ['type' => 'string']]],
                ],
                'social_networks'  => [
                    'type' => 'array', 'context' => ['view', 'edit'],
                    'required_cap' => 'minpin_read_employee_contacts',
                    'items' => ['type' => 'object', 'properties' => ['key' => ['type' => 'string'], 'value' => ['type' => 'string']]],
                ],
                'additional_info'  => [
                    'type' => 'array', 'context' => ['view', 'edit'],
                    'required_cap' => 'minpin_read_employee_contacts',
                    'items' => ['type' => 'object', 'properties' => ['key' => ['type' => 'string'], 'value' => ['type' => 'string']]],
                ],
                'sort_order'        => ['type' => 'integer', 'context' => ['edit']],
                'date_created'      => ['type' => ['string', 'null'], 'context' => ['view', 'edit']],
                'date_created_gmt'  => ['type' => ['string', 'null'], 'context' => ['view', 'edit']],
                'date_modified_gmt' => ['type' => ['string', 'null'], 'context' => ['view', 'edit']],
            ],
        ];
    }

    public function toArray(object $entity, string $context): array
    {
        /** @var Employee $entity */
        $data = [
            'id'          => $entity->getId(),
            'status'      => $entity->getStatus(),
            'name'        => $entity->getFullName(),
            'email'       => $entity->getEmail() !== '' ? $entity->getEmail() : null,
            'phone'       => $entity->getPhone() !== '' ? $entity->getPhone() : null,
            'wp_user_id'  => $entity->getWpUserId(),
            'timezone'    => $entity->getTimezone(),
            'color'       => $entity->getColor(),
            'bio'         => $entity->getBio(),
            'avatar_url'  => $entity->getAvatarUrl(),
            'contacts'         => $entity->getContacts(),
            'social_networks'  => $entity->getSocialNetworks(),
            'additional_info'  => $entity->getAdditionalInfo(),
            'services'    => $entity->getServiceIds(),
            'default_location_id' => $entity->getDefaultLocationId(),
            'sort_order'  => $entity->getSortOrder(),
            'date_created'      => $entity->getDateCreatedLocal(),
            'date_created_gmt'  => $entity->getDateCreatedGmt(),
            'date_modified_gmt' => $entity->getDateModifiedGmt(),
        ];
        return $this->stripByContext($data, $context);
    }
}
