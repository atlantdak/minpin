// Checks of the Booking section that span two fields (prototype `errors()`).
// Single fields — the step, the formats — are checked by validateField.
import { __ } from '@wordpress/i18n';
import type { SettingsValues } from '@core/schemas/settings.schema';

export function validateBooking(draft: SettingsValues): Record<string, string> {
  const thousands = draft.thousand_separator;
  // Reported on the decimal separator whichever of the two changed, like the server does.
  if (typeof thousands === 'string' && thousands !== '' && thousands === draft.decimal_separator) {
    return { decimal_separator: __('The decimal and thousands separators must be different.', 'minpin') };
  }
  return {};
}
