<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\BookingService;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Contract for the booking write-path pipeline.
 *
 * Extracted from BookingWritePipeline so that BookingsController can be
 * tested with a hand-rolled fake — `final class BookingWritePipeline`
 * cannot be doubled by PHPUnit directly.
 */
interface BookingWritePipelineInterface
{
    /**
     * Response-data key under which a successful PUBLIC write carries the created Booking
     * entity back to PublicBookingsController, which needs the entity to build the public
     * response shape. Added only when $actor->isPublic(); the admin response is
     * byte-for-byte unchanged. The response object carrying it is consumed and discarded by
     * the public controller — it is never the response WordPress serializes to the client.
     */
    public const PUBLIC_BOOKING_ENTITY_KEY = '__booking_entity';

    /**
     * Entry point for POST /minpin/v1/bookings, PUT /minpin/v1/bookings/{id} and the public booking route.
     *
     * Returns a WP_REST_Response on success or WP_Error on failure.
     *
     * @param WP_REST_Request         $req   Incoming REST request.
     * @param ?BookingWriteActor      $actor Who writes; null means BookingWriteActor::admin().
     */
    public function createOrUpdate(WP_REST_Request $req, ?BookingWriteActor $actor = null): WP_REST_Response|WP_Error;
}
