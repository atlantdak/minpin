// src/Frontend/AdminApp/web/features/bookings/deriveBookingRowInfo.ts
//
// Shared per-booking derivation for the bookings list (Task 6, extended by
// Task 8): the earliest reservation, the "Service & employee" labels and the
// customer's secondary line. Used by BOTH BookingRow.tsx (desktop grid row,
// ≥1040px container) and BookingCard.tsx (phone/narrow-panel card, <1040px)
// so the two renderings can never disagree on what a booking's row shows.
import { __, sprintf } from '@wordpress/i18n';
import type { BookingEntity, Reservation } from '@core/schemas/booking.schema';

export interface BookingRowInfo {
  firstReservation: Reservation | null;
  /** Resolved service name, "Mixed" (multiple different services), "Service #N" fallback, or "—" (no reservations). */
  serviceLabel: string;
  /** "employee · location", "employee" only, "location" only, or null when neither is known. */
  employeeLocationLabel: string | null;
  /** phone, else email, else null. */
  customerSecondary: string | null;
}

/** The visits the list was asked for, as UTC instants (the request's slot_from / slot_to). */
export interface VisitRange {
  from?: string;
  to?: string;
}

/**
 * The booking's first visit inside the range, else its very first one: under "Upcoming" a booking
 * with a visit last week and one tomorrow stands for tomorrow. The server orders the list the same way.
 */
export function shownVisit(reservations: Reservation[], range: VisitRange = {}): Reservation | null {
  const at = (iso: string) => new Date(iso).getTime();
  const sorted = [...reservations].sort((a, b) => at(a.start_gmt) - at(b.start_gmt));
  return sorted.find((r) => (!range.from || at(r.start_gmt) >= at(range.from)) && (!range.to || at(r.start_gmt) <= at(range.to)))
    ?? sorted[0] ?? null;
}

export function deriveBookingRowInfo(booking: BookingEntity, range?: VisitRange): BookingRowInfo {
  const { customer, reservations = [] } = booking;

  const firstReservation = shownVisit(reservations, range);

  // Service label: resolved service_name from the API, falling back to a
  // "Service #N" placeholder only when the name could not be resolved.
  let serviceLabel: string;
  if (reservations.length === 0) {
    serviceLabel = '—';
  } else {
    const uniqueServiceIds = new Set(reservations.map((r) => r.service_id));
    if (uniqueServiceIds.size > 1) {
      serviceLabel = __('Mixed', 'minpin');
    } else {
      const first = reservations[0];
      serviceLabel = first.service_name || sprintf(/* translators: %d: number of the service. */ __('Service #%d', 'minpin'), first.service_id);
    }
  }

  const employeeLocationParts = firstReservation
    ? [firstReservation.employee_name, firstReservation.location_name].filter((v): v is string => Boolean(v))
    : [];
  const employeeLocationLabel = employeeLocationParts.length > 0 ? employeeLocationParts.join(' · ') : null;

  const customerSecondary = customer.phone || customer.email || null;

  return { firstReservation, serviceLabel, employeeLocationLabel, customerSecondary };
}
