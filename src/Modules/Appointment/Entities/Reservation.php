<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Entities;

use MinPin\Core\Entity\AbstractEntity;
use MinPin\Core\ValueObjects\DateTimeUtc;
use MinPin\Core\ValueObjects\Money;

class Reservation extends AbstractEntity
{
    private string $uid = '';
    private int $bookingId = 0;
    private int $serviceId = 0;
    private int $employeeId = 0;
    private ?int $locationId = null;
    private string $timezone = 'UTC';
    private DateTimeUtc $start;
    private DateTimeUtc $end;
    private DateTimeUtc $bufferStart;
    private DateTimeUtc $bufferEnd;
    private int $capacity = 1;
    private Money $price;
    private Money $discount;
    private Money $totalPrice;
    private Money $depositAmount;
    private array $sentNotificationIds = [];
    private ?string $createdAt = null;
    private ?string $updatedAt = null;

    // M2 new-shape fields
    private ?string $startGmt = null;
    private ?string $endGmt = null;
    private string $timezoneSource = 'service';

    public function __construct(?int $id = null)
    {
        parent::__construct($id);
        $this->price = Money::zero();
        $this->discount = Money::zero();
        $this->totalPrice = Money::zero();
        $this->depositAmount = Money::zero();
        $now = DateTimeUtc::now();
        $this->start = $now;
        $this->end = $now;
        $this->bufferStart = $now;
        $this->bufferEnd = $now;
    }

    // --- Getters ---

    public function getUid(): string { return $this->uid; }
    public function getBookingId(): int { return $this->bookingId; }
    public function getServiceId(): int { return $this->serviceId; }
    public function getEmployeeId(): int { return $this->employeeId; }
    public function getLocationId(): ?int { return $this->locationId; }
    public function getTimezone(): string { return $this->timezone; }
    public function getStart(): DateTimeUtc { return $this->start; }
    public function getEnd(): DateTimeUtc { return $this->end; }
    public function getBufferStart(): DateTimeUtc { return $this->bufferStart; }
    public function getBufferEnd(): DateTimeUtc { return $this->bufferEnd; }
    public function getCapacity(): int { return $this->capacity; }
    public function getPrice(): Money { return $this->price; }
    public function getDiscount(): Money { return $this->discount; }
    public function getTotalPrice(): Money { return $this->totalPrice; }
    public function getDepositAmount(): Money { return $this->depositAmount; }
    public function getSentNotificationIds(): array { return $this->sentNotificationIds; }
    public function getCreatedAt(): ?string { return $this->createdAt; }
    public function getUpdatedAt(): ?string { return $this->updatedAt; }

    // M2 new-shape getters
    public function getStartGmt(): ?string { return $this->startGmt; }
    public function getEndGmt(): ?string { return $this->endGmt; }
    public function getTimezoneSource(): string { return $this->timezoneSource; }

    // --- Setters ---

    public function setUid(string $v): void { $this->trackChange('uid', $this->uid, $v); $this->uid = $v; }
    public function setBookingId(int $v): void { $this->trackChange('booking_id', $this->bookingId, $v); $this->bookingId = $v; }
    public function setServiceId(int $v): void { $this->trackChange('service_id', $this->serviceId, $v); $this->serviceId = $v; }
    public function setEmployeeId(int $v): void { $this->trackChange('employee_id', $this->employeeId, $v); $this->employeeId = $v; }
    public function setLocationId(?int $v): void { $this->trackChange('location_id', $this->locationId, $v); $this->locationId = $v; }
    public function setTimezone(string $v): void { $this->trackChange('timezone', $this->timezone, $v); $this->timezone = $v; }
    public function setStart(DateTimeUtc $v): void { $this->trackTimeChange('start_', $this->start, $v); $this->start = $v; }
    public function setEnd(DateTimeUtc $v): void { $this->trackTimeChange('end_', $this->end, $v); $this->end = $v; }
    public function setBufferStart(DateTimeUtc $v): void { $this->trackTimeChange('buffer_start_', $this->bufferStart, $v); $this->bufferStart = $v; }
    public function setBufferEnd(DateTimeUtc $v): void { $this->trackTimeChange('buffer_end_', $this->bufferEnd, $v); $this->bufferEnd = $v; }

    /**
     * One DateTimeUtc maps to two datetime columns, {prefix}utc and {prefix}local, formatted as
     * toArray() writes them; tracking both lets ReservationRepository::save() persist a move.
     * (The shared `timezone` column is tracked by setTimezone().)
     */
    private function trackTimeChange(string $prefix, DateTimeUtc $old, DateTimeUtc $new): void
    {
        $this->trackChange($prefix . 'utc', $old->getUtc()->format('Y-m-d H:i:s'), $new->getUtc()->format('Y-m-d H:i:s'));
        $this->trackChange($prefix . 'local', $old->getLocal()->format('Y-m-d H:i:s'), $new->getLocal()->format('Y-m-d H:i:s'));
    }
    public function setCapacity(int $v): void { $this->trackChange('capacity', $this->capacity, $v); $this->capacity = $v; }
    public function setPrice(Money $v): void { $this->trackChange('price', $this->price->getAmount(), $v->getAmount()); $this->price = $v; }
    public function setDiscount(Money $v): void { $this->trackChange('discount', $this->discount->getAmount(), $v->getAmount()); $this->discount = $v; }
    public function setTotalPrice(Money $v): void { $this->trackChange('total_price', $this->totalPrice->getAmount(), $v->getAmount()); $this->totalPrice = $v; }
    public function setDepositAmount(Money $v): void { $this->trackChange('deposit_amount', $this->depositAmount->getAmount(), $v->getAmount()); $this->depositAmount = $v; }
    public function setSentNotificationIds(array $v): void { $this->sentNotificationIds = $v; }

    // M2 new-shape setters
    public function setStartGmt(?string $v): void { $this->trackChange('start_gmt', $this->startGmt, $v); $this->startGmt = $v; }
    public function setEndGmt(?string $v): void { $this->trackChange('end_gmt', $this->endGmt, $v); $this->endGmt = $v; }
    public function setTimezoneSource(string $v): void { $this->trackChange('timezone_source', $this->timezoneSource, $v); $this->timezoneSource = $v; }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'uid' => $this->uid,
            'booking_id' => $this->bookingId,
            'service_id' => $this->serviceId,
            'employee_id' => $this->employeeId,
            'location_id' => $this->locationId,
            'timezone' => $this->timezone,
            'start_utc' => $this->start->getUtc()->format('Y-m-d H:i:s'),
            'start_local' => $this->start->getLocal()->format('Y-m-d H:i:s'),
            'end_utc' => $this->end->getUtc()->format('Y-m-d H:i:s'),
            'end_local' => $this->end->getLocal()->format('Y-m-d H:i:s'),
            'buffer_start_utc' => $this->bufferStart->getUtc()->format('Y-m-d H:i:s'),
            'buffer_start_local' => $this->bufferStart->getLocal()->format('Y-m-d H:i:s'),
            'buffer_end_utc' => $this->bufferEnd->getUtc()->format('Y-m-d H:i:s'),
            'buffer_end_local' => $this->bufferEnd->getLocal()->format('Y-m-d H:i:s'),
            'capacity' => $this->capacity,
            'price' => $this->price->getAmount(),
            'discount' => $this->discount->getAmount(),
            'total_price' => $this->totalPrice->getAmount(),
            'deposit_amount' => $this->depositAmount->getAmount(),
            'sent_notification_ids' => !empty($this->sentNotificationIds)
                ? json_encode($this->sentNotificationIds) : null,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
            // M2 new-shape fields
            'start_gmt' => $this->startGmt,
            'end_gmt' => $this->endGmt,
            'timezone_source' => $this->timezoneSource,
        ];
    }

    /**
     * Amendment B: Currency parameter passed from repository.
     * Shared timezone column: inject synthetic {prefix}timezone keys for DateTimeUtc::fromDbColumns.
     */
    public static function fromRow(array $row, string $currency = 'USD'): self
    {
        $entity = new self(isset($row['id']) ? (int) $row['id'] : null);
        $entity->uid = (string) ($row['uid'] ?? '');
        $entity->bookingId = (int) ($row['booking_id'] ?? 0);
        $entity->serviceId = (int) ($row['service_id'] ?? 0);
        $entity->employeeId = (int) ($row['employee_id'] ?? 0);
        $entity->locationId = isset($row['location_id']) ? (int) $row['location_id'] : null;

        // Shared timezone — inject synthetic keys for DateTimeUtc::fromDbColumns
        $tz = (string) ($row['timezone'] ?? 'UTC');
        $entity->timezone = $tz;
        $rowWithTz = $row;
        $rowWithTz['start_timezone'] = $tz;
        $rowWithTz['end_timezone'] = $tz;
        $rowWithTz['buffer_start_timezone'] = $tz;
        $rowWithTz['buffer_end_timezone'] = $tz;
        $entity->start = DateTimeUtc::fromDbColumns($rowWithTz, 'start_');
        $entity->end = DateTimeUtc::fromDbColumns($rowWithTz, 'end_');
        $entity->bufferStart = DateTimeUtc::fromDbColumns($rowWithTz, 'buffer_start_');
        $entity->bufferEnd = DateTimeUtc::fromDbColumns($rowWithTz, 'buffer_end_');

        $entity->capacity = (int) ($row['capacity'] ?? 1);
        $entity->price = Money::from((string) ($row['price'] ?? '0'), $currency);
        $entity->discount = Money::from((string) ($row['discount'] ?? '0'), $currency);
        $entity->totalPrice = Money::from((string) ($row['total_price'] ?? '0'), $currency);
        $entity->depositAmount = Money::from((string) ($row['deposit_amount'] ?? '0'), $currency);
        $entity->sentNotificationIds = self::decodeJsonArray($row['sent_notification_ids'] ?? null);
        $entity->createdAt = $row['created_at'] ?? null;
        $entity->updatedAt = $row['updated_at'] ?? null;

        // GMT snapshot columns; start_utc/end_utc when a row has none
        $entity->startGmt = $row['start_gmt'] ?? ($row['start_utc'] ?? null);
        $entity->endGmt = $row['end_gmt'] ?? ($row['end_utc'] ?? null);
        $entity->timezoneSource = (string) ($row['timezone_source'] ?? 'service');

        $entity->markClean();

        return $entity;
    }

    private static function decodeJsonArray(?string $json): array
    {
        if ($json === null || $json === '') {
            return [];
        }
        $decoded = json_decode($json, true);
        return is_array($decoded) ? $decoded : [];
    }
}
