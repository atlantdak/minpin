<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\BookingService;

use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Enums\BookingStatus;

/**
 * Decides which employees a booking write must lock before its transaction.
 *
 * Only writes that can OCCUPY capacity lock: creating a booking, changing its
 * reservations, or moving it from a status that holds no slot (draft, cancelled,
 * failed, refunded, completed) into one that does (BookingStatus::blockingStatuses()).
 * Writes that only free capacity and moves between two blocking statuses
 * (confirmed ↔ no-show) lock nothing.
 */
final class EmployeeLockPlanner
{
    /**
     * @param array<string, mixed> $payload
     * @param ?Booking             $existing null on create
     * @return int[] unique, ascending
     */
    public function employeeIdsToLock(array $payload, ?Booking $existing): array
    {
        if ($existing === null) {
            return $this->normalize($this->payloadEmployeeIds($payload));
        }

        if (array_key_exists('reservations', $payload)) {
            return $this->normalize(array_merge($this->payloadEmployeeIds($payload), $existing->getEmployeeIds()));
        }

        if ($this->movesIntoBlockingStatus($payload, $existing)) {
            return $this->normalize(array_merge($existing->getEmployeeIds(), $this->payloadEmployeeIds($payload)));
        }

        return [];
    }

    /**
     * True when the payload status moves $existing from a status that holds no capacity into
     * one that does. The write pipeline uses the same rule to re-check the booking's
     * unchanged reservations, so locking and re-checking cannot disagree.
     *
     * @param array<string, mixed> $payload
     */
    public function movesIntoBlockingStatus(array $payload, Booking $existing): bool
    {
        $raw = $payload['status'] ?? null;
        if (!is_string($raw)) {
            return false;
        }

        $target = BookingStatus::tryFrom($raw);

        return $target !== null && $target->isBlocking() && !$existing->getStatus()->isBlocking();
    }

    /**
     * @param array<string, mixed> $payload
     * @return int[]
     */
    private function payloadEmployeeIds(array $payload): array
    {
        $reservations = $payload['reservations'] ?? null;
        if (!is_array($reservations)) {
            return [];
        }

        $ids = [];
        foreach ($reservations as $dto) {
            if (is_array($dto) && isset($dto['employee_id']) && is_numeric($dto['employee_id'])) {
                $ids[] = (int) $dto['employee_id'];
            }
        }

        return $ids;
    }

    /**
     * @param int[] $ids
     * @return int[]
     */
    private function normalize(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
        sort($ids, SORT_NUMERIC);

        return $ids;
    }
}
