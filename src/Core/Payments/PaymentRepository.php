<?php

declare(strict_types=1);

namespace MinPin\Core\Payments;

use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Core\Contracts\EntityInterface;
use MinPin\Core\Contracts\EventDispatcherInterface;
use MinPin\Core\Contracts\RepositoryInterface;
use MinPin\WordPress\Repository\CollectionCriteria;

class PaymentRepository implements RepositoryInterface
{
    private string $table = 'minpin_payments';
    private string $eventsTable = 'minpin_payment_events';

    /** @var array<int, Payment> */
    private array $identityMap = [];

    public function __construct(
        private readonly DataStoreInterface $dataStore,
        private readonly EventDispatcherInterface $eventDispatcher,
    ) {
    }

    public function findById(int $id): ?Payment
    {
        if (isset($this->identityMap[$id])) {
            return $this->identityMap[$id];
        }

        $row = $this->dataStore->get($this->table, $id);

        if ($row === null) {
            return null;
        }

        return $this->hydrate($row);
    }

    /** Past what this request has read before: another one may have changed the payment since. */
    public function findByIdFresh(int $id): ?Payment
    {
        unset($this->identityMap[$id]);

        return $this->findById($id);
    }

    public function findAll(array $criteria = []): array
    {
        $criteria = CollectionCriteria::normalize($criteria);
        $rows = $this->dataStore->query($this->table, $criteria);

        return array_map(fn (array $row): Payment => $this->hydrate($row), $rows);
    }

    public function count(array $criteria = []): int
    {
        $criteria = CollectionCriteria::normalize($criteria);
        unset($criteria['limit'], $criteria['offset'], $criteria['orderby']);
        return $this->dataStore->count($this->table, $criteria);
    }

    public function save(EntityInterface $entity): void
    {
        /** @var Payment $entity */
        if ($entity->isNew()) {
            if ($entity->getDateCreatedGmt() === null) {
                $entity->setDateCreatedGmt(gmdate('Y-m-d H:i:s'));
            }
            $data = $entity->toArray();
            unset($data['id'], $data['created_at'], $data['updated_at']);

            $id = $this->dataStore->insert($this->table, $data);
            $entity->setId($id);

            $event = new \stdClass();
            $event->payment = $entity;
            $this->eventDispatcher->dispatch('payment.created', $event);
        } elseif ($entity->hasChanges()) {
            $this->dataStore->update(
                $this->table,
                array_intersect_key($entity->toArray(), $entity->getChangedValues()),
                ['id' => $entity->getId()],
            );

            $event = new \stdClass();
            $event->payment = $entity;
            $this->eventDispatcher->dispatch('payment.updated', $event);
        }

        $entity->markClean();

        if ($entity->getId() !== null) {
            $this->identityMap[$entity->getId()] = $entity;
        }
    }

    public function delete(EntityInterface $entity): void
    {
        /** @var Payment $entity */
        $this->dataStore->delete($this->table, ['id' => $entity->getId()]);

        $event = new \stdClass();
        $event->payment = $entity;
        $this->eventDispatcher->dispatch('payment.deleted', $event);

        if ($entity->getId() !== null) {
            unset($this->identityMap[$entity->getId()]);
        }
    }

    /**
     * @return Payment[]
     */
    public function findByModuleBooking(string $moduleType, int $bookingId): array
    {
        $rows = $this->dataStore->query($this->table, [
            'module_type' => $moduleType,
            'module_booking_id' => $bookingId,
        ]);

        return array_map(fn (array $row): Payment => $this->hydrate($row), $rows);
    }

    /**
     * Locks every payment of a booking in ascending id order and returns their latest committed
     * state. The booking row must be locked first: that is what keeps a
     * new payment from appearing meanwhile, so the ids can be read without a lock. Rows are then
     * locked by primary key only — a locking scan of the module index would also lock the gap
     * next to a booking without payments and deadlock unrelated bookings.
     *
     * @return array<int, Payment> keyed by payment id
     */
    public function lockByBooking(string $moduleType, int $bookingId): array
    {
        $table = $this->dataStore->tableName($this->table);
        $ids   = array_map(
            static fn (array $row): int => (int) $row['id'],
            $this->dataStore->rawQueryOrFail(
                "SELECT id FROM `{$table}` WHERE module_type = %s AND module_booking_id = %d",
                [$moduleType, $bookingId],
            ),
        );
        if ($ids === []) {
            return [];
        }

        $marks    = implode(', ', array_fill(0, count($ids), '%d'));
        $payments = [];
        foreach ($this->dataStore->rawQueryOrFail(
            "SELECT * FROM `{$table}` WHERE id IN ({$marks}) ORDER BY id ASC FOR UPDATE",
            $ids,
        ) as $row) {
            $payments[(int) $row['id']] = $this->hydrate($row);
        }

        return $payments;
    }

    /** The payment a gateway knows by its own id; null when it is not ours. */
    public function findByGatewayPaymentId(string $gateway, string $gatewayPaymentId): ?Payment
    {
        if ($gatewayPaymentId === '') {
            return null;
        }
        $rows = $this->dataStore->query($this->table, [
            'gateway'            => $gateway,
            'gateway_payment_id' => $gatewayPaymentId,
        ]);

        return $rows === [] ? null : $this->hydrate($rows[0]);
    }

    /**
     * Batch-fetch payments for multiple bookings in a single SQL query.
     *
     * Returns a map keyed by booking_id. This avoids N+1 queries in
     * PaymentAggregationService::aggregateMany().
     *
     * @param string $moduleType   e.g. 'appointment'
     * @param int[]  $bookingIds
     * @return array<int, Payment[]>  Keyed by booking_id
     */
    public function findByModuleBookingIds(string $moduleType, array $bookingIds): array
    {
        if (empty($bookingIds)) {
            return [];
        }

        $table = $this->dataStore->tableName($this->table);
        $placeholders = implode(', ', array_fill(0, count($bookingIds), '%d'));

        $sql = "SELECT * FROM `{$table}` WHERE module_type = %s AND module_booking_id IN ({$placeholders})";
        $args = array_merge([$moduleType], $bookingIds);

        $rows = $this->dataStore->rawQuery($sql, $args);

        $grouped = [];
        foreach ($rows as $row) {
            $payment = $this->hydrate($row);
            $bookingId = (int) $row['module_booking_id'];
            $grouped[$bookingId][] = $payment;
        }

        return $grouped;
    }

    public function addEvent(PaymentEvent $event): void
    {
        $data = $event->toArray();
        unset($data['id'], $data['created_at']);

        $id = $this->dataStore->insert($this->eventsTable, $data);
        $event->setId($id);
        $event->markClean();
    }

    /**
     * @return PaymentEvent[]
     */
    public function getEvents(int $paymentId): array
    {
        $rows = $this->dataStore->query($this->eventsTable, ['payment_id' => $paymentId]);

        return array_map(
            fn (array $row): PaymentEvent => PaymentEvent::fromRow($row),
            $rows,
        );
    }

    private function hydrate(array $row): Payment
    {
        $payment = Payment::fromRow($row);

        if ($payment->getId() !== null) {
            $this->identityMap[$payment->getId()] = $payment;
        }

        return $payment;
    }
}
