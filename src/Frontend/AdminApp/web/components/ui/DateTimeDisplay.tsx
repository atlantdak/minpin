import { __, sprintf } from '@wordpress/i18n';

interface Props {
  value: string;            // ISO8601 UTC (e.g. "2026-06-15T14:00:00Z")
  mode: 'reservation' | 'audit';
  primaryTimezone: string;  // IANA; for audit = siteTimezone
  siteTimezone?: string;    // IANA; only used in reservation tooltip middle col
  locale?: string;          // from boot payload; default 'en-US'; aria-label only
}

/** Pad a number to 2 digits. */
function pad2(n: number): string {
  return String(n).padStart(2, '0');
}

/**
 * Format HH:mm in the given IANA timezone using 24h clock (en-GB + h23 guarantees
 * no am/pm output on any platform).
 */
function formatHHmm(date: Date, tz: string): string {
  try {
    const parts = new Intl.DateTimeFormat('en-GB', {
      hour: '2-digit',
      minute: '2-digit',
      hourCycle: 'h23',
      timeZone: tz,
    }).formatToParts(date);
    const h = parts.find((p) => p.type === 'hour')?.value ?? '00';
    const m = parts.find((p) => p.type === 'minute')?.value ?? '00';
    return `${h}:${m}`;
  } catch {
    return '??:??';
  }
}

/**
 * Format YYYY-MM-DD in the given IANA timezone.
 */
function formatDate(date: Date, tz: string): string {
  try {
    const parts = new Intl.DateTimeFormat('en-CA', {
      year: 'numeric',
      month: '2-digit',
      day: '2-digit',
      timeZone: tz,
    }).formatToParts(date);
    const y = parts.find((p) => p.type === 'year')?.value ?? '????';
    const mo = parts.find((p) => p.type === 'month')?.value ?? '??';
    const d = parts.find((p) => p.type === 'day')?.value ?? '??';
    return `${y}-${mo}-${d}`;
  } catch {
    return '????-??-??';
  }
}

/**
 * Get the short timezone abbreviation (e.g. "EDT", "CET") for a given IANA tz.
 */
function getTzAbbr(date: Date, tz: string): string {
  try {
    const parts = new Intl.DateTimeFormat('en-US', {
      timeZone: tz,
      timeZoneName: 'short',
    }).formatToParts(date);
    return parts.find((p) => p.type === 'timeZoneName')?.value ?? tz;
  } catch {
    return tz;
  }
}

/**
 * Get numeric UTC offset string for audit mode (e.g. "+02:00", "-05:00").
 * Uses longOffset (e.g. "GMT+02:00") and strips the "GMT" prefix.
 * Falls back to computing via getTimezoneOffset-equivalent for environments
 * that don't support longOffset.
 */
function getNumericOffset(date: Date, tz: string): string {
  try {
    const parts = new Intl.DateTimeFormat('en-US', {
      timeZone: tz,
      timeZoneName: 'longOffset',
    }).formatToParts(date);
    const raw = parts.find((p) => p.type === 'timeZoneName')?.value ?? '';
    if (raw.startsWith('GMT')) {
      const rest = raw.slice(3); // strip "GMT"
      if (rest === '') return '+00:00';
      return rest; // e.g. "+02:00" or "-05:00"
    }
  } catch {
    // fall through to manual calculation
  }

  // Fallback: calculate offset by comparing UTC to local representation
  try {
    const localStr = new Intl.DateTimeFormat('en-GB', {
      year: 'numeric',
      month: '2-digit',
      day: '2-digit',
      hour: '2-digit',
      minute: '2-digit',
      hourCycle: 'h23',
      timeZone: tz,
    }).format(date);
    // localStr = "15/06/2026, 10:00"  -- not useful for offset calculation.
    // Use a different approach: reconstruct the local time as a UTC date then diff.
    const dateParts = new Intl.DateTimeFormat('en-CA', {
      year: 'numeric',
      month: '2-digit',
      day: '2-digit',
      hour: '2-digit',
      minute: '2-digit',
      hourCycle: 'h23',
      timeZone: tz,
    }).formatToParts(date);
    const y = Number(dateParts.find((p) => p.type === 'year')?.value ?? 0);
    const mo = Number(dateParts.find((p) => p.type === 'month')?.value ?? 0);
    const d = Number(dateParts.find((p) => p.type === 'day')?.value ?? 0);
    const h = Number(dateParts.find((p) => p.type === 'hour')?.value ?? 0);
    const m = Number(dateParts.find((p) => p.type === 'minute')?.value ?? 0);
    const localAsUtc = Date.UTC(y, mo - 1, d, h, m, 0);
    const diffMs = localAsUtc - date.getTime();
    const diffMin = Math.round(diffMs / 60000);
    const sign = diffMin >= 0 ? '+' : '-';
    const absMins = Math.abs(diffMin);
    return `${sign}${pad2(Math.floor(absMins / 60))}:${pad2(absMins % 60)}`;
  } catch {
    return '+00:00';
  }
}

/**
 * Detect DST ambiguity for the browser's local timezone: check whether the same
 * local wall-clock time (HH:mm) appears for an adjacent hour-shifted instant.
 *
 * During a fall-back transition (e.g. America/New_York Nov 1 at 02:00 → 01:00),
 * two different UTC instants map to the same local HH:mm.  We detect this by
 * checking whether ±1h neighbours share the same formatted local string.
 *
 * In UTC environments (jsdom / CI) this will effectively never trigger.
 */
function isDstAmbiguous(utc: Date): boolean {
  try {
    const tz = Intl.DateTimeFormat().resolvedOptions().timeZone;
    const fmt = (d: Date) =>
      new Intl.DateTimeFormat('en-CA', {
        timeZone: tz,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
      }).format(d);
    const wall = fmt(utc);
    const prevHour = new Date(utc.getTime() - 3_600_000);
    const nextHour = new Date(utc.getTime() + 3_600_000);
    // Ambiguous = same local wall-clock appears at an adjacent hour (fall-back repeat)
    return fmt(prevHour) === wall || fmt(nextHour) === wall;
  } catch {
    return false;
  }
}

/**
 * DateTimeDisplay — dual-mode datetime formatter.
 *
 * reservation mode: HH:mm in primaryTimezone, subtext = (= HH:mm local), tooltip trio
 * audit mode: YYYY-MM-DD HH:mm ±HH:mm fixed format, tooltip = ISO UTC
 *
 * Both modes wrap in <time datetime="{iso}"> and carry aria-label for screen readers.
 * Invalid ISO strings → em-dash primary + "Invalid date" aria-label.
 */
export function DateTimeDisplay({
  value,
  mode,
  primaryTimezone,
  siteTimezone,
  locale = 'en-US',
}: Props) {
  const date = new Date(value);
  const isInvalid = isNaN(date.getTime());

  if (isInvalid) {
    return (
      <time
        className="minpin-dt-invalid"
        dateTime={value}
        title="—"
        aria-label={__('Invalid date', 'minpin')}
      >
        {'—'}
      </time>
    );
  }

  // ── audit mode ────────────────────────────────────────────────────────────
  if (mode === 'audit') {
    const dateStr = formatDate(date, primaryTimezone);
    const timeStr = formatHHmm(date, primaryTimezone);
    const offset = getNumericOffset(date, primaryTimezone);
    const primary = `${dateStr} ${timeStr} ${offset}`;

    let ariaLabel = primary;
    try {
      ariaLabel = new Intl.DateTimeFormat(locale, {
        dateStyle: 'long',
        timeStyle: 'short',
        timeZone: primaryTimezone,
      }).format(date);
    } catch {
      // keep primary as fallback
    }

    return (
      <time
        className="minpin-dt-audit"
        dateTime={value}
        title={value}
        aria-label={ariaLabel}
      >
        {primary}
      </time>
    );
  }

  // ── reservation mode ──────────────────────────────────────────────────────
  const primaryTime = formatHHmm(date, primaryTimezone);
  const localTz = Intl.DateTimeFormat().resolvedOptions().timeZone;
  const localTime = formatHHmm(date, localTz);
  const tzAbbr = getTzAbbr(date, primaryTimezone);
  const primaryDate = formatDate(date, primaryTimezone);

  const ambiguous = isDstAmbiguous(date);
  const subtextTime = ambiguous ? `${localTime}*` : localTime;
  const subtext = `(= ${sprintf(/* translators: %s: time. */ __('%s local', 'minpin'), subtextTime)})`;

  // Tooltip trio per spec §8.2:
  // "YYYY-MM-DD HH:mm TZ (reservation tz) / HH:mm (site tz) / HH:mm (local)"
  const col1 = `${primaryDate} ${primaryTime} ${tzAbbr} (${__('time zone of the visit', 'minpin')})`;
  const col2 = `${siteTimezone ? formatHHmm(date, siteTimezone) : primaryTime} (${__('time zone of the site', 'minpin')})`;
  const col3 = `${localTime} (${__('your time', 'minpin')})`;
  let tooltip = `${col1} / ${col2} / ${col3}`;
  if (ambiguous) {
    tooltip += ` — ${__('the clocks change at this hour; winter time is shown', 'minpin')}`;
  }

  let ariaLabel = `${primaryTime} ${primaryTimezone}`;
  try {
    ariaLabel = new Intl.DateTimeFormat(locale, {
      dateStyle: 'long',
      timeStyle: 'short',
      timeZone: primaryTimezone,
    }).format(date);
  } catch {
    // keep fallback
  }

  return (
    <time
      className="minpin-dt-reservation"
      dateTime={value}
      title={tooltip}
      aria-label={ariaLabel}
    >
      <strong>{primaryTime}</strong>
      <small>{subtext}</small>
    </time>
  );
}
