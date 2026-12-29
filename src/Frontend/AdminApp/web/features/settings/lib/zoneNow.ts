// "It is 15:30 there now (UTC+3)" — the live example under the time zone field.
import type { PhpDateParts } from '@core/format/phpDate';

const OFFSET_RE = /^UTC([+-])(\d{1,2})(?:\.(\d+))?$/;

export interface ZoneNow {
  hour: number;
  minute: number;
  /** 'UTC+3', 'UTC+5:30', 'UTC+0'; '' when the zone is unknown. */
  offset: string;
}

/** Minutes east of UTC for a manual offset ('UTC+5.5' → 330), null for any other zone. */
function offsetMinutes(zone: string): number | null {
  const m = OFFSET_RE.exec(zone);
  if (!m) return null;
  const minutes = Number(m[2]) * 60 + Math.round(Number(`0.${m[3] ?? '0'}`) * 60);
  return m[1] === '-' ? -minutes : minutes;
}

function utcParts(d: Date): PhpDateParts {
  return {
    year: d.getUTCFullYear(),
    month: d.getUTCMonth() + 1,
    day: d.getUTCDate(),
    weekday: d.getUTCDay(),
    hour: d.getUTCHours(),
    minute: d.getUTCMinutes(),
  };
}

const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

/** The calendar date and clock in a zone now — the date preview's parts. An unknown zone reads as UTC. */
export function zoneDate(zone: string, now: Date): PhpDateParts {
  const offset = offsetMinutes(zone);
  if (offset !== null) return utcParts(new Date(now.getTime() + offset * 60_000));
  try {
    const parts = new Intl.DateTimeFormat('en-US', {
      timeZone: zone,
      year: 'numeric',
      month: 'numeric',
      day: 'numeric',
      weekday: 'short',
      hour: 'numeric',
      minute: 'numeric',
      hourCycle: 'h23',
    }).formatToParts(now);
    const part = (type: string): string => parts.find((p) => p.type === type)?.value ?? '';
    return {
      year: Number(part('year')),
      month: Number(part('month')),
      day: Number(part('day')),
      weekday: Math.max(0, WEEKDAYS.indexOf(part('weekday'))),
      hour: Number(part('hour')) % 24,
      minute: Number(part('minute')),
    };
  } catch {
    return utcParts(now);
  }
}

export function zoneNow(zone: string, now: Date): ZoneNow {
  const m = OFFSET_RE.exec(zone);
  if (m) {
    const hours = Number(m[2]);
    const minutes = Math.round(Number(`0.${m[3] ?? '0'}`) * 60);
    const zero = hours === 0 && minutes === 0;
    const sign = zero ? '+' : m[1];
    const total = (sign === '-' ? -1 : 1) * (hours * 60 + minutes);
    const shifted = new Date(now.getTime() + total * 60_000);
    const offset = `UTC${sign}${hours}${minutes ? `:${String(minutes).padStart(2, '0')}` : ''}`;
    return { hour: shifted.getUTCHours(), minute: shifted.getUTCMinutes(), offset };
  }
  try {
    const parts = new Intl.DateTimeFormat('en-US', {
      timeZone: zone,
      hour: 'numeric',
      minute: 'numeric',
      hourCycle: 'h23',
      timeZoneName: 'shortOffset',
    }).formatToParts(now);
    const part = (type: string): string => parts.find((p) => p.type === type)?.value ?? '';
    const offset = (part('timeZoneName') || 'GMT').replace('GMT', 'UTC').replace(/^UTC$/, 'UTC+0');
    return { hour: Number(part('hour')) % 24, minute: Number(part('minute')), offset };
  } catch {
    return { hour: now.getUTCHours(), minute: now.getUTCMinutes(), offset: '' };
  }
}
