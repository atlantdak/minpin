<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Payments;

use MinPin\Core\Contracts\DescribesPayment;
use MinPin\Core\Contracts\HoldsMoney;
use MinPin\Core\Enums\PaymentStatus;
use MinPin\Core\Payments\GatewayRegistry;
use MinPin\Core\Payments\OfflinePayments;
use MinPin\Core\Payments\Payment;
use MinPin\Modules\Appointment\Payments\HeldPayments;
use MinPin\Modules\Appointment\Rest\Shared\AbstractResourceSerializer;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Serializer for the Payment resource — API shape.
 *
 * Spec: master §3.9 + B-2 design §1.2 (5-status FSM; no refund status on payments).
 *
 * ## Context visibility
 *   view  — public fields: id, booking_id, status, amount, currency, gateway,
 *            gateway_transaction_id, gateway_url, refund_by_hand, recorded_by_hand, receipt_url, held_until_gmt, can_settle_hold, hold_waiting, note, module_type, date_created_gmt, date_processed_gmt
 *   edit  — view + metadata (raw gateway response), gateway_mode, customer_id
 *   embed — id, status, amount, currency (minimal for _embed)
 *
 * ## Dates
 *   date_created_gmt / date_processed_gmt — ISO-8601 UTC with Z suffix.
 *
 */
final class PaymentsSerializer extends AbstractResourceSerializer
{
    private const UTC = 'UTC';

    /** @param ?GatewayRegistry $gateways null only in unit tests: then every refund is by hand */
    public function __construct(private readonly ?GatewayRegistry $gateways = null)
    {
    }

    public function schema(): array
    {
        $ctxAll  = ['view', 'edit', 'embed'];
        $ctxVE   = ['view', 'edit'];
        $ctxEdit = ['edit'];

        return [
            '$schema'    => 'http://json-schema.org/draft-04/schema#',
            'title'      => 'payment',
            'type'       => 'object',
            'properties' => [
                'id'                     => ['type' => 'integer',             'context' => $ctxAll],
                'booking_id'             => ['type' => 'integer',             'context' => $ctxAll],
                'status'                 => [
                    'type'    => 'string',
                    'enum'    => PaymentStatus::schema(),
                    'context' => $ctxAll,
                ],
                'amount'                 => ['type' => 'string',  'format' => 'decimal', 'context' => $ctxAll],
                'currency'               => ['type' => 'string',  'minLength' => 3, 'maxLength' => 3, 'context' => $ctxAll],
                'gateway'                => ['type' => 'string',              'context' => $ctxVE],
                'gateway_transaction_id' => ['type' => ['string', 'null'],   'context' => $ctxVE],
                'gateway_url'            => ['type' => ['string', 'null'], 'format' => 'uri', 'context' => $ctxVE],
                'refund_by_hand'         => ['type' => 'boolean',             'context' => $ctxVE],
                'recorded_by_hand'       => ['type' => 'boolean',             'context' => $ctxVE],
                'receipt_url'            => ['type' => ['string', 'null'], 'format' => 'uri', 'context' => $ctxVE],
                'held_until_gmt'         => ['type' => ['string', 'null'], 'format' => 'date-time', 'context' => $ctxVE],
                'can_settle_hold'        => ['type' => 'boolean',             'context' => $ctxVE],
                'hold_waiting'           => ['type' => 'boolean',             'context' => $ctxVE],
                'note'                   => ['type' => 'string',              'context' => $ctxVE],
                'module_type'            => ['type' => 'string',              'context' => $ctxVE],
                'date_created_gmt'       => ['type' => ['string', 'null'], 'format' => 'date-time', 'context' => $ctxVE],
                'date_processed_gmt'     => ['type' => ['string', 'null'], 'format' => 'date-time', 'context' => $ctxVE],
                // edit-only (PII / sensitive)
                'metadata'               => ['type' => ['string', 'null'],   'context' => $ctxEdit],
                'gateway_mode'           => ['type' => 'string',              'context' => $ctxEdit],
                'customer_id'            => ['type' => ['integer', 'null'],  'context' => $ctxEdit],
            ],
        ];
    }

    /**
     * @param object $entity  A Payment instance.
     * @param string $context 'view' | 'edit' | 'embed'
     */
    public function toArray(object $entity, string $context): array
    {
        /** @var Payment $entity */
        $gateway = $this->gateways?->get($entity->getGateway());
        $refunds = $this->gateways?->refunding($entity);

        $isHeld  = $entity->getStatus() === PaymentStatus::Authorized;

        $data = [
            'id'                     => $entity->getId(),
            'booking_id'             => $entity->getModuleBookingId(),
            'status'                 => $entity->getStatus()->value,
            'amount'                 => $entity->getAmount()->getAmount(),
            'currency'               => $entity->getAmount()->getCurrency(),
            'gateway'                => $entity->getGateway(),
            'gateway_transaction_id' => $entity->getGatewayPaymentId(),
            'gateway_url'            => $gateway instanceof DescribesPayment ? $gateway->paymentUrl($entity) : null,
            // MinPin only records the refund: whoever makes it has to return the money.
            'refund_by_hand'         => $refunds === null || ($refunds instanceof DescribesPayment && !$refunds->returnsMoney($entity)),
            // Staff may correct such a payment.
            'recorded_by_hand'       => $entity->getStatus() === PaymentStatus::Completed && OfflinePayments::isOffline($entity),
            // The official receipt, when the gateway has noted its address (Payment::addGatewayNotes()).
            'receipt_url'            => self::receiptUrl($entity),
            // Money held on the card, only while it is held.
            'held_until_gmt'         => $isHeld ? $this->formatGmt($entity->getHeldUntilGmt()) : null,
            'can_settle_hold'        => $this->canSettleHold($entity),
            'hold_waiting'           => HeldPayments::isWaiting($entity),
            'note'                   => $entity->getDescription(),
            'module_type'            => $entity->getModuleType(),
            'date_created_gmt'       => $this->formatGmt($entity->getDateCreatedGmt()),
            'date_processed_gmt'     => $this->formatGmt($entity->getDateProcessedGmt()),
            // edit-only
            'metadata'               => $entity->getMetadata(),
            'gateway_mode'           => $entity->getGatewayMode(),
            'customer_id'            => $entity->getCustomerId(),
        ];

        return $this->stripByContext($data, $context);
    }

    private static function receiptUrl(Payment $payment): ?string
    {
        $url = (string) $payment->getGatewayNote('receipt_url');

        return str_starts_with($url, 'https://') ? $url : null;
    }

    /** Whether staff can take or release the money of this payment from here. */
    public function canSettleHold(Payment $payment): bool
    {
        return $payment->getStatus() === PaymentStatus::Authorized && $this->gateways?->get($payment->getGateway()) instanceof HoldsMoney;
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
