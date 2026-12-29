// booking-queries.ts — booking hooks on restClient.
//
// Read hooks: useBookings, useBooking
// Mutation hooks: useCreateBooking, useUpdateBooking, useDeleteBooking
//
// useBookings() — paginated list with X-WP-Total / X-WP-TotalPages headers.
// useBooking()  — single fetch by id; disabled when id is null/0.
// useCreateBooking() — POST /bookings; invalidates list on success.
// useUpdateBooking() — PUT /bookings/{id}; invalidates list + single on success.
// useDeleteBooking() — DELETE /bookings/{id}; soft-cancel by default, hard-delete with force=true.
//
import { useQuery, useMutation, useQueryClient, keepPreviousData } from '@tanstack/react-query';
import { useRestClient } from '@web/providers/RestClientProvider';
import { buildBookingQueryString } from '@web/features/bookings/buildQuery';
import { BookingEntitySchema, type BookingEntity } from '@core/schemas/booking.schema';
import type { BookingFilterParams } from '@web/features/bookings/descriptor';

const BOOKING_KEY = 'bookings';
const BOOKING_PATH = '/bookings';

// ---------------------------------------------------------------------------
// useBookings — paginated list
// ---------------------------------------------------------------------------

export interface UseBookingsOptions {
  /**
   * Keep the previous rows on screen while a changed filter/page/sort loads
   * (placeholderData: keepPreviousData). Only the bookings list wants this — counts must not
   * show another request's numbers.
   */
  keepPreviousData?: boolean;
  /** false — no request at all (e.g. the viewer may not read bookings). Default true. */
  enabled?: boolean;
}

/**
 * Paginated bookings list with full filter set + schema validation (§2.1, §4.3).
 *
 * @returns { data: BookingEntity[]; totalItems: number; totalPages: number }
 */
export function useBookings(params: BookingFilterParams = {}, options: UseBookingsOptions = {}) {
  const client = useRestClient();
  return useQuery({
    enabled: options.enabled ?? true,
    placeholderData: options.keepPreviousData ? keepPreviousData : undefined,
    queryKey: [BOOKING_KEY, 'list', params],
    queryFn: async () => {
      const qs = buildBookingQueryString(params);
      const path = BOOKING_PATH + (qs ? '?' + qs : '');
      const { data, totalItems, totalPages } = await client.getWithHeaders<unknown[]>(path);
      return {
        data: data.map((row) => BookingEntitySchema.parse(row)) as BookingEntity[],
        totalItems,
        totalPages,
      };
    },
  });
}

// ---------------------------------------------------------------------------
// useBooking — single fetch
// ---------------------------------------------------------------------------

export function buildUseBookingQueryFn(
  id: number,
  client: { get: (path: string) => Promise<unknown> },
): () => Promise<BookingEntity> {
  return async () => {
    const raw = await client.get(`${BOOKING_PATH}/${id}?_embed=true&context=edit`);
    return BookingEntitySchema.parse(raw);
  };
}

export function useBooking(id: number | null) {
  const client = useRestClient();
  return useQuery({
    queryKey: [BOOKING_KEY, id],
    queryFn: buildUseBookingQueryFn(id as number, client),
    enabled: id != null && id > 0,
  });
}

// ---------------------------------------------------------------------------
// Mutation payload shapes
// ---------------------------------------------------------------------------

export interface ReservationInput {
  id?: number;
  service_id: number;
  employee_id: number;
  location_id?: number | null;
  capacity?: number;
  start_gmt?: string;
  end_gmt?: string;
}

export interface CustomerInput {
  email?: string;
  phone?: string;
  phone_region?: string;
  first_name?: string;
  last_name?: string;
  notes?: string;
}

export interface BookingCreatePayload {
  service_id: number;
  status?: string;
  reservations?: ReservationInput[];
  customer?: CustomerInput;
  customer_id?: number;
  coupon_code?: string;
  coupon_id?: number;
  currency?: string;
}

export interface BookingUpdatePayload {
  status?: string;
  reservations?: ReservationInput[];
  customer?: CustomerInput;
  customer_id?: number;
  coupon_code?: string;
  coupon_id?: number;
  /** Write into an employee's break anyway, after the admin confirmed it. */
  confirm_break_overlap?: boolean;
}

export interface BookingDeleteResult {
  deleted?: true;
  id?: number;
  /** Present on soft-delete: the cancelled booking */
  status?: string;
}

// ---------------------------------------------------------------------------
// useCreateBooking — POST /bookings
// ---------------------------------------------------------------------------

/**
 * Mutation hook for creating a new booking.
 *
 * On success, invalidates the 'bookings' list query so the table refreshes.
 */
export function useCreateBooking() {
  const client = useRestClient();
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: BookingCreatePayload) =>
      client.post<BookingEntity>(BOOKING_PATH, payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: [BOOKING_KEY] });
      queryClient.invalidateQueries({ queryKey: ['overview'] });
    },
  });
}

// ---------------------------------------------------------------------------
// useUpdateBooking — PUT /bookings/{id}
// ---------------------------------------------------------------------------

/**
 * Mutation hook for updating an existing booking.
 *
 * On success, invalidates both the list query and the single-booking query.
 */
export function useUpdateBooking() {
  const client = useRestClient();
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, data }: { id: number; data: BookingUpdatePayload }) =>
      client.put<BookingEntity>(`${BOOKING_PATH}/${id}`, data),
    onSuccess: (_result, variables) => {
      queryClient.invalidateQueries({ queryKey: [BOOKING_KEY] });
      queryClient.invalidateQueries({ queryKey: ['overview'] });
      queryClient.invalidateQueries({ queryKey: [BOOKING_KEY, variables.id] });
    },
  });
}

// ---------------------------------------------------------------------------
// useDeleteBooking — DELETE /bookings/{id}
// ---------------------------------------------------------------------------

/**
 * Mutation hook for deleting (cancelling) a booking.
 *
 * Default: soft-delete (status → cancelled) via DELETE without `force`.
 * With `force: true`: hard-delete (server returns { deleted: true, id }).
 *
 * On success, invalidates the list query and the single-booking query.
 */
export function useDeleteBooking() {
  const client = useRestClient();
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, force = false }: { id: number; force?: boolean }) => {
      const path = force
        ? `${BOOKING_PATH}/${id}?force=true`
        : `${BOOKING_PATH}/${id}`;
      return client.delete<BookingDeleteResult>(path);
    },
    onSuccess: (_result, variables) => {
      queryClient.invalidateQueries({ queryKey: [BOOKING_KEY] });
      queryClient.invalidateQueries({ queryKey: ['overview'] });
      queryClient.invalidateQueries({ queryKey: [BOOKING_KEY, variables.id] });
    },
  });
}
