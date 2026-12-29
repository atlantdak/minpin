// src/Frontend/AdminApp/core/time/siteTime.ts
//
// Wall time in a time zone ⇄ UTC instant, without a date library (spec F52). Callers pass the row's
// time zone (reservation timezone, else the site zone).
// `timeZone` is what the boot payload carries (`env.timezone`): an IANA name, "UTC", or a bare
// offset such as "+05:30" (SiteTimezone.php) — Intl.DateTimeFormat accepts all three.

const DATE_RE = /^(\d{4})-(\d{2})-(\d{2})$/;
const TIME_RE = /^(\d{2}):(\d{2})(?::(\d{2}))?$/;
const DAY_MS = 86_400_000;

interface WallClock {
  year: string;
  month: string;
  day: string;
  hour: string;
  minute: string;
  second: string;
}

/** The zone's wall clock at the instant `utcMs`, zero-padded. @throws RangeError for an unknown zone. */
function wallClock(utcMs: number, timeZone: string): WallClock {
  const parts = new Intl.DateTimeFormat('en-US', {
    timeZone,
    hourCycle: 'h23',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
  }).formatToParts(new Date(utcMs));
  const part = (type: Intl.DateTimeFormatPartTypes): string => parts.find((p) => p.type === type)?.value ?? '';
  return {
    year: part('year'),
    month: part('month'),
    day: part('day'),
    hour: part('hour'),
    minute: part('minute'),
    second: part('second'),
  };
}

/** Offset of `timeZone` from UTC at the instant `utcMs`, in minutes (east positive). */
function offsetMinutes(utcMs: number, timeZone: string): number {
  const w = wallClock(utcMs, timeZone);
  const wallAsUtc = Date.UTC(Number(w.year), Number(w.month) - 1, Number(w.day), Number(w.hour), Number(w.minute), Number(w.second));
  return Math.round((wallAsUtc - utcMs) / 60_000);
}

/**
 * "2026-09-14" + "13:00" in IANA zone → "2026-09-14T10:00:00Z".
 *
 * The zone's offsets one day before and one day after the wall time are the only candidates
 * (a zone changes its offset at most once in 48 hours); a candidate instant is kept when the
 * zone really shows that offset at it.
 *  - no candidate survives → the wall time falls into a spring-forward gap → RangeError;
 *  - two survive → the wall time repeats after a fall-back → the first (earlier) instant.
 *
 * @throws RangeError for malformed input, an unknown zone, or a wall time that does not exist.
 */
export function siteWallTimeToUtcIso(date: string, time: string, timeZone: string): string {
  const d = DATE_RE.exec(date);
  const t = TIME_RE.exec(time);
  if (!d || !t) {
    throw new RangeError(`Invalid site-local date/time: "${date}" "${time}"`);
  }

  const [year, month, day] = [Number(d[1]), Number(d[2]), Number(d[3])];
  const [hour, minute, second] = [Number(t[1]), Number(t[2]), t[3] ? Number(t[3]) : 0];
  const wallMs = Date.UTC(year, month - 1, day, hour, minute, second);

  // Date.UTC() silently rolls 2026-09-31 over to October and 25:00 to the next day.
  const check = new Date(wallMs);
  if (
    check.getUTCFullYear() !== year || check.getUTCMonth() !== month - 1 || check.getUTCDate() !== day
    || check.getUTCHours() !== hour || check.getUTCMinutes() !== minute || check.getUTCSeconds() !== second
  ) {
    throw new RangeError(`Invalid site-local date/time: "${date}" "${time}"`);
  }

  const candidates = [...new Set([offsetMinutes(wallMs - DAY_MS, timeZone), offsetMinutes(wallMs + DAY_MS, timeZone)])]
    .map((offset) => ({ offset, utcMs: wallMs - offset * 60_000 }))
    .filter(({ offset, utcMs }) => offsetMinutes(utcMs, timeZone) === offset)
    .map(({ utcMs }) => utcMs)
    .sort((a, b) => a - b);

  if (candidates.length === 0) {
    throw new RangeError(`${date} ${time} does not exist in ${timeZone} (the clocks skip it).`);
  }

  return new Date(candidates[0]).toISOString().replace(/\.\d{3}Z$/, 'Z');
}

/**
 * UTC instant → the zone's wall clock: "2026-09-21T07:00:00Z" in Europe/Kyiv → { date: "2026-09-21", time: "10:00" }.
 *
 * @throws RangeError for an unparseable instant or an unknown zone.
 */
export function utcIsoToSiteWallTime(iso: string, timeZone: string): { date: string; time: string } {
  const utcMs = Date.parse(iso);
  if (Number.isNaN(utcMs)) {
    throw new RangeError(`Invalid instant: "${iso}"`);
  }
  const w = wallClock(utcMs, timeZone);
  return { date: `${w.year}-${w.month}-${w.day}`, time: `${w.hour}:${w.minute}` };
}

/**
 * A full "day month year" date in the given time zone/locale — e.g. "3 May 2026"
 * (or "May 3, 2026" for an en-US locale; the day/month/year ORDER is the
 * locale's own, only the granularity — no time, no offset, no weekday — is
 * fixed). Shared single source of truth for a "full date" anywhere in the
 * admin (a customer's "Customer since"/"Last booking", a booking's "created"
 * line, …) so they can't drift into different date styles from each other.
 *
 * Never shows a time, a `+00:00` offset, or a raw booking uuid (design
 * contract) — for an instant that also needs a time, format the time
 * separately (e.g. via `formatSiteTime` in bookingRowFormat.ts) and join the
 * two strings, rather than reaching for a combined-format option here.
 *
 * Returns "—" for an invalid/unparseable instant or an unknown time zone,
 * rather than throwing — callers render this directly in place of a date.
 */
export function formatSiteLongDate(iso: string, timeZone: string, locale: string): string {
  const utcMs = Date.parse(iso);
  if (Number.isNaN(utcMs)) return '—';
  try {
    return new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'long', year: 'numeric', timeZone }).format(utcMs);
  } catch {
    return '—';
  }
}
