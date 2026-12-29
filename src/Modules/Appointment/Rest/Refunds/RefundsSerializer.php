<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Refunds;

use MinPin\Core\Payments\Refund;
use MinPin\Modules\Appointment\Rest\Shared\AbstractResourceSerializer;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Serializer for the Refund resource — API shape.
 *
 * Spec: B-2 design §1.3 — immutable WC-style child resource tied to a Payment.
 *
 * ## Context visibility
 *   view  — public fields: id, payment_id, booking_id, amount, currency, status,
 *            reason, date_created_gmt, date_completed_gmt
 *   edit  — view + gateway_refund_id, created_by, metadata (sensitive / PII)
 *   embed — id, payment_id, booking_id, amount, currency, status (minimal)
 *
 * ## Dates
 *   date_created_gmt / date_completed_gmt — ISO-8601 UTC with Z suffix.
 *
 */
final class RefundsSerializer extends AbstractResourceSerializer
{
    private const UTC = 'UTC';

    public function schema(): array
    {
        $ctxAll  = ['view', 'edit', 'embed'];
        $ctxVE   = ['view', 'edit'];
        $ctxEdit = ['edit'];

        return [
            '$schema'    => 'http://json-schema.org/draft-04/schema#',
            'title'      => 'refund',
            'type'       => 'object',
            'properties' => [
                'id'                  => ['type' => 'integer',                         'context' => $ctxAll],
                'payment_id'          => ['type' => 'integer',                         'context' => $ctxAll],
                'booking_id'          => ['type' => 'integer',                         'context' => $ctxAll],
                'amount'              => ['type' => 'string', 'format' => 'decimal',   'context' => $ctxAll],
                'currency'            => ['type' => 'string',                          'context' => $ctxAll],
                'status'              => [
                    'type'    => 'string',
                    'enum'    => ['pending', 'completed', 'failed'],
                    'context' => $ctxAll,
                ],
                'reason'              => ['type' => 'string',                          'context' => $ctxVE],
                'date_created_gmt'    => ['type' => ['string', 'null'], 'format' => 'date-time', 'context' => $ctxVE],
                'date_completed_gmt'  => ['type' => ['string', 'null'], 'format' => 'date-time', 'context' => $ctxVE],
                // edit-only (sensitive)
                'gateway_refund_id'   => ['type' => ['string', 'null'],                'context' => $ctxEdit],
                'created_by'          => ['type' => ['integer', 'null'],               'context' => $ctxEdit],
                'metadata'            => ['type' => ['string', 'null'],                'context' => $ctxEdit],
            ],
        ];
    }

    /**
     * @param object $entity  A Refund instance.
     * @param string $context 'view' | 'edit' | 'embed'
     */
    public function toArray(object $entity, string $context): array
    {
        /** @var Refund $entity */

        $data = [
            'id'                 => $entity->getId(),
            'payment_id'         => $entity->getPaymentId(),
            'booking_id'         => $entity->getBookingId(),
            'amount'             => $entity->getAmount()->getAmount(),
            'currency'           => $entity->getAmount()->getCurrency(),
            'status'             => $entity->getStatus(),
            'reason'             => $entity->getReason(),
            'date_created_gmt'   => $this->formatGmt($entity->getDateCreatedGmt()),
            'date_completed_gmt' => $this->formatGmt($entity->getDateCompletedGmt()),
            // edit-only
            'gateway_refund_id'  => $entity->getGatewayRefundId(),
            'created_by'         => $entity->getCreatedBy(),
            'metadata'           => $entity->getMetadata(),
        ];

        return $this->stripByContext($data, $context);
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    private function formatGmt(?string $raw): ?string
    {
        if ($raw === null || $raw === '' || $raw === '0000-00-00 00:00:00') {
            return null;
        }
        try {
            $dt = new DateTimeImmutable($raw, new DateTimeZone(self::UTC));
            return $dt->format('Y-m-d\\TH:i:s\\Z');
        } catch (\Throwable) {
            return null;
        }
    }
}
