<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Reservations;

use MinPin\Modules\Appointment\Repositories\BookingRepository;
use MinPin\WordPress\Rest\EmbedProvider;
use WP_REST_Request;

/**
 * Embed provider for the 'booking' (parent) relation on the Reservation resource.
 *
 * When a BookingRepository is injected, fetchBatch() issues one findByIds() call for
 * all requested booking IDs and returns minimal booking data: {id, uid, status}.
 *
 * When no BookingRepository is provided (null — backward-compat default), fetchBatch()
 * returns [] (same as the original stub behaviour).
 *
 * @see BLOCKER 7 — M4 round-1 fix (provider wired, stub)
 * @see SHOULD FIX 2 — M4 round-2 fix (real BookingRepository::findByIds batch)
 * @see /wp-content/plugins/minpin/src/Modules/Appointment/Rest/Bookings/BookingsSerializer.php
 */
class ReservationBookingEmbedProvider implements EmbedProvider
{
    public function __construct(
        private readonly ?BookingRepository $bookingRepo = null,
    ) {
    }

    public function relName(): string
    {
        return 'booking';
    }

    public function schema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'id'     => ['type' => 'integer'],
                'uid'    => ['type' => 'string'],
                'status' => ['type' => 'string'],
            ],
        ];
    }

    /**
     * Extract the booking_id from a serialized reservation item.
     */
    public function idExtractor(array $item): ?int
    {
        $id = $item['booking_id'] ?? null;
        return ($id !== null && $id !== 0) ? (int) $id : null;
    }

    /**
     * Batch-fetch parent bookings by ID.
     *
     * When a BookingRepository is injected, issues one findByIds() call and returns
     * a map of bookingId => {id, uid, status}. When $bookingRepo is null, returns [].
     *
     * @param int[] $ids
     * @return array<int, array<string, mixed>>
     */
    public function fetchBatch(array $ids, WP_REST_Request $request): array
    {
        if ($this->bookingRepo === null || empty($ids)) {
            return [];
        }

        $bookings = $this->bookingRepo->findByIds($ids);
        $result   = [];

        foreach ($bookings as $id => $booking) {
            $result[(int) $id] = [
                'id'     => $booking->getId(),
                'uid'    => $booking->getUid(),
                'status' => $booking->getStatus()->value,
            ];
        }

        return $result;
    }
}
