// src/Frontend/AdminApp/web/shell/activity/formatActivityTime.ts
//
// Relative time for one activity event's `occurred_at_gmt`: minutes
// within the last hour, hours within the last day, "yesterday" for exactly
// one day back (Intl.RelativeTimeFormat's own numeric:'auto' wording), and a
// short absolute date beyond that. The backend's own window is 30 days (Task
// 4), so nothing here ever needs to say "12 days ago" — a short date reads
// better than a long relative count past a day or two.
const MINUTE_MS = 60_000;
const HOUR_MS = 60 * MINUTE_MS;
const DAY_MS = 24 * HOUR_MS;

/** @param now injectable for tests; defaults to the real clock. */
export function formatActivityTime(iso: string, locale: string, now: number = Date.now()): string {
  const then = Date.parse(iso);
  if (Number.isNaN(then)) return '';

  const diffMs = Math.max(0, now - then);
  const rtf = new Intl.RelativeTimeFormat(locale, { numeric: 'auto', style: 'short' });

  if (diffMs < HOUR_MS) {
    // Floor, not round: 59m59s is still under an hour and must read "59 min
    // ago", never round up to "60 min ago" (a tier it hasn't reached yet).
    const minutes = Math.floor(diffMs / MINUTE_MS);
    return rtf.format(-minutes, 'minute');
  }
  if (diffMs < DAY_MS) {
    // Same reasoning: 23h59m must read "23 hr ago", never "24 hr ago".
    const hours = Math.floor(diffMs / HOUR_MS);
    return rtf.format(-hours, 'hour');
  }
  if (diffMs < 2 * DAY_MS) {
    return rtf.format(-1, 'day'); // "yesterday"
  }
  return new Intl.DateTimeFormat(locale, { month: 'short', day: 'numeric' }).format(new Date(then));
}
