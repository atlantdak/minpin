import type { ReservationDraft } from '@core/schemas/booking.schema';

/**
 * The blank reservation the create flow opens with. ReservationBuilder seeds it on mount, and
 * BookingNewView builds its unsaved-changes baseline from it, so the seeded draft is not an edit.
 * A module of its own: the booking screen's tests replace ReservationBuilder with a stub.
 */
export const EMPTY_DRAFT: ReservationDraft = {
  service_id: 0,
  date: '',
  start_time: '',
  end_time: '',
  capacity: 1,
};
