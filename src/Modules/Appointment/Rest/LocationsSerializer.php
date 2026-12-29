<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest;

use MinPin\Modules\Appointment\Entities\Location;
use MinPin\Modules\Appointment\Rest\Shared\AbstractResourceSerializer;

class LocationsSerializer extends AbstractResourceSerializer
{
    public function schema(): array
    {
        return [
            '$schema' => 'http://json-schema.org/draft-04/schema#',
            'title'   => 'location',
            'type'    => 'object',
            'properties' => [
                'id'       => ['type' => 'integer', 'context' => ['view', 'edit', 'embed']],
                'status'   => ['type' => 'string', 'enum' => ['draft', 'published', 'trashed'], 'context' => ['view', 'edit']],
                'name'     => ['type' => 'string', 'context' => ['view', 'edit', 'embed']],
                'description' => ['type' => 'string', 'context' => ['view', 'edit']],
                'address'  => ['type' => ['string', 'null'], 'context' => ['view', 'edit']],
                'city'     => ['type' => ['string', 'null'], 'context' => ['view', 'edit']],
                'country'  => ['type' => ['string', 'null'], 'context' => ['view', 'edit']],
                'postcode' => ['type' => ['string', 'null'], 'context' => ['view', 'edit']],
                'timezone' => ['type' => ['string', 'null'], 'context' => ['view', 'edit']],
                'phone'    => ['type' => ['string', 'null'], 'context' => ['view', 'edit']],
                'email'    => ['type' => ['string', 'null'], 'context' => ['view', 'edit']],
                'lat'      => ['type' => ['number', 'null'],  'context' => ['view', 'edit']],
                'lng'      => ['type' => ['number', 'null'],  'context' => ['view', 'edit']],
                'color'      => ['type' => 'string',  'context' => ['edit']],
                'sort_order' => ['type' => 'integer', 'context' => ['edit']],
                'date_created'      => ['type' => ['string', 'null'], 'context' => ['view', 'edit']],
                'date_created_gmt'  => ['type' => ['string', 'null'], 'context' => ['view', 'edit']],
                'date_modified_gmt' => ['type' => ['string', 'null'], 'context' => ['view', 'edit']],
            ],
        ];
    }

    public function toArray(object $entity, string $context): array
    {
        /** @var Location $entity */
        $data = [
            'id'       => $entity->getId(),
            'status'   => $entity->getStatus(),
            'name'     => $entity->getName(),
            'description' => $entity->getInfo(),
            'address'  => $entity->getAddress(),
            'city'     => $entity->getCity(),
            'country'  => $entity->getCountry(),
            'postcode' => $entity->getPostcode(),
            'timezone' => $entity->getTimezone(),
            'phone'    => $entity->getPhone(),
            'email'    => $entity->getEmail(),
            'lat'      => $entity->getLat(),
            'lng'      => $entity->getLng(),
            'color'      => $entity->getColor(),
            'sort_order' => $entity->getSortOrder(),
            'date_created'      => $entity->getDateCreatedLocal(),
            'date_created_gmt'  => $entity->getDateCreatedGmt(),
            'date_modified_gmt' => $entity->getDateModifiedGmt(),
        ];
        return $this->stripByContext($data, $context);
    }
}
