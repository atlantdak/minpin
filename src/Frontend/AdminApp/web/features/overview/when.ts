// when.ts — a visit's day and time in words, in the site's language and time zone.
import { __ } from '@wordpress/i18n';
import { siteClock } from '@core/time/siteClock';
import { safeTimeZone, type SiteFormat } from './siteFormat';

const DAY_MS = 86_400_000;

const dayKey = (at: Date, timeZone: string): string => new Intl.DateTimeFormat('en-CA', { timeZone }).format(at);

/** "Today", "Tomorrow", "Yesterday", else "Sep 22"; with the year when it is not this one. */
export function dayLabel(iso: string, f: SiteFormat, now: number = Date.now()): string {
  const at = new Date(iso);
  if (Number.isNaN(at.getTime())) return '';
  const timeZone = safeTimeZone(f.timeZone);
  const key = dayKey(at, timeZone);
  const today = dayKey(new Date(now), timeZone);
  // Calendar distance, so a day of 23 or 25 hours does not shift it.
  const distance = Math.round((Date.parse(key) - Date.parse(today)) / DAY_MS);
  if (distance === 0) return __('Today', 'minpin');
  if (distance === 1) return __('Tomorrow', 'minpin');
  if (distance === -1) return __('Yesterday', 'minpin');
  return at.toLocaleDateString(f.locale, {
    month: 'short', day: 'numeric', timeZone, ...(key.slice(0, 4) === today.slice(0, 4) ? {} : { year: 'numeric' }),
  });
}

export function timeLabel(iso: string, f: SiteFormat): string {
  return siteClock(iso, safeTimeZone(f.timeZone)) ?? '';
}
