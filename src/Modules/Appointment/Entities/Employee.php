<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Entities;

use MinPin\Core\Entity\AbstractEntity;

class Employee extends AbstractEntity
{
    private ?int $wpUserId = null;
    private string $name = '';
    private ?string $email = null;
    private string $phone = '';
    private string $bio = '';
    private array $contacts = [];
    private array $socialNetworks = [];
    private array $additionalInfo = [];
    private string $color = '#3858e9';
    private bool $isActive = true;
    private int $sortOrder = 0;
    private ?string $createdAt = null;
    private ?string $updatedAt = null;

    // --- §3.5 shape fields ---
    private string $status = 'published';
    private ?string $timezone = null;
    private ?string $avatarUrl = null;
    private ?int $defaultLocationId = null;

    /** @var int[] Populated by repo when loading employee↔service associations; empty by default. */
    private array $serviceIds = [];

    public function getWpUserId(): ?int
    {
        return $this->wpUserId;
    }

    public function setWpUserId(?int $wpUserId): void
    {
        $old = $this->wpUserId;
        $this->trackChange('wp_user_id', $old, $wpUserId);
        $this->wpUserId = $wpUserId;
    }

    public function getWPUser(): ?\WP_User
    {
        if ($this->wpUserId === null) {
            return null;
        }
        if (!function_exists('get_user_by')) {
            return null;
        }
        return get_user_by('id', $this->wpUserId) ?: null;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $old = $this->name;
        $this->trackChange('name', $old, $name);
        $this->name = $name;
    }

    /** Alias for getName() — proxies to the underlying $name property. */
    public function getFullName(): string
    {
        return $this->name;
    }

    /** Alias for setName() — proxies to the underlying $name property. */
    public function setFullName(string $v): void
    {
        $this->setName($v);
    }

    public function getEmail(): string
    {
        if ($this->email !== null && $this->email !== '') {
            return $this->email;
        }
        $wpUser = $this->getWPUser();
        if ($wpUser !== null) {
            return $wpUser->user_email;
        }
        return '';
    }

    public function setEmail(?string $email): void
    {
        $old = $this->email;
        $this->trackChange('email', $old, $email);
        $this->email = $email;
    }

    public function getPhone(): string
    {
        return $this->phone;
    }

    public function setPhone(string $phone): void
    {
        $old = $this->phone;
        $this->trackChange('phone', $old, $phone);
        $this->phone = $phone;
    }

    public function getBio(): string
    {
        return $this->bio;
    }

    public function setBio(string $bio): void
    {
        $old = $this->bio;
        $this->trackChange('bio', $old, $bio);
        $this->bio = $bio;
    }

    public function getContacts(): array
    {
        return $this->contacts;
    }

    public function setContacts(array $contacts): void
    {
        $old = $this->contacts;
        $this->trackChange('contacts', json_encode($old), json_encode($contacts));
        $this->contacts = $contacts;
    }

    public function getSocialNetworks(): array
    {
        return $this->socialNetworks;
    }

    public function setSocialNetworks(array $socialNetworks): void
    {
        $old = $this->socialNetworks;
        $this->trackChange('social_networks', json_encode($old), json_encode($socialNetworks));
        $this->socialNetworks = $socialNetworks;
    }

    public function getAdditionalInfo(): array
    {
        return $this->additionalInfo;
    }

    public function getColor(): string
    {
        return $this->color;
    }

    public function setAdditionalInfo(array $additionalInfo): void
    {
        $old = $this->additionalInfo;
        $this->trackChange('additional_info', json_encode($old), json_encode($additionalInfo));
        $this->additionalInfo = $additionalInfo;
    }

    public function setColor(string $color): void
    {
        $old = $this->color;
        $this->trackChange('color', $old, $color);
        $this->color = $color;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): void
    {
        $old = $this->isActive ? 1 : 0;
        $new = $isActive ? 1 : 0;
        $this->trackChange('is_active', $old, $new);
        $this->isActive = $isActive;
    }

    public function getSortOrder(): int
    {
        return $this->sortOrder;
    }

    public function setSortOrder(int $sortOrder): void
    {
        $old = $this->sortOrder;
        $this->trackChange('sort_order', $old, $sortOrder);
        $this->sortOrder = $sortOrder;
    }

    public function getCreatedAt(): ?string
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?string
    {
        return $this->updatedAt;
    }

    // --- §3.5 getters ---

    public function getStatus(): string { return $this->status; }
    public function getTimezone(): ?string { return $this->timezone; }
    public function getAvatarUrl(): ?string { return $this->avatarUrl; }
    public function getDefaultLocationId(): ?int { return $this->defaultLocationId; }

    /** @return int[] */
    public function getServiceIds(): array { return $this->serviceIds; }

    // --- §3.5 setters ---

    public function setStatus(string $v): void
    {
        $this->trackChange('status', $this->status, $v);
        $this->status = $v;
    }

    public function setTimezone(?string $v): void
    {
        $this->trackChange('timezone', $this->timezone, $v);
        $this->timezone = $v;
    }

    public function setAvatarUrl(?string $v): void
    {
        $this->trackChange('avatar_url', $this->avatarUrl, $v);
        $this->avatarUrl = $v;
    }

    public function setDefaultLocationId(?int $v): void
    {
        $this->trackChange('default_location_id', $this->defaultLocationId, $v);
        $this->defaultLocationId = $v;
    }

    public function setServiceIds(array $ids): void
    {
        $this->serviceIds = array_values(array_map('intval', $ids));
    }

    // --- GMT / Local timestamp helpers ---

    public function getDateCreatedGmt(): ?string
    {
        return $this->formatGmt($this->createdAt);
    }

    public function getDateModifiedGmt(): ?string
    {
        return $this->formatGmt($this->updatedAt);
    }

    public function getDateCreatedLocal(): ?string
    {
        return $this->formatLocal($this->createdAt);
    }

    private function formatGmt(?string $mysqlDatetime): ?string
    {
        if ($mysqlDatetime === null || $mysqlDatetime === '') {
            return null;
        }
        try {
            return (new \DateTimeImmutable($mysqlDatetime, new \DateTimeZone('UTC')))
                ->format(\DateTimeInterface::RFC3339);
        } catch (\Throwable) {
            return null;
        }
    }

    private function formatLocal(?string $mysqlDatetime): ?string
    {
        if ($mysqlDatetime === null || $mysqlDatetime === '') {
            return null;
        }
        $tzName = function_exists('wp_timezone_string') ? wp_timezone_string() : '+00:00';
        try {
            $tz = new \DateTimeZone($tzName);
            return (new \DateTimeImmutable($mysqlDatetime, $tz))->format(\DateTimeInterface::RFC3339);
        } catch (\Throwable) {
            return null;
        }
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'wp_user_id' => $this->wpUserId,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'bio' => $this->bio,
            'contacts' => !empty($this->contacts) ? json_encode($this->contacts) : null,
            'social_networks' => !empty($this->socialNetworks) ? json_encode($this->socialNetworks) : null,
            'additional_info' => !empty($this->additionalInfo) ? json_encode($this->additionalInfo) : null,
            'color' => $this->color,
            'status' => $this->status,
            'timezone' => $this->timezone,
            'avatar_url' => $this->avatarUrl,
            'default_location_id' => $this->defaultLocationId,
            'is_active' => $this->isActive ? 1 : 0,
            'sort_order' => $this->sortOrder,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
        ];
    }

    public static function fromRow(array $row): self
    {
        $entity = new self(isset($row['id']) ? (int) $row['id'] : null);
        $entity->wpUserId = isset($row['wp_user_id']) ? (int) $row['wp_user_id'] : null;
        $entity->name = (string) ($row['name'] ?? '');
        $entity->email = $row['email'] ?? null;
        $entity->phone = (string) ($row['phone'] ?? '');
        $entity->bio = (string) ($row['bio'] ?? '');
        $entity->contacts = self::decodeJson($row['contacts'] ?? null);
        $entity->socialNetworks = self::decodeJson($row['social_networks'] ?? null);
        $entity->additionalInfo = self::decodeJson($row['additional_info'] ?? null);
        $entity->color = (string) ($row['color'] ?? '#3858e9');
        $entity->isActive = (bool) ($row['is_active'] ?? true);
        $entity->sortOrder = (int) ($row['sort_order'] ?? 0);
        $entity->createdAt = $row['created_at'] ?? null;
        $entity->updatedAt = $row['updated_at'] ?? null;
        // §3.5 new columns
        $entity->status = (string) ($row['status'] ?? 'published');
        $entity->timezone = ($row['timezone'] ?? null) ?: null;
        $entity->avatarUrl = ($row['avatar_url'] ?? null) ?: null;
        $entity->defaultLocationId = isset($row['default_location_id']) && $row['default_location_id'] !== null
            ? (int) $row['default_location_id']
            : null;
        $entity->markClean();

        return $entity;
    }

    private static function decodeJson(?string $json): array
    {
        if ($json === null || $json === '') {
            return [];
        }
        $decoded = json_decode($json, true);
        return is_array($decoded) ? $decoded : [];
    }
}
