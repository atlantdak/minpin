<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Bookings;

use MinPin\Core\Customers\CustomerEraseService;
use MinPin\Core\Customers\CustomerRepository;
use MinPin\Modules\Appointment\Scope\UnscopedSurfaceGate;
use MinPin\WordPress\Rest\CapChecker;
use MinPin\WordPress\Rest\EmbedProvider;
use WP_REST_Request;

/**
 * Embed provider for the 'customer' relation on the Booking resource.
 *
 * When a CustomerRepository is injected, fetchBatch() issues a single
 * CustomerRepository::findByIds() call for all requested IDs and returns
 * minimal customer data: {id, name, email, phone}.
 *
 * When no CustomerRepository is provided (null — backward-compat default),
 * fetchBatch() returns [] (same as the original stub behaviour), so
 * _embedded.customer is absent but the pipeline still runs without error.
 *
 * The customer shape mirrors the 'customer' snapshot field in BookingsSerializer::toArray():
 *   id    — int
 *   name  — "{first_name} {last_name}" trimmed
 *   email — string|null
 *   phone — string|null
 *
 * email and phone carry the same `required_cap` as the snapshot: ResponsePipeline
 * gate-filters each embedded object with THIS schema, so an ungated field here
 * reaches anyone allowed to read bookings.
 *
 * @see BLOCKER 7 — M4 round-1 fix (provider wired, stub)
 * @see SHOULD FIX 2 — M4 round-2 fix (real CustomerRepository::findByIds batch)
 * @see /wp-content/plugins/minpin/src/Modules/Appointment/Rest/Bookings/BookingsSerializer.php
 */
class BookingCustomerEmbedProvider implements EmbedProvider
{
    private readonly UnscopedSurfaceGate $surfaceGate;

    /**
     * @param UnscopedSurfaceGate|null $surfaceGate defaults to the current user's capabilities, so
     *        no wiring can switch the scoped-viewer rule off
     */
    public function __construct(
        private readonly ?CustomerRepository $customerRepo = null,
        ?UnscopedSurfaceGate $surfaceGate = null,
    ) {
        $this->surfaceGate = $surfaceGate ?? new UnscopedSurfaceGate(new CapChecker());
    }

    public function relName(): string
    {
        return 'customer';
    }

    public function schema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'id'    => ['type' => ['integer', 'null']],
                'name'  => ['type' => 'string'],
                'email' => ['type' => ['string', 'null'], 'required_cap' => 'minpin_read_customers_pii'],
                'phone' => ['type' => ['string', 'null'], 'required_cap' => 'minpin_read_customers_pii'],
            ],
        ];
    }

    /**
     * Extract the customer_id from a serialized booking item.
     */
    public function idExtractor(array $item): ?int
    {
        $id = $item['customer_id'] ?? null;
        return ($id !== null && $id !== 0) ? (int) $id : null;
    }

    /**
     * Batch-fetch customers by ID.
     *
     * When a CustomerRepository is injected, issues one findByIds() call for all
     * requested IDs and returns a map of customerId => {id, name, email, phone}.
     * When $customerRepo is null, returns [] (backward-compat / test fallback).
     *
     * @param int[] $ids
     * @return array<int, array<string, mixed>>
     */
    public function fetchBatch(array $ids, WP_REST_Request $request): array
    {
        if ($this->customerRepo === null || empty($ids)) {
            return [];
        }
        // The profile is a customer surface: a scoped writer can link
        // one by typing its contact, so a scoped viewer never gets it embedded. The booking's own
        // snapshot (`customer`) still carries what was booked.
        if ($this->surfaceGate->isScopedUser()) {
            return [];
        }

        $customers = $this->customerRepo->findByIds($ids);
        $result    = [];

        foreach ($customers as $id => $customer) {
            $name = CustomerEraseService::shownName($customer->getDisplayName());
            $result[(int) $id] = [
                'id'    => $customer->getId(),
                'name'  => $name,
                'email' => $customer->getEmail(),
                'phone' => $customer->getPhone(),
            ];
        }

        return $result;
    }
}
