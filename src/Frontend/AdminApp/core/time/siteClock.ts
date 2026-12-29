// siteClock.ts — a time as the site writes it: its time zone and the time format of WordPress.
//
// The format is the same for the whole page, so it is kept here once: BootProvider sets it from the
// boot payload, and again when the settings are saved.
import { formatPhpDate } from '@core/format/phpDate';
import { utcIsoToSiteWallTime } from './siteTime';

const DEFAULT_FORMAT = 'H:i';
let timeFormat = DEFAULT_FORMAT;

export function setSiteTimeFormat(format: string | undefined): void {
  timeFormat = format?.trim() ? format : DEFAULT_FORMAT;
}

/** "14:30", "14:30:00" or "24:00" of a wall clock in the site's time format; anything else is returned as it is. */
export function wallClock(time: string): string {
  const m = /^(\d{2}):(\d{2})/.exec(time);
  if (!m) return time;
  // The end of a day reads as its end, not as its beginning, where the clock counts to 24.
  if (m[1] === '24' && /[HG]/.test(timeFormat)) return '24:00';
  return formatPhpDate(timeFormat, { year: 2000, month: 1, day: 1, weekday: 6, hour: Number(m[1]) % 24, minute: Number(m[2]) });
}

/** "09:00", "18:00": "9:00 am–6:00 pm". */
export function wallRange(from: string, to: string): string {
  return `${wallClock(from)}–${wallClock(to)}`;
}

/** "14:30" or "2:30 pm"; null for an unreadable time or time zone. */
export function siteClock(iso: string, timeZone: string): string | null {
  try {
    return wallClock(utcIsoToSiteWallTime(iso, timeZone).time);
  } catch {
    return null;
  }
}
