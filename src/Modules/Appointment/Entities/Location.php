<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Entities;

use MinPin\Core\Entity\AbstractEntity;

class Location extends AbstractEntity
{
    private string $name = '';
    private string $info = '';
    private string $color = '#3858e9';
    private string $status = 'published';
    private ?string $timezone = null;
    private ?string $address = null;
    private ?string $city = null;
    private ?string $country = null;
    private ?string $postcode = null;
    private ?string $phone = null;
    private ?string $email = null;
    private ?float $lat = null;
    private ?float $lng = null;
    private bool $isActive = true;
    private int $sortOrder = 0;
    private ?string $createdAt = null;
    private ?string $updatedAt = null;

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

    public function getInfo(): string
    {
        return $this->info;
    }

    public function setInfo(string $info): void
    {
        $old = $this->info;
        $this->trackChange('info', $old, $info);
        $this->info = $info;
    }

    public function getColor(): string
    {
        return $this->color;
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

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): void
    {
        $old = $this->status;
        $this->trackChange('status', $old, $status);
        $this->status = $status;
    }

    public function getTimezone(): ?string
    {
        return $this->timezone;
    }

    public function setTimezone(?string $timezone): void
    {
        $old = $this->timezone;
        $this->trackChange('timezone', $old, $timezone);
        $this->timezone = $timezone;
    }

    public function getAddress(): ?string
    {
        return $this->address;
    }

    public function setAddress(?string $address): void
    {
        $old = $this->address;
        $this->trackChange('address', $old, $address);
        $this->address = $address;
    }

    public function getCity(): ?string
    {
        return $this->city;
    }

    public function setCity(?string $city): void
    {
        $old = $this->city;
        $this->trackChange('city', $old, $city);
        $this->city = $city;
    }

    public function getCountry(): ?string
    {
        return $this->country;
    }

    public function setCountry(?string $country): void
    {
        $old = $this->country;
        $this->trackChange('country', $old, $country);
        $this->country = $country;
    }

    public function getPostcode(): ?string
    {
        return $this->postcode;
    }

    public function setPostcode(?string $postcode): void
    {
        $old = $this->postcode;
        $this->trackChange('postcode', $old, $postcode);
        $this->postcode = $postcode;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function setPhone(?string $phone): void
    {
        $old = $this->phone;
        $this->trackChange('phone', $old, $phone);
        $this->phone = $phone;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): void
    {
        $old = $this->email;
        $this->trackChange('email', $old, $email);
        $this->email = $email;
    }

    public function getLat(): ?float
    {
        return $this->lat;
    }

    public function setLat(?float $lat): void
    {
        $old = $this->lat;
        $this->trackChange('lat', $old, $lat);
        $this->lat = $lat;
    }

    public function getLng(): ?float
    {
        return $this->lng;
    }

    public function setLng(?float $lng): void
    {
        $old = $this->lng;
        $this->trackChange('lng', $old, $lng);
        $this->lng = $lng;
    }

    public function getCreatedAt(): ?string
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?string
    {
        return $this->updatedAt;
    }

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
            return (new \DateTimeImmutable($mysqlDatetime, new \DateTimeZone('UTC')))->format(\DateTimeInterface::RFC3339);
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
            'name' => $this->name,
            'info' => $this->info,
            'color' => $this->color,
            'status' => $this->status,
            'timezone' => $this->timezone,
            'address' => $this->address,
            'city' => $this->city,
            'country' => $this->country,
            'postcode' => $this->postcode,
            'phone' => $this->phone,
            'email' => $this->email,
            'lat' => $this->lat,
            'lng' => $this->lng,
            'is_active' => $this->isActive ? 1 : 0,
            'sort_order' => $this->sortOrder,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
        ];
    }

    public static function fromRow(array $row): self
    {
        $entity = new self(isset($row['id']) ? (int) $row['id'] : null);
        $entity->name = (string) ($row['name'] ?? '');
        $entity->info = (string) ($row['info'] ?? '');
        $entity->color = (string) ($row['color'] ?? '#3858e9');
        $entity->status = (string) ($row['status'] ?? 'published');
        $entity->timezone = ($row['timezone'] ?? null) ?: null;
        $entity->address = ($row['address'] ?? null) ?: null;
        $entity->city = ($row['city'] ?? null) ?: null;
        $entity->country = ($row['country'] ?? null) ?: null;
        $entity->postcode = ($row['postcode'] ?? null) ?: null;
        $entity->phone = ($row['phone'] ?? null) ?: null;
        $entity->email = ($row['email'] ?? null) ?: null;
        $entity->lat = isset($row['lat']) && $row['lat'] !== null ? (float) $row['lat'] : null;
        $entity->lng = isset($row['lng']) && $row['lng'] !== null ? (float) $row['lng'] : null;
        $entity->isActive = (bool) ($row['is_active'] ?? true);
        $entity->sortOrder = (int) ($row['sort_order'] ?? 0);
        $entity->createdAt = $row['created_at'] ?? null;
        $entity->updatedAt = $row['updated_at'] ?? null;
        $entity->markClean();

        return $entity;
    }
}
