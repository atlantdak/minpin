<?php

declare(strict_types=1);

namespace MinPin\Core\Customers;

use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Core\Contracts\EntityInterface;
use MinPin\Core\Contracts\EventDispatcherInterface;
use MinPin\Core\Contracts\RepositoryInterface;

class CustomerRepository implements RepositoryInterface
{
    private string $table = 'minpin_customers';

    /** @var array<int, Customer> */
    private array $identityMap = [];

    public function __construct(
        private readonly DataStoreInterface $dataStore,
        private readonly EventDispatcherInterface $eventDispatcher,
    ) {
    }

    public function findById(int $id): ?EntityInterface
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

    public function findByEmail(string $email): ?Customer
    {
        $rows = $this->dataStore->query($this->table, ['email' => $email]);

        if (empty($rows)) {
            return null;
        }

        return $this->hydrate($rows[0]);
    }

    public function findByPhone(string $phone): ?Customer
    {
        if ($phone === '') {
            return null;
        }

        $rows = $this->dataStore->query($this->table, ['phone_e164' => $phone]);

        if (empty($rows)) {
            return null;
        }

        return $this->hydrate($rows[0]);
    }

    public function findByUserId(int $userId): ?Customer
    {
        $rows = $this->dataStore->query($this->table, ['wp_user_id' => $userId]);

        if (empty($rows)) {
            return null;
        }

        return $this->hydrate($rows[0]);
    }

    /**
     * Every customer linked to a WordPress account (wp_user_id is not unique). A guest owns
     * nothing: 0 is no WordPress user.
     *
     * @return Customer[]
     */
    public function findAllByUserId(int $userId): array
    {
        return $userId > 0 ? $this->findAll(['wp_user_id' => $userId, 'orderby' => 'id ASC']) : [];
    }

    /**
     * Batch-fetch customers by a list of IDs.
     *
     * Returns a map of customerId => Customer for IDs that exist in the DB.
     * Missing IDs are silently omitted. Order is not guaranteed.
     *
     * Used by BookingCustomerEmbedProvider to implement real _embedded.customer data
     * without N+1 — fetches all requested customers in one query (via findAll id__in).
     *
     * @param int[] $ids
     * @return array<int, Customer>
     */
    public function findByIds(array $ids): array
    {
        if (empty($ids)) {
            return [];
        }

        $rows = $this->dataStore->query($this->table, ['id__in' => array_values($ids)]);
        $result = [];
        foreach ($rows as $row) {
            $customer = $this->hydrate($row);
            if ($customer->getId() !== null) {
                $result[$customer->getId()] = $customer;
            }
        }
        return $result;
    }

    public function findAll(array $criteria = []): array
    {
        $rows = $this->dataStore->query($this->table, $criteria);

        return array_map(fn (array $row): Customer => $this->hydrate($row), $rows);
    }

    public function count(array $criteria = []): int
    {
        return $this->dataStore->count($this->table, $criteria);
    }

    public function save(EntityInterface $entity): void
    {
        /** @var Customer $entity */
        if ($entity->isNew()) {
            $data = $this->toColumnValues($entity->toArray());
            unset($data['id'], $data['created_at'], $data['updated_at']);

            $id = $this->dataStore->insert($this->table, $data);
            $entity->setId($id);

            $event = new \stdClass();
            $event->customer = $entity;
            $this->eventDispatcher->dispatch('customer.created', $event);
        } elseif ($entity->hasChanges()) {
            $this->dataStore->update(
                $this->table,
                $this->toColumnValues($entity->getChangedValues()),
                ['id' => $entity->getId()],
            );

            $event = new \stdClass();
            $event->customer = $entity;
            $this->eventDispatcher->dispatch('customer.updated', $event);
        }

        $entity->markClean();

        if ($entity->getId() !== null) {
            $this->identityMap[$entity->getId()] = $entity;
        }
    }

    public function delete(EntityInterface $entity): void
    {
        /** @var Customer $entity */
        $this->dataStore->delete($this->table, ['id' => $entity->getId()]);

        $event = new \stdClass();
        $event->customer = $entity;
        $this->eventDispatcher->dispatch('customer.deleted', $event);

        if ($entity->getId() !== null) {
            unset($this->identityMap[$entity->getId()]);
        }
    }

    /**
     * Map entity values to the column types of minpin_customers (spec F42, F52).
     *
     * Customer::toArray() and getChangedValues() keep domain values: null for an empty
     * phone or notes, a bool is_erased, an array provenance. The table has
     * `phone varchar NOT NULL`, `notes text NOT NULL`, `is_erased tinyint(1)` and
     * `match_provenance longtext` (JSON). Only keys present in $values are touched;
     * a provenance that is already a string (an update) is written as is.
     *
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private function toColumnValues(array $values): array
    {
        foreach (['phone', 'notes'] as $column) {
            if (array_key_exists($column, $values)) {
                $values[$column] = (string) ($values[$column] ?? '');
            }
        }
        if (array_key_exists('is_erased', $values)) {
            $values['is_erased'] = $values['is_erased'] ? 1 : 0;
        }
        if (array_key_exists('match_provenance', $values) && is_array($values['match_provenance'])) {
            $values['match_provenance'] = wp_json_encode($values['match_provenance']);
        }

        return $values;
    }

    private function hydrate(array $row): Customer
    {
        $customer = Customer::fromRow($row);

        if ($customer->getId() !== null) {
            $this->identityMap[$customer->getId()] = $customer;
        }

        return $customer;
    }
}
