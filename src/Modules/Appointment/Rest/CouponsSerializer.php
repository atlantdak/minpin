<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest;

use MinPin\Modules\Appointment\Entities\CouponData;
use MinPin\Modules\Appointment\Rest\Shared\AbstractResourceSerializer;

class CouponsSerializer extends AbstractResourceSerializer
{
    public function schema(): array
    {
        return [
            '$schema' => 'http://json-schema.org/draft-04/schema#',
            'title'   => 'coupon',
            'type'    => 'object',
            'properties' => [
                'id'             => ['type' => 'integer', 'context' => ['view', 'edit', 'embed']],
                'code'           => ['type' => 'string', 'context' => ['view', 'edit', 'embed']],
                'description'    => ['type' => 'string', 'context' => ['view', 'edit']],
                'discount_type'  => ['type' => 'string', 'enum' => ['percentage', 'fixed'], 'context' => ['view', 'edit']],
                'amount'         => ['type' => 'string', 'context' => ['view', 'edit']],
                'service_ids'    => ['type' => 'array', 'items' => ['type' => 'integer'], 'context' => ['view', 'edit']],
                'date_expires'   => ['type' => ['string', 'null'], 'context' => ['view', 'edit']],
                'max_usage'      => ['type' => 'integer', 'context' => ['view', 'edit']],
                // Written only by CouponRepository::incrementUsage().
                'usage_count'    => ['type' => 'integer', 'context' => ['view', 'edit'], 'readonly' => true],
                'min_date'       => ['type' => ['string', 'null'], 'context' => ['view', 'edit']],
                'max_date'       => ['type' => ['string', 'null'], 'context' => ['view', 'edit']],
                'is_public'      => ['type' => 'boolean', 'context' => ['view', 'edit']],
                // max_per_customer: not in CouponData — omitted from schema intentionally (no such field)
            ],
        ];
    }

    public function toArray(object $entity, string $context): array
    {
        /** @var CouponData $entity */
        $data = [
            'id'            => $entity->id,
            'code'          => $entity->code,
            'description'   => $entity->description,
            'discount_type' => $entity->type,          // CouponData::$type maps to spec's discount_type
            'amount'        => $entity->amount,
            'service_ids'   => $entity->serviceIds,
            'date_expires'  => $entity->expirationDate, // CouponData::$expirationDate maps to date_expires
            'max_usage'     => $entity->usageLimit,     // CouponData::$usageLimit maps to spec's max_usage
            'usage_count'   => $entity->usageCount,
            'min_date'      => $entity->minDate,
            'max_date'      => $entity->maxDate,
            'is_public'     => $entity->isPublic,
        ];

        return $this->stripByContext($data, $context);
    }
}
