import { __ } from '@core/i18n';

/**
 * A subset of PHP date() — enough for every WordPress date/time preset and the
 * common custom formats — so the settings screen can show a live example of a
 * format before it is saved. The real output comes from WordPress after the save.
 */
export interface PhpDateParts {
  year: number;
  /** 1–12 */
  month: number;
  day: number;
  /** 0 = Sunday … 6 = Saturday */
  weekday: number;
  /** 0–23 */
  hour: number;
  minute: number;
}

// Called, not constants: the translations arrive after this file is read. The names stand in a date
// ("25 December"), so a language that bends them needs that form.
const months = (): string[] => [
  __('January', 'minpin'), __('February', 'minpin'), __('March', 'minpin'), __('April', 'minpin'),
  __('May', 'minpin'), __('June', 'minpin'), __('July', 'minpin'), __('August', 'minpin'),
  __('September', 'minpin'), __('October', 'minpin'), __('November', 'minpin'), __('December', 'minpin'),
];
const days = (): string[] => [
  __('Sunday', 'minpin'), __('Monday', 'minpin'), __('Tuesday', 'minpin'), __('Wednesday', 'minpin'),
  __('Thursday', 'minpin'), __('Friday', 'minpin'), __('Saturday', 'minpin'),
];

const pad = (n: number): string => String(n).padStart(2, '0');

function ordinal(n: number): string {
  if (n % 100 >= 11 && n % 100 <= 13) return 'th';
  switch (n % 10) {
    case 1: return 'st';
    case 2: return 'nd';
    case 3: return 'rd';
    default: return 'th';
  }
}

export function formatPhpDate(format: string, t: PhpDateParts): string {
  const h12 = t.hour % 12 || 12;
  const month = months()[t.month - 1] ?? '';
  const day = days()[t.weekday] ?? '';
  let out = '';
  for (let i = 0; i < format.length; i++) {
    const c = format[i];
    if (c === '\\') {
      i++;
      out += format[i] ?? '';
      continue;
    }
    switch (c) {
      case 'd': out += pad(t.day); break;
      case 'j': out += String(t.day); break;
      case 'D': out += day.slice(0, 3); break;
      case 'l': out += day; break;
      case 'S': out += ordinal(t.day); break;
      case 'm': out += pad(t.month); break;
      case 'n': out += String(t.month); break;
      case 'M': out += month.slice(0, 3); break;
      case 'F': out += month; break;
      case 'Y': out += String(t.year); break;
      case 'y': out += String(t.year).slice(-2); break;
      case 'a': out += t.hour < 12 ? __('am', 'minpin') : __('pm', 'minpin'); break;
      case 'A': out += t.hour < 12 ? __('AM', 'minpin') : __('PM', 'minpin'); break;
      case 'g': out += String(h12); break;
      case 'G': out += String(t.hour); break;
      case 'h': out += pad(h12); break;
      case 'H': out += pad(t.hour); break;
      case 'i': out += pad(t.minute); break;
      case 's': out += '00'; break;
      default: out += c;
    }
  }
  return out;
}
