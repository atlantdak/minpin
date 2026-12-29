<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Repositories;

use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Core\Contracts\EntityInterface;
use MinPin\Core\Contracts\RepositoryInterface;
use MinPin\Modules\Appointment\Entities\FormPreset;
use MinPin\WordPress\Repository\CollectionCriteria;

class FormPresetRepository implements RepositoryInterface
{
    private string $table = 'minpin_form_presets';

    public function __construct(
        private readonly DataStoreInterface $dataStore,
    ) {
    }

    public function findById(int $id): ?EntityInterface
    {
        $row = $this->dataStore->get($this->table, $id);
        if ($row === null) {
            return null;
        }

        return FormPreset::fromRow($row);
    }

    public function findBySlug(string $slug): ?FormPreset
    {
        $rows = $this->dataStore->query($this->table, ['slug' => $slug, 'limit' => 1]);
        if (empty($rows)) {
            return null;
        }

        return FormPreset::fromRow($rows[0]);
    }

    public function findDefault(): ?FormPreset
    {
        $id = (int) get_option('minpin_default_form_preset_id', 0);
        if ($id <= 0) {
            return null;
        }

        return $this->findById($id);
    }

    public function findAll(array $criteria = []): array
    {
        $criteria = CollectionCriteria::normalize($criteria);
        $rows = $this->dataStore->query($this->table, $criteria);
        return array_map(fn (array $row): FormPreset => FormPreset::fromRow($row), $rows);
    }

    public function count(array $criteria = []): int
    {
        $criteria = CollectionCriteria::normalize($criteria);
        unset($criteria['limit'], $criteria['offset'], $criteria['orderby']);
        return $this->dataStore->count($this->table, $criteria);
    }

    public function save(EntityInterface $entity): void
    {
        /** @var FormPreset $entity */
        if ($entity->isNew()) {
            $data = $entity->toArray();
            unset($data['id'], $data['created_at'], $data['updated_at']);

            $id = $this->dataStore->insert($this->table, $data);
            $entity->setId($id);
        } elseif ($entity->hasChanges()) {
            $this->dataStore->update(
                $this->table,
                $entity->getChangedValues(),
                ['id' => $entity->getId()],
            );
        }

        $entity->markClean();
    }

    public function delete(EntityInterface $entity): void
    {
        $this->dataStore->delete($this->table, ['id' => $entity->getId()]);
    }

    public function seedDefaults(): void
    {
        if ($this->count() > 0) {
            return;
        }

        $defaults = \MinPin\Modules\Appointment\FormLayout\FormLayoutDefaults::fourStep();
        $entity = new FormPreset();
        $entity->setSlug('default');
        $entity->setTitle('Default');
        $entity->setConfig($defaults);
        $this->save($entity);

        update_option('minpin_default_form_preset_id', $entity->getId());
    }
}
