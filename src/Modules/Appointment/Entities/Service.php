<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Entities;

use MinPin\Core\Entity\AbstractEntity;
use MinPin\Core\ValueObjects\Money;
use MinPin\Modules\Appointment\Enums\DepositType;
use MinPin\Modules\Appointment\SettingsAdapter;

class Service extends AbstractEntity
{
    private string $title = '';
    private string $description = '';
    private ?string $imageUrl = null;
    private Money $price;
    private int $duration = 60;
    private int $bufferTimeBefore = 0;
    private int $bufferTimeAfter = 0;
    private int $minCapacity = 1;
    private int $maxCapacity = 1;
    private bool $multiplyPrice = true;
    private string $color = '';
    private DepositType $depositType = DepositType::Disabled;
    private Money $depositAmount;
    private int $customTimeStep = 0;
    private ?int $timeBeforeBooking = null;
    private ?int $maxAdvanceBooking = null;
    private bool $isGroupService = false;
    private string $quantityLabel = '';
    private string $notificationNotice1 = '';
    private string $notificationNotice2 = '';
    private int $sortOrder = 0;
    private bool $isActive = true;
    private ?string $createdAt = null;
    private ?string $updatedAt = null;

    /** @var array<int, array{employee_id: int, price_override: ?string, duration_override: ?int, min_capacity_override: ?int, max_capacity_override: ?int}> */
    private array $variations = [];

    private string $currency = 'USD';

    // --- §3.4 shape fields ---
    private string $status = 'published';
    private string $type = 'on_premise';
    private ?string $defaultTimezone = null;
    private ?int $defaultEmployeeId = null;
    private ?int $defaultLocationId = null;
    private ?int $categoryId = null;
    private ?Money $costBasis = null;

    /**
     * Stub: no M2M join table for services↔locations exists in 5b-3a.
     * Always returns [] until a later phase adds the join table.
     * Setter is provided so future repository code can populate the list.
     */
    private array $locationIds = [];

    public function __construct(?int $id = null)
    {
        parent::__construct($id);
        $this->price = Money::zero();
        $this->depositAmount = Money::zero();
    }

    // --- Getters ---

    public function getTitle(): string { return $this->title; }
    public function getDescription(): string { return $this->description; }
    public function getImageUrl(): ?string { return $this->imageUrl; }
    public function getPrice(): Money { return $this->price; }
    public function getDuration(): int { return $this->duration; }
    public function getBufferTimeBefore(): int { return $this->bufferTimeBefore; }
    public function getBufferTimeAfter(): int { return $this->bufferTimeAfter; }
    public function getMinCapacity(): int { return $this->minCapacity; }
    public function getMaxCapacity(): int { return $this->maxCapacity; }
    public function isMultiplyPrice(): bool { return $this->multiplyPrice; }
    public function getColor(): string { return $this->color; }
    public function getDepositType(): DepositType { return $this->depositType; }
    public function getDepositAmount(): Money { return $this->depositAmount; }
    public function getCustomTimeStep(): int { return $this->customTimeStep; }
    public function getTimeBeforeBooking(): ?int { return $this->timeBeforeBooking; }
    public function getMaxAdvanceBooking(): ?int { return $this->maxAdvanceBooking; }
    public function isGroupService(): bool { return $this->isGroupService; }
    public function getQuantityLabel(): string { return $this->quantityLabel; }
    public function getNotificationNotice1(): string { return $this->notificationNotice1; }
    public function getNotificationNotice2(): string { return $this->notificationNotice2; }
    public function getSortOrder(): int { return $this->sortOrder; }
    public function isActive(): bool { return $this->isActive; }
    public function getCreatedAt(): ?string { return $this->createdAt; }
    public function getUpdatedAt(): ?string { return $this->updatedAt; }

    // --- §3.4 getters ---
    public function getStatus(): string { return $this->status; }
    public function getType(): string { return $this->type; }
    public function getDefaultTimezone(): ?string { return $this->defaultTimezone; }
    public function getDefaultEmployeeId(): ?int { return $this->defaultEmployeeId; }
    public function getDefaultLocationId(): ?int { return $this->defaultLocationId; }
    public function getCategoryId(): ?int { return $this->categoryId; }
    public function getCostBasis(): ?Money { return $this->costBasis; }

    /** @return int[] */
    public function getLocationIds(): array { return $this->locationIds; }

    // --- Setters ---

    public function setTitle(string $v): void { $this->trackChange('title', $this->title, $v); $this->title = $v; }
    public function setDescription(string $v): void { $this->trackChange('description', $this->description, $v); $this->description = $v; }
    public function setImageUrl(?string $v): void { $this->trackChange('image_url', $this->imageUrl, $v); $this->imageUrl = $v; }
    public function setPrice(Money $v): void { $this->trackChange('price', $this->price->getAmount(), $v->getAmount()); $this->price = $v; }
    public function setDuration(int $v): void { $this->trackChange('duration', $this->duration, $v); $this->duration = $v; }
    public function setBufferTimeBefore(int $v): void { $this->trackChange('buffer_time_before', $this->bufferTimeBefore, $v); $this->bufferTimeBefore = $v; }
    public function setBufferTimeAfter(int $v): void { $this->trackChange('buffer_time_after', $this->bufferTimeAfter, $v); $this->bufferTimeAfter = $v; }
    public function setMinCapacity(int $v): void { $this->trackChange('min_capacity', $this->minCapacity, $v); $this->minCapacity = $v; }
    public function setMaxCapacity(int $v): void { $this->trackChange('max_capacity', $this->maxCapacity, $v); $this->maxCapacity = $v; }
    public function setMultiplyPrice(bool $v): void { $this->trackChange('multiply_price', $this->multiplyPrice ? 1 : 0, $v ? 1 : 0); $this->multiplyPrice = $v; }
    public function setColor(string $v): void { $this->trackChange('color', $this->color, $v); $this->color = $v; }
    public function setDepositType(DepositType $v): void { $this->trackChange('deposit_type', $this->depositType->value, $v->value); $this->depositType = $v; }
    public function setDepositAmount(Money $v): void { $this->trackChange('deposit_amount', $this->depositAmount->getAmount(), $v->getAmount()); $this->depositAmount = $v; }
    public function setCustomTimeStep(int $v): void { $this->trackChange('custom_time_step', $this->customTimeStep, $v); $this->customTimeStep = $v; }
    public function setTimeBeforeBooking(?int $v): void { $this->trackChange('time_before_booking', $this->timeBeforeBooking, $v); $this->timeBeforeBooking = $v; }
    public function setMaxAdvanceBooking(?int $v): void { $this->trackChange('max_advance_booking', $this->maxAdvanceBooking, $v); $this->maxAdvanceBooking = $v; }
    public function setIsGroupService(bool $v): void { $this->trackChange('is_group_service', $this->isGroupService ? 1 : 0, $v ? 1 : 0); $this->isGroupService = $v; }
    public function setQuantityLabel(string $v): void { $this->trackChange('quantity_label', $this->quantityLabel, $v); $this->quantityLabel = $v; }
    public function setNotificationNotice1(string $v): void { $this->trackChange('notification_notice_1', $this->notificationNotice1, $v); $this->notificationNotice1 = $v; }
    public function setNotificationNotice2(string $v): void { $this->trackChange('notification_notice_2', $this->notificationNotice2, $v); $this->notificationNotice2 = $v; }
    public function setSortOrder(int $v): void { $this->trackChange('sort_order', $this->sortOrder, $v); $this->sortOrder = $v; }
    public function setIsActive(bool $v): void { $this->trackChange('is_active', $this->isActive ? 1 : 0, $v ? 1 : 0); $this->isActive = $v; }

    // --- §3.4 setters ---
    public function setStatus(string $v): void { $this->trackChange('status', $this->status, $v); $this->status = $v; }
    public function setType(string $v): void { $this->trackChange('type', $this->type, $v); $this->type = $v; }
    public function setDefaultTimezone(?string $v): void { $this->trackChange('default_timezone', $this->defaultTimezone, $v); $this->defaultTimezone = $v; }
    public function setDefaultEmployeeId(?int $v): void { $this->trackChange('default_employee_id', $this->defaultEmployeeId, $v); $this->defaultEmployeeId = $v; }
    public function setDefaultLocationId(?int $v): void { $this->trackChange('default_location_id', $this->defaultLocationId, $v); $this->defaultLocationId = $v; }
    public function setCategoryId(?int $v): void { $this->trackChange('category_id', $this->categoryId, $v); $this->categoryId = $v; }
    public function setCostBasis(?Money $v): void { $this->trackChange('cost_basis', $this->costBasis?->getAmount(), $v?->getAmount()); $this->costBasis = $v; }

    public function setLocationIds(array $ids): void
    {
        $this->locationIds = array_values(array_map('intval', $ids));
    }

    // --- Variations (eagerly loaded by repository) ---

    public function setVariations(array $variations): void
    {
        $this->variations = $variations;
    }

    public function getVariations(): array
    {
        return $this->variations;
    }

    /** @return int[] */
    public function getEmployeeIds(): array
    {
        return array_map(fn (array $v): int => (int) $v['employee_id'], $this->variations);
    }

    public function hasVariationForEmployee(int $employeeId): bool
    {
        foreach ($this->variations as $v) {
            if ((int) $v['employee_id'] === $employeeId) {
                return true;
            }
        }
        return false;
    }

    private function getVariationForEmployee(int $employeeId): ?array
    {
        foreach ($this->variations as $v) {
            if ((int) $v['employee_id'] === $employeeId) {
                return $v;
            }
        }
        return null;
    }

    public function getEffectivePrice(int $employeeId, int $capacity): Money
    {
        $variation = $this->getVariationForEmployee($employeeId);
        $basePrice = ($variation !== null && $variation['price_override'] !== null)
            ? Money::from($variation['price_override'], $this->currency)
            : $this->price;

        if ($this->multiplyPrice && $capacity > 1) {
            return $basePrice->multiply((string) $capacity);
        }

        return $basePrice;
    }

    public function getEffectiveDuration(int $employeeId): int
    {
        $variation = $this->getVariationForEmployee($employeeId);
        if ($variation !== null && $variation['duration_override'] !== null) {
            return (int) $variation['duration_override'];
        }
        return $this->duration;
    }

    /** People in one visit; a service that is not for groups keeps the numbers it had, but takes one. */
    public function getEffectiveMinCapacity(int $employeeId): int
    {
        if (!$this->isGroupService) {
            return 1;
        }
        $variation = $this->getVariationForEmployee($employeeId);
        if ($variation !== null && $variation['min_capacity_override'] !== null) {
            return (int) $variation['min_capacity_override'];
        }
        return $this->minCapacity;
    }

    public function getEffectiveMaxCapacity(int $employeeId): int
    {
        if (!$this->isGroupService) {
            return 1;
        }
        $variation = $this->getVariationForEmployee($employeeId);
        if ($variation !== null && $variation['max_capacity_override'] !== null) {
            return (int) $variation['max_capacity_override'];
        }
        return $this->maxCapacity;
    }

    // Amendment E: getEffectiveTimeStep
    public function getEffectiveTimeStep(SettingsAdapter $settings): int
    {
        return $this->customTimeStep > 0 ? $this->customTimeStep : $settings->getTimeStep();
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'image_url' => $this->imageUrl,
            'type' => $this->type,
            'status' => $this->status,
            'default_timezone' => $this->defaultTimezone,
            'price' => $this->price->getAmount(),
            'cost_basis' => $this->costBasis?->getAmount(),
            'default_employee_id' => $this->defaultEmployeeId,
            'default_location_id' => $this->defaultLocationId,
            'duration' => $this->duration,
            'buffer_time_before' => $this->bufferTimeBefore,
            'buffer_time_after' => $this->bufferTimeAfter,
            'min_capacity' => $this->minCapacity,
            'max_capacity' => $this->maxCapacity,
            'multiply_price' => $this->multiplyPrice ? 1 : 0,
            'color' => $this->color,
            'deposit_type' => $this->depositType->value,
            'deposit_amount' => $this->depositAmount->getAmount(),
            'custom_time_step' => $this->customTimeStep,
            'time_before_booking' => $this->timeBeforeBooking,
            'max_advance_booking' => $this->maxAdvanceBooking,
            'is_group_service' => $this->isGroupService ? 1 : 0,
            'quantity_label' => $this->quantityLabel,
            'notification_notice_1' => $this->notificationNotice1,
            'notification_notice_2' => $this->notificationNotice2,
            'category_id' => $this->categoryId,
            'sort_order' => $this->sortOrder,
            'is_active' => $this->isActive ? 1 : 0,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
        ];
    }

    // Amendment B: currency parameter
    public static function fromRow(array $row, string $currency = 'USD'): self
    {
        $entity = new self(isset($row['id']) ? (int) $row['id'] : null);
        $entity->title = (string) ($row['title'] ?? '');
        $entity->description = (string) ($row['description'] ?? '');
        $entity->imageUrl = ($row['image_url'] ?? null) ?: null;
        $entity->price = Money::from((string) ($row['price'] ?? '0'), $currency);
        $entity->duration = (int) ($row['duration'] ?? 60);
        $entity->bufferTimeBefore = (int) ($row['buffer_time_before'] ?? 0);
        $entity->bufferTimeAfter = (int) ($row['buffer_time_after'] ?? 0);
        $entity->minCapacity = (int) ($row['min_capacity'] ?? 1);
        $entity->maxCapacity = (int) ($row['max_capacity'] ?? 1);
        $entity->multiplyPrice = (bool) ($row['multiply_price'] ?? true);
        $entity->color = (string) ($row['color'] ?? '');
        $entity->depositType = DepositType::tryFrom((string) ($row['deposit_type'] ?? 'disabled')) ?? DepositType::Disabled;
        $entity->depositAmount = Money::from((string) ($row['deposit_amount'] ?? '0'), $currency);
        $entity->customTimeStep = (int) ($row['custom_time_step'] ?? 0);
        $entity->timeBeforeBooking = isset($row['time_before_booking']) ? (int) $row['time_before_booking'] : null;
        $entity->maxAdvanceBooking = isset($row['max_advance_booking']) ? (int) $row['max_advance_booking'] : null;
        $entity->isGroupService = (bool) ($row['is_group_service'] ?? false);
        $entity->quantityLabel = (string) ($row['quantity_label'] ?? '');
        $entity->notificationNotice1 = (string) ($row['notification_notice_1'] ?? '');
        $entity->notificationNotice2 = (string) ($row['notification_notice_2'] ?? '');
        $entity->sortOrder = (int) ($row['sort_order'] ?? 0);
        $entity->isActive = (bool) ($row['is_active'] ?? true);
        $entity->createdAt = $row['created_at'] ?? null;
        $entity->updatedAt = $row['updated_at'] ?? null;
        $entity->currency = $currency;
        // §3.4 new columns
        $entity->status = (string) ($row['status'] ?? 'published');
        $entity->type = (string) ($row['type'] ?? 'on_premise');
        $entity->defaultTimezone = ($row['default_timezone'] ?? null) ?: null;
        $entity->defaultEmployeeId = isset($row['default_employee_id']) && $row['default_employee_id'] !== null
            ? (int) $row['default_employee_id']
            : null;
        $entity->defaultLocationId = isset($row['default_location_id']) && $row['default_location_id'] !== null
            ? (int) $row['default_location_id']
            : null;
        $entity->categoryId = isset($row['category_id']) ? (int) $row['category_id'] : null;
        $entity->costBasis = isset($row['cost_basis']) && $row['cost_basis'] !== null
            ? Money::from((string) $row['cost_basis'], $currency)
            : null;
        $entity->markClean();

        return $entity;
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

    public function setCurrency(string $currency): void
    {
        $this->currency = $currency;
        $this->price = Money::from($this->price->getAmount(), $currency);
        $this->depositAmount = Money::from($this->depositAmount->getAmount(), $currency);
    }
}
