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

/** "14:30" or "2:30 pm"; null for an unreadable time or time zone. */
export function siteClock(iso: string, timeZone: string): string | null {
  try {
    const { time } = utcIsoToSiteWallTime(iso, timeZone);
    return formatPhpDate(timeFormat, {
      year: 2000, month: 1, day: 1, weekday: 6, hour: Number(time.slice(0, 2)), minute: Number(time.slice(3)),
    });
  } catch {
    return null;
  }
}
