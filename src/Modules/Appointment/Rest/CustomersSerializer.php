<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest;

use MinPin\Core\Customers\Customer;
use MinPin\Core\Customers\CustomerEraseService;
use MinPin\Modules\Appointment\Rest\Shared\AbstractResourceSerializer;

class CustomersSerializer extends AbstractResourceSerializer
{
    public function schema(): array
    {
        return [
            '$schema'    => 'http://json-schema.org/draft-04/schema#',
            'title'      => 'customer',
            'type'       => 'object',
            'properties' => [
                'id'         => ['type' => 'integer', 'context' => ['view', 'edit', 'embed']],
                'name'       => ['type' => 'string',  'context' => ['view', 'edit', 'embed']],
                'first_name' => ['type' => 'string',  'context' => ['view', 'edit']],
                'last_name'  => ['type' => 'string',  'context' => ['view', 'edit']],
                'email'      => [
                    'type' => ['string', 'null'],
                    'context' => ['view', 'edit'],
                    'required_cap' => 'minpin_read_customers_pii',
                ],
                'phone' => [
                    'type' => ['string', 'null'],
                    'context' => ['view', 'edit'],
                    'required_cap' => 'minpin_read_customers_pii',
                ],
                'phone_e164' => [
                    'type' => ['string', 'null'],
                    'context' => ['view', 'edit'],
                    'required_cap' => 'minpin_read_customers_pii',
                ],
                'wp_user_id' => ['type' => ['integer', 'null'], 'context' => ['view', 'edit']],
                'notes'      => ['type' => ['string', 'null'],  'context' => ['edit']],
                'is_erased'  => ['type' => 'boolean', 'context' => ['view', 'edit']],
                'stats'      => [
                    'type' => 'object',
                    'context' => ['view', 'edit'],
                    'properties' => [
                        'total_bookings'   => ['type' => 'integer'],
                        'total_spent'      => ['type' => 'string', 'required_cap' => 'minpin_read_payments'],
                        'last_booking_gmt' => ['type' => ['string', 'null']],
                    ],
                ],
                'provenance' => [
                    'type' => 'object',
                    'context' => ['edit'],
                    'properties' => [
                        'created_from_booking_id' => ['type' => ['integer', 'null']],
                        'match_method'            => ['type' => ['string', 'null']],
                        'match_confidence'        => ['type' => ['number', 'null']],
                        'potential_duplicate_of'  => ['type' => ['integer', 'null']],
                    ],
                ],
                // Only GET /customers/{id}, and only for a viewer who may erase.
                'removal' => [
                    'type' => 'object',
                    'context' => ['edit'],
                    'required_cap' => 'minpin_erase_customers',
                    'properties' => [
                        'delete_refused' => ['type' => ['string', 'null']],
                        'failed_addons'  => ['type' => 'array', 'items' => ['type' => 'string']],
                    ],
                ],
                'date_created'      => ['type' => 'string', 'context' => ['view', 'edit']],
                'date_created_gmt'  => ['type' => 'string', 'context' => ['view', 'edit']],
                'date_modified_gmt' => ['type' => 'string', 'context' => ['view', 'edit']],
            ],
        ];
    }

    /**
     * @param array{total_bookings?:int, total_spent?:string, last_booking_gmt?:?string}|null $stats
     *        this customer's row from CustomerStatsService::statsFor() (spec F47);
     *        null emits the zero defaults
     */
    public function toArray(object $entity, string $context, ?array $stats = null): array
    {
        /** @var Customer $entity */
        $first = $entity->getFirstName();
        $last  = $entity->getLastName();
        $name  = CustomerEraseService::shownName($entity->getDisplayName());
        if ($name === '') {
            $name = __('Unknown', 'minpin');
        }

        $provenance = $entity->getMatchProvenance() ?? [];

        $data = [
            'id'         => $entity->getId(),
            'name'       => $name,
            'first_name' => $first,
            'last_name'  => $last,
            'email'      => $entity->getEmail(),
            'phone'      => $entity->getPhone(),
            'phone_e164' => $entity->getPhoneE164(),
            'wp_user_id' => $entity->getWpUserId(),
            'notes'      => $entity->getNotes(),
            'is_erased'  => $entity->isErased(),
            'stats'      => $this->statsBlock($stats),
            'provenance' => [
                'created_from_booking_id' => $entity->getCreatedFromBookingId(),
                'match_method'            => $provenance['method']     ?? null,
                'match_confidence'        => $provenance['confidence'] ?? null,
                'potential_duplicate_of'  => $entity->getPotentialDuplicateOf(),
            ],
            'date_created'      => $entity->getDateCreatedLocal(),
            'date_created_gmt'  => $entity->getDateCreatedGmt(),
            'date_modified_gmt' => $entity->getDateModifiedGmt(),
        ];

        return $this->stripByContext($data, $context);
    }

    /**
     * @param array<string, mixed>|null $stats
     * @return array<string, mixed>
     */
    public function statsBlock(?array $stats): array
    {
        if ($stats === null) {
            return ['total_bookings' => 0, 'total_spent' => '0.00', 'last_booking_gmt' => null];
        }
        return [
            'total_bookings'   => (int) ($stats['total_bookings'] ?? 0),
            'total_spent'      => (string) ($stats['total_spent'] ?? '0.00'),
            'last_booking_gmt' => $stats['last_booking_gmt'] ?? null,
        ];
    }
}
