// After the Booking group is saved, the rest of the admin must show money,
// dates and the time zone the new way without a reload. These helpers turn the
// saved values into the boot payload's settingsSummary and env.timezone.
import type { BootPayload } from '@core/types/boot-payload';
import type { SettingsGroupSchema, SettingsValues } from '@core/schemas/settings.schema';
import { fieldsOf } from '@core/schemas/settings.schema';

const OFFSET_RE = /^UTC([+-])(\d{1,2})(?:\.(\d+))?$/;

/**
 * The stored WordPress time zone as the boot payload carries it — what
 * wp_timezone_string() + SiteTimezone::normalize() give: 'UTC+5.5' → '+05:30',
 * a zero offset or nothing → 'UTC', a named zone as is.
 */
export function toBootTimezone(value: string): string {
  if (value === '' || value === 'UTC') return 'UTC';
  const m = OFFSET_RE.exec(value);
  if (!m) return value;
  const hours = Number(m[2]);
  const minutes = Math.round(Number(`0.${m[3] ?? '0'}`) * 60);
  if (hours === 0 && minutes === 0) return 'UTC';
  return `${m[1]}${String(hours).padStart(2, '0')}:${String(minutes).padStart(2, '0')}`;
}

type Summary = BootPayload['settingsSummary'];

const STRING_KEYS: Array<[string, keyof Summary]> = [
  ['currency', 'currency'],
  ['currency_position', 'currencyPosition'],
  ['decimal_separator', 'decimalSeparator'],
  ['thousand_separator', 'thousandSeparator'],
  ['date_format', 'dateFormat'],
  ['time_format', 'timeFormat'],
  ['confirmation_mode', 'confirmationMode'],
];

/** settingsSummary from the Booking group's values (only the keys present). */
export function summaryFromBookingValues(values: SettingsValues, group: SettingsGroupSchema): Partial<Summary> {
  const out: Partial<Summary> = {};
  for (const [key, target] of STRING_KEYS) {
    const v = values[key];
    if (typeof v === 'string') (out as Record<string, unknown>)[target] = v;
  }
  if (typeof values.currency === 'string') {
    const code = values.currency;
    const option = fieldsOf(group).currency?.options.find((o) => o.value === code);
    out.currencySymbol = option?.description || code;
  }
  const decimals = values.number_of_decimals;
  if (typeof decimals === 'number') out.decimals = decimals;
  return out;
}
