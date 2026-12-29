/**
 * A date of birth is typed in three parts, because a calendar is a long way back to 1970. The answer
 * is "year-month-day" as typed so far, "1990-5-"; isoDate() makes the finished date of it. The same
 * for the booking form and the admin.
 */
export type DatePart = 'day' | 'month' | 'year';
export type DateParts = Record<DatePart, string>;

/** For the autofill of the browser. */
export const AUTOFILL: Record<DatePart, string> = { day: 'bday-day', month: 'bday-month', year: 'bday-year' };

export function partsOf(answer: unknown): DateParts {
  const [year = '', month = '', day = ''] = typeof answer === 'string' ? answer.split('-') : [];
  return { year, month, day };
}

/** '' when nothing is left. */
export function withPart(answer: unknown, part: DatePart, value: string): string {
  const parts = partsOf(answer);
  parts[part] = value.replace(/\D/g, '').slice(0, part === 'year' ? 4 : 2);
  const { year, month, day } = parts;
  return year || month || day ? `${year}-${month}-${day}` : '';
}

/** "1990-05-07"; null while it is not a real day from 1900 to today. */
export function isoDate(answer: unknown): string | null {
  const { year, month, day } = partsOf(answer);
  if (!/^\d{4}$/.test(year) || !month || !day) return null;
  const iso = `${year}-${month.padStart(2, '0')}-${day.padStart(2, '0')}`;
  const date = new Date(`${iso}T00:00:00Z`);
  const real = !Number.isNaN(date.getTime()) && date.toISOString().slice(0, 10) === iso;
  return real && iso >= '1900-01-01' && date.getTime() <= Date.now() ? iso : null;
}

/** The parts as people of this language write them. */
export function partOrder(locale?: string): DatePart[] {
  const parts = new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'numeric', year: 'numeric' }).formatToParts(0);
  return parts.map(({ type }) => type).filter((type): type is DatePart => type === 'day' || type === 'month' || type === 'year');
}

/** Names of the months from January; value "1" to "12". */
export function months(locale?: string): { value: string; label: string }[] {
  const name = new Intl.DateTimeFormat(locale, { month: 'long', timeZone: 'UTC' });
  return Array.from({ length: 12 }, (_, i) => ({ value: String(i + 1), label: name.format(Date.UTC(2024, i, 1)) }));
}
