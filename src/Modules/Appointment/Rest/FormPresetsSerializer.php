<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest;

use MinPin\Modules\Appointment\Entities\FormPreset;
use MinPin\Modules\Appointment\Rest\Shared\AbstractResourceSerializer;

class FormPresetsSerializer extends AbstractResourceSerializer
{
    public function schema(): array
    {
        return [
            '$schema' => 'http://json-schema.org/draft-04/schema#',
            'title'   => 'form_preset',
            'type'    => 'object',
            'properties' => [
                'id'              => ['type' => 'integer',           'context' => ['view', 'edit', 'embed']],
                'name'            => ['type' => 'string',            'context' => ['view', 'edit', 'embed']],
                'slug'            => ['type' => 'string',            'context' => ['view', 'edit', 'embed']],
                'field_groups'    => ['type' => 'array',             'context' => ['view', 'edit']],
                // GET is open to booking readers (they render the admin booking form from
                // field_groups); the delivery/presentation config is services-manager data.
                'delivery_config' => ['type' => 'object',            'context' => ['view', 'edit'], 'required_cap' => 'minpin_manage_services'],
                'is_default'      => ['type' => 'boolean',           'context' => ['view', 'edit', 'embed']],
                'date_created_gmt'  => ['type' => ['string', 'null'], 'context' => ['view', 'edit']],
                'date_modified_gmt' => ['type' => ['string', 'null'], 'context' => ['view', 'edit']],
            ],
        ];
    }

    public function toArray(object $entity, string $context): array
    {
        /** @var FormPreset $entity */
        $config = $entity->getConfig();

        $data = [
            'id'              => $entity->getId(),
            'name'            => $entity->getTitle(),
            'slug'            => $entity->getSlug(),
            'field_groups'    => $config['steps'] ?? [],
            'delivery_config' => $this->extractDeliveryConfig($config),
            'is_default'      => $this->resolveIsDefault($entity),
            'date_created_gmt'  => $entity->getCreatedAt(),
            'date_modified_gmt' => $entity->getUpdatedAt(),
        ];

        return $this->stripByContext($data, $context);
    }

    /**
     * Extract all config keys except 'steps' as the delivery/presentation config.
     *
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    private function extractDeliveryConfig(array $config): array
    {
        $delivery = $config;
        unset($delivery['steps']);
        return $delivery;
    }

    private function resolveIsDefault(FormPreset $entity): bool
    {
        if ($entity->getId() === null) {
            return false;
        }
        if (!function_exists('get_option')) {
            return false;
        }
        $defaultId = (int) get_option('minpin_default_form_preset_id', 0);
        return $defaultId > 0 && $defaultId === $entity->getId();
    }
}
