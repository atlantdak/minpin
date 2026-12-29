/**
 * The status a booking created in the admin starts with — from the Settings › Booking
 * confirmation mode (boot payload `settingsSummary.confirmationMode`).
 *
 * Mirrors `SettingsAdapter::getDefaultBookingStatus()` with one difference: the payment mode gives
 * `pending`, not `draft` — a booking the admin creates by hand needs no draft waiting for a payment.
 */
export type NewBookingStatus = 'confirmed' | 'pending';

export function defaultNewBookingStatus(mode: string | undefined): NewBookingStatus {
  return mode === 'auto' ? 'confirmed' : 'pending';
}
