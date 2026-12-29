<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\BookingService;

use MinPin\Modules\Appointment\Entities\Reservation;

/**
 * Pure-function differ that classifies incoming reservation DTOs against the
 * current list of persisted Reservation entities.
 *
 * Matching strategy (in order of priority):
 *  1. Stable ID match: incoming DTO has 'id' key that matches an existing
 *     reservation id. Unknown ids (not in $existing) are treated as create.
 *  2. Composite match (no 'id' in DTO): (service_id, employee_id, start instant).
 *
 * start_gmt / end_gmt are compared as UTC instants, not as text: the admin SPA sends
 * '2026-10-06T07:00:00Z' for the stored '2026-10-06 07:00:00'.
 *
 * Any existing reservation not claimed by an incoming DTO goes to $toDelete.
 * Matched pairs that have changed fields go to $toUpdate; unchanged stay in $unchanged.
 *
 * The keys of $toCreate, $toUpdate and $unchanged are each DTO's 0-based position in $incoming,
 * so a write error can name the request row (spec F44, M2a Task 10). $toDelete is a list.
 *
 * @see /wp-content/plugins/minpin/docs/superpowers/plans/2026-04-18-phase-5b3a-3-booking-core.md §M5 Task 27
 */
final class ReservationDiffer
{
    /**
     * @param Reservation[]          $existing Current persisted reservations for the booking.
     * @param array<int, array<string, mixed>> $incoming Decoded DTOs from the REST payload.
     */
    public function diff(array $existing, array $incoming): ReservationDiff
    {
        // Index existing by id for O(1) id-based lookup.
        /** @var array<int, Reservation> $byId */
        $byId = [];
        foreach ($existing as $reservation) {
            $id = $reservation->getId();
            if ($id !== null) {
                $byId[$id] = $reservation;
            }
        }

        // Index existing by composite key for fallback matching (no-id DTOs).
        /** @var array<string, Reservation> $byComposite */
        $byComposite = [];
        foreach ($existing as $reservation) {
            $key = $this->compositeKey($reservation->getServiceId(), $reservation->getEmployeeId(), $reservation->getStartGmt());
            $byComposite[$key] = $reservation;
        }

        $toCreate  = [];
        $toUpdate  = [];
        $unchanged = [];
        $claimedIds = []; // tracks which existing reservation ids are matched

        // $position: the DTO's 0-based place in the request, whatever keys the decoded array has.
        foreach (array_values($incoming) as $position => $dto) {
            $dtoId = isset($dto['id']) ? (int) $dto['id'] : null;

            if ($dtoId !== null) {
                // --- ID-based matching ---
                if (!isset($byId[$dtoId])) {
                    // Unknown id → treat as create (strip the incoming id to avoid PK clash).
                    $toCreate[$position] = $dto;
                    continue;
                }

                $existingRes = $byId[$dtoId];
                $claimedIds[$dtoId] = true;

                if ($this->hasChanged($existingRes, $dto)) {
                    $toUpdate[$position] = ['existing' => $existingRes, 'incoming' => $dto];
                } else {
                    $unchanged[$position] = $existingRes;
                }
            } else {
                // --- Composite matching (no id in payload) ---
                $key = $this->compositeKey(
                    (int) ($dto['service_id'] ?? 0),
                    (int) ($dto['employee_id'] ?? 0),
                    $dto['start_gmt'] ?? null,
                );

                if (isset($byComposite[$key])) {
                    $existingRes = $byComposite[$key];
                    $existingId  = $existingRes->getId();

                    // Skip if already claimed by an id-based match.
                    if ($existingId !== null && isset($claimedIds[$existingId])) {
                        $toCreate[$position] = $dto;
                        continue;
                    }

                    if ($existingId !== null) {
                        $claimedIds[$existingId] = true;
                    }

                    if ($this->hasChanged($existingRes, $dto)) {
                        $toUpdate[$position] = ['existing' => $existingRes, 'incoming' => $dto];
                    } else {
                        $unchanged[$position] = $existingRes;
                    }
                } else {
                    $toCreate[$position] = $dto;
                }
            }
        }

        // Unclaimed existing reservations → delete.
        $toDelete = [];
        foreach ($existing as $reservation) {
            $id = $reservation->getId();
            if ($id === null || !isset($claimedIds[$id])) {
                $toDelete[] = $reservation;
            }
        }

        return new ReservationDiff($toCreate, $toUpdate, $toDelete, $unchanged);
    }

    // -----------------------------------------------------------------------
    // Private helpers
    // -----------------------------------------------------------------------

    private function compositeKey(int $serviceId, int $employeeId, mixed $startGmt): string
    {
        return "{$serviceId}:{$employeeId}:" . $this->instantKey($startGmt);
    }

    /**
     * Shallow-compare fields that can change without the reservation being deleted/recreated.
     * Only checks fields present in the incoming DTO — missing keys are not compared.
     * start_gmt / end_gmt are compared as instants (instantKey()).
     *
     * @param array<string, mixed> $dto
     */
    private function hasChanged(Reservation $existing, array $dto): bool
    {
        $checks = [
            'service_id'  => (string) $existing->getServiceId(),
            'employee_id' => (string) $existing->getEmployeeId(),
            'location_id' => (string) ($existing->getLocationId() ?? ''),
            'capacity'    => (string) $existing->getCapacity(),
        ];

        foreach ($checks as $field => $existingValue) {
            if (!array_key_exists($field, $dto)) {
                continue; // incoming didn't supply this field → no change for it
            }
            if ((string) $dto[$field] !== $existingValue) {
                return true;
            }
        }

        $instants = [
            'start_gmt' => $existing->getStartGmt(),
            'end_gmt'   => $existing->getEndGmt(),
        ];

        foreach ($instants as $field => $existingValue) {
            if (array_key_exists($field, $dto) && $this->instantKey($dto[$field]) !== $this->instantKey($existingValue)) {
                return true;
            }
        }

        return false;
    }

    /**
     * A *_gmt value as a comparison key:
     *  - '' when null or empty — two empty values are equal;
     *  - the Unix timestamp when it parses as a UTC instant, the way
     *    BookingWritePipeline::parseUtcInstant() parses it ('Y-m-d H:i:s' is UTC; ISO 8601 with
     *    Z or an offset is converted);
     *  - otherwise the raw text behind a prefix no timestamp carries, so an unparsable value
     *    never equals a parsable or an empty one.
     */
    private function instantKey(mixed $value): string
    {
        if (!is_scalar($value)) {
            return $value === null ? '' : 'unparsable:' . get_debug_type($value);
        }

        $text = (string) $value;
        if ($text === '') {
            return '';
        }

        try {
            return (string) (new \DateTimeImmutable($text, new \DateTimeZone('UTC')))->getTimestamp();
        } catch (\Throwable) {
            return 'unparsable:' . $text;
        }
    }
}
