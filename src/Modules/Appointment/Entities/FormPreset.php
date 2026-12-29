<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Entities;

use MinPin\Core\Entity\AbstractEntity;

class FormPreset extends AbstractEntity
{
    private string $slug = '';
    private string $title = '';
    private array $config = [];
    private ?string $createdAt = null;
    private ?string $updatedAt = null;

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function setSlug(string $slug): void
    {
        $this->trackChange('slug', $this->slug, $slug);
        $this->slug = $slug;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): void
    {
        $this->trackChange('title', $this->title, $title);
        $this->title = $title;
    }

    public function getConfig(): array
    {
        return $this->config;
    }

    public function setConfig(array $config): void
    {
        $old = json_encode($this->config, JSON_THROW_ON_ERROR);
        $new = json_encode($config, JSON_THROW_ON_ERROR);
        $this->trackChange('config', $old, $new);
        $this->config = $config;
    }

    public function getCreatedAt(): ?string
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?string
    {
        return $this->updatedAt;
    }

    public function toArray(): array
    {
        return [
            'id'         => $this->id,
            'slug'       => $this->slug,
            'title'      => $this->title,
            'config'     => json_encode($this->config, JSON_THROW_ON_ERROR),
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
        ];
    }

    public static function fromRow(array $row): self
    {
        $entity = new self(isset($row['id']) ? (int) $row['id'] : null);
        $entity->slug      = (string) ($row['slug'] ?? '');
        $entity->title     = (string) ($row['title'] ?? '');
        $entity->config    = json_decode($row['config'] ?? '[]', true) ?? [];
        $entity->createdAt = $row['created_at'] ?? null;
        $entity->updatedAt = $row['updated_at'] ?? null;
        $entity->markClean();

        return $entity;
    }
}
