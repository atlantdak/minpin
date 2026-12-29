// src/Frontend/AdminApp/web/features/bookings/filters/bookingPresets.ts
//
// The filter model behind the bookings toolbar: the suggested views, when a
// view describes the list exactly (Views menu), the applied-filter chips
// (one per group), the Filters badge number, and the empty-state sentence.
//
// Pure — no React, no network — exercised directly in bookingPresets.test.ts.
import { __, sprintf } from '@wordpress/i18n';
import { BOOKING_STATUS_META, type BookingStatus, type PaymentFilterStatus } from '@core/schemas/booking.schema';
import { applyPosition } from '@core/format/money';
import { ORIGIN_LABELS } from '../bookingCancellation';
import type { BookingFilterParams } from '../descriptor';
import type { BookingWhen } from './bookingDateRange';

/** Statuses of a visit that is still going to happen. */
export const SCHEDULED_STATUSES: BookingStatus[] = ['confirmed', 'pending', 'on-hold'];

/**
 * The visits of a day, those already over included: what "today" counts everywhere — the "Today's
 * schedule" view, the Overview tile (server: OverviewReportService::ON_THE_DAY) and the "N today"
 * in the Bookings header. Cancelled visits are left out: a day with ten cancellations and no
 * visits is an empty day.
 */
export const ON_THE_DAY_STATUSES: BookingStatus[] = [...SCHEDULED_STATUSES, 'completed', 'no-show'];

/** Bookings that wait for the staff (server: OverviewReportService::TO_CONFIRM); on hold: to be paid without the site. */
export const TO_CONFIRM_STATUSES: BookingStatus[] = ['pending', 'on-hold'];

/** The subset of BookingFilterParams a view (suggested or saved) can pin. */
export type PresetFields = Partial<
  Pick<
    BookingFilterParams,
    | 'when'
    | 'status'
    | 'payment_status'
    | 'origin'
    | 'search'
    | 'employee_id'
    | 'location_id'
    | 'service_id'
    | 'min_total'
    | 'max_total'
    | 'slot_from'
    | 'slot_to'
  >
>;

export interface BookingPreset {
  id: string;
  label: string;
  fields: PresetFields;
  /** A suggested view's second line in the Views menu. */
  description?: string;
  /** True for a user-saved view; false/undefined for a suggested one. */
  saved?: boolean;
}

/** Every field a view can store, in display order (saving a view, matching one, the empty state's "Remove"). */
export const PRESET_FILTER_KEYS: (keyof PresetFields)[] = [
  'when',
  'slot_from',
  'slot_to',
  'status',
  'payment_status',
  'origin',
  'employee_id',
  'location_id',
  'service_id',
  'min_total',
  'max_total',
  'search',
];

/**
 * Filters the URL can carry that no view holds — hand-edited URLs and links from other screens.
 * The page's hasFilter counts them, so they get chips too.
 */
export const EXTRA_FILTER_KEYS = ['customer_id', 'coupon_code', 'after', 'before'] as const;
export type ExtraFilterKey = (typeof EXTRA_FILTER_KEYS)[number];

/** Any filter key the URL can carry (search included). */
export type FilterKey = keyof PresetFields | ExtraFilterKey;

/** Optional lookups for turning ids into names; a missing entry falls back to `#<id>`. */
export interface FieldLabelsCtx {
  employees?: { id: number; label: string }[];
  locations?: { id: number; label: string }[];
  services?: { id: number; label: string }[];
  /** Currency symbol shown with amounts ("$10"); none when empty. */
  currency?: string;
  /** Where the symbol goes — the site setting: before | after | before_with_space | after_with_space. */
  currencyPosition?: string;
}

const WHEN_LABELS: Record<BookingWhen, string> = {
  upcoming: __('Upcoming', 'minpin'),
  today: __('Today', 'minpin'),
  tomorrow: __('Tomorrow', 'minpin'),
  next7: __('Next 7 days', 'minpin'),
  past: __('Already passed', 'minpin'),
};

const PAYMENT_STATUS_LABELS: Record<PaymentFilterStatus, string> = {
  unpaid: __('Unpaid', 'minpin'),
  partial: __('Partially paid', 'minpin'),
  paid: __('Paid', 'minpin'),
  partially_refunded: __('Partially refunded', 'minpin'),
  refunded: __('Refunded', 'minpin'),
};

const PAYMENT_ADJECTIVES: Record<PaymentFilterStatus, string> = {
  unpaid: __('unpaid', 'minpin'),
  partial: __('partially paid', 'minpin'),
  paid: __('paid', 'minpin'),
  partially_refunded: __('partially refunded', 'minpin'),
  refunded: __('refunded', 'minpin'),
};

/**
 * The three suggested views of the Views menu. A function (not a module-level
 * constant) so labels are translated at call time rather than frozen at module load.
 */
export function builtinPresets(): BookingPreset[] {
  return [
    {
      id: 'today',
      label: __("Today's schedule", 'minpin'),
      description: __('Today, without cancelled', 'minpin'),
      fields: { when: 'today', status: ON_THE_DAY_STATUSES },
    },
    {
      id: 'tomorrow',
      label: __("Tomorrow's schedule", 'minpin'),
      description: __('Tomorrow, without cancelled', 'minpin'),
      fields: { when: 'tomorrow', status: SCHEDULED_STATUSES },
    },
    {
      id: 'past_due',
      label: __('Past due', 'minpin'),
      description: __('Visit passed, still pending or confirmed', 'minpin'),
      fields: { when: 'past', status: ['confirmed', 'pending'] },
    },
  ];
}

/** Non-empty per the value's shape: arrays need at least one element, strings must have non-whitespace content. */
function hasValue(value: unknown): boolean {
  if (value === undefined || value === null) return false;
  if (Array.isArray(value)) return value.length > 0;
  if (typeof value === 'string') return value.trim() !== '';
  return true;
}

/** Non-empty per the field's shape: arrays need at least one element, strings must have non-whitespace content. */
export function isFilterSet(params: BookingFilterParams, key: keyof PresetFields): boolean {
  return hasValue(params[key]);
}

/** Every filter key set in params — view keys first (PRESET_FILTER_KEYS order), then the extra ones. */
export function activeFilterKeys(params: BookingFilterParams): FilterKey[] {
  return [
    ...PRESET_FILTER_KEYS.filter((key) => isFilterSet(params, key)),
    ...EXTRA_FILTER_KEYS.filter((key) => hasValue(params[key])),
  ];
}

function extraKeyLabel(key: ExtraFilterKey): string {
  switch (key) {
    case 'customer_id':
      return __('Customer', 'minpin');
    case 'coupon_code':
      return __('Coupon', 'minpin');
    case 'after':
      return __('Created after', 'minpin');
    case 'before':
      return __('Created before', 'minpin');
  }
}

/** A single-or-array filter value as an array, preserving whatever order it was given in (no sorting). */
function valuesInOrder<T extends string>(value: T | T[] | undefined): T[] {
  if (value === undefined) return [];
  return Array.isArray(value) ? value : [value];
}

/** A single-or-array filter value as a *sorted copy*, for set-equality comparisons. */
function valuesAsSet<T extends string>(value: T | T[] | undefined): T[] | undefined {
  if (value === undefined) return undefined;
  return valuesInOrder(value).slice().sort();
}

/**
 * Set-equality for a field that can be a single value or an array of values
 * (status, payment_status): order-independent, and a bare string equals a
 * one-element array with the same value (e.g. ['paid'] === 'paid').
 */
function sameValueSets<T extends string>(a: T | T[] | undefined, b: T | T[] | undefined): boolean {
  const setA = valuesAsSet(a);
  const setB = valuesAsSet(b);
  if (!setA || !setB) return setA === setB;
  return setA.length === setB.length && setA.every((value, i) => value === setB[i]);
}

/** `status` as an array, preserving whatever order it was given in (no sorting). */
function statusesInOrder(value: BookingFilterParams['status']): BookingStatus[] {
  return valuesInOrder(value);
}

function sameStatuses(a: BookingFilterParams['status'], b: BookingFilterParams['status']): boolean {
  return sameValueSets(a, b);
}

/** `payment_status` as an array, preserving whatever order it was given in (no sorting). */
function paymentStatusesInOrder(value: BookingFilterParams['payment_status']): PaymentFilterStatus[] {
  return valuesInOrder(value);
}

function samePaymentStatuses(
  a: BookingFilterParams['payment_status'],
  b: BookingFilterParams['payment_status'],
): boolean {
  return sameValueSets(a, b);
}

/**
 * True when every field the view pins equals the corresponding param.
 * `status` and `payment_status` are compared as sets (order-independent; a
 * single string value equals a one-element array with the same value);
 * every other field is compared by strict equality.
 */
export function presetMatches(fields: PresetFields, params: BookingFilterParams): boolean {
  return (Object.keys(fields) as (keyof PresetFields)[]).every((key) => {
    if (key === 'status') return sameStatuses(fields.status, params.status);
    if (key === 'payment_status') return samePaymentStatuses(fields.payment_status, params.payment_status);
    if (key === 'origin') return sameValueSets(fields.origin, params.origin);
    return fields[key] === params[key];
  });
}

/**
 * A view describes the list exactly: every field it pins matches (presetMatches) and no other
 * filter — another view key, an extra key or search — is set. A view that pins nothing never
 * matches ("All bookings" covers the unfiltered list).
 */
export function viewMatchesExactly(fields: PresetFields, params: BookingFilterParams): boolean {
  const viewKeys = PRESET_FILTER_KEYS.filter((key) => hasValue(fields[key]));
  if (viewKeys.length === 0) return false;
  const pinned: Record<string, unknown> = {};
  for (const key of viewKeys) pinned[key] = fields[key];
  if (!presetMatches(pinned as PresetFields, params)) return false;
  const setKeys = activeFilterKeys(params);
  return setKeys.length === viewKeys.length && setKeys.every((key) => (viewKeys as FilterKey[]).includes(key));
}

/**
 * The params patch to merge in when applying a view — copies exactly the
 * view's keys (arrays are copied, not aliased).
 */
export function presetPatch(fields: PresetFields): Partial<BookingFilterParams> {
  const patch: Record<string, unknown> = {};
  for (const key of PRESET_FILTER_KEYS) {
    if (!(key in fields)) continue;
    const value = fields[key];
    patch[key] = Array.isArray(value) ? [...value] : value;
  }
  return patch as Partial<BookingFilterParams>;
}

function entityLabel(id: number | undefined, list: { id: number; label: string }[] | undefined): string {
  if (id === undefined) return '';
  const found = list?.find((entity) => entity.id === id);
  return found ? found.label : `#${id}`;
}

// ─── Applied chips (toolbar, desktop) ─────────────────────────────────────────

/** One applied-filter chip: "<keyLabel>: <valueLabel>"; its × clears `keys`. */
export interface AppliedChipGroup {
  /** Stable per group ('date', 'status', 'payment', …) — the chip's key. */
  id: string;
  keyLabel: string;
  valueLabel: string;
  keys: FilterKey[];
}

export interface AppliedChipsCtx extends FieldLabelsCtx {
  /** BCP 47 locale for a custom range's dates ("14 Sep"); defaults to en-US. */
  locale?: string;
  /**
   * Name every status/payment value instead of "N selected" after two. The toolbar chips stay
   * short; the Save-as-view summary lists them all, so the admin sees what the view will hold.
   */
  fullLists?: boolean;
}

/**
 * "14 Sep" for a date-only "YYYY-MM-DD": the day number and the locale's short month name. The
 * value is a calendar date, not an instant, so the month is read in UTC — the day never shifts
 * with the browser's zone.
 */
function shortDate(date: string, locale: string): string {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(date);
  if (!match) return date;
  const day = new Date(Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3])));
  let month: string;
  try {
    month = new Intl.DateTimeFormat(locale, { month: 'short', timeZone: 'UTC' }).format(day);
  } catch {
    return date;
  }
  /* translators: a short date, e.g. "14 Sep". 1: day of the month, 2: short month name */
  return sprintf(__('%1$d %2$s', 'minpin'), Number(match[3]), month);
}

/** Up to two names joined, else "%d selected" — or every name when `full` is set. */
function listLabel<T extends string>(values: T[], label: (value: T) => string, full = false): string {
  return full || values.length <= 2 ? values.map(label).join(', ') : sprintf(__('%d selected', 'minpin'), values.length);
}

/**
 * The toolbar's applied chips: one per group — Visit date, Status, Payment, Employee, Location,
 * Service, Amount — then one per extra filter (Customer, Coupon, Created after/before). Search is
 * never a chip (the search field shows it).
 */
export function appliedChipGroups(params: BookingFilterParams, ctx: AppliedChipsCtx = {}): AppliedChipGroup[] {
  const groups: AppliedChipGroup[] = [];
  const locale = ctx.locale ?? 'en-US';
  // Same symbol placement as MoneyDisplay (formatMoney's rule); the typed amount itself is kept as is.
  const money = (value: string) =>
    ctx.currency ? applyPosition(ctx.currency, value, ctx.currencyPosition ?? 'before') : value;

  const dateKeys: FilterKey[] = ['when', 'slot_from', 'slot_to'];
  if (isFilterSet(params, 'when') && params.when) {
    groups.push({ id: 'date', keyLabel: __('Visit date', 'minpin'), valueLabel: WHEN_LABELS[params.when], keys: dateKeys });
  } else if (isFilterSet(params, 'slot_from') || isFilterSet(params, 'slot_to')) {
    const from = isFilterSet(params, 'slot_from') ? shortDate(params.slot_from ?? '', locale) : '';
    const to = isFilterSet(params, 'slot_to') ? shortDate(params.slot_to ?? '', locale) : '';
    let valueLabel: string;
    if (from && to) {
      /* translators: a date range, e.g. "14 Sep – 20 Sep" */
      valueLabel = sprintf(__('%1$s – %2$s', 'minpin'), from, to);
    } else if (from) {
      valueLabel = sprintf(__('from %s', 'minpin'), from);
    } else {
      valueLabel = sprintf(__('until %s', 'minpin'), to);
    }
    groups.push({ id: 'date', keyLabel: __('Visit date', 'minpin'), valueLabel, keys: dateKeys });
  }

  if (isFilterSet(params, 'status')) {
    groups.push({
      id: 'status',
      keyLabel: __('Status', 'minpin'),
      valueLabel: listLabel(statusesInOrder(params.status), (status) => BOOKING_STATUS_META[status].label, ctx.fullLists),
      keys: ['status'],
    });
  }

  if (isFilterSet(params, 'payment_status')) {
    groups.push({
      id: 'payment',
      keyLabel: __('Payment', 'minpin'),
      valueLabel: listLabel(
        paymentStatusesInOrder(params.payment_status),
        (status) => PAYMENT_STATUS_LABELS[status],
        ctx.fullLists,
      ),
      keys: ['payment_status'],
    });
  }

  if (isFilterSet(params, 'origin')) {
    groups.push({
      id: 'origin',
      keyLabel: __('Source', 'minpin'),
      valueLabel: listLabel(valuesInOrder(params.origin), (origin) => ORIGIN_LABELS[origin], ctx.fullLists),
      keys: ['origin'],
    });
  }

  if (isFilterSet(params, 'employee_id')) {
    groups.push({
      id: 'employee',
      keyLabel: __('Employee', 'minpin'),
      valueLabel: entityLabel(params.employee_id, ctx.employees),
      keys: ['employee_id'],
    });
  }

  if (isFilterSet(params, 'location_id')) {
    groups.push({
      id: 'location',
      keyLabel: __('Location', 'minpin'),
      valueLabel: entityLabel(params.location_id, ctx.locations),
      keys: ['location_id'],
    });
  }

  if (isFilterSet(params, 'service_id')) {
    groups.push({
      id: 'service',
      keyLabel: __('Service', 'minpin'),
      valueLabel: entityLabel(params.service_id, ctx.services),
      keys: ['service_id'],
    });
  }

  const hasMin = isFilterSet(params, 'min_total');
  const hasMax = isFilterSet(params, 'max_total');
  if (hasMin || hasMax) {
    let valueLabel: string;
    if (hasMin && hasMax) {
      valueLabel = sprintf(__('%1$s – %2$s', 'minpin'), money(params.min_total ?? ''), money(params.max_total ?? ''));
    } else if (hasMin) {
      valueLabel = sprintf(__('from %s', 'minpin'), money(params.min_total ?? ''));
    } else {
      valueLabel = sprintf(__('up to %s', 'minpin'), money(params.max_total ?? ''));
    }
    groups.push({ id: 'amount', keyLabel: __('Amount', 'minpin'), valueLabel, keys: ['min_total', 'max_total'] });
  }

  for (const key of EXTRA_FILTER_KEYS) {
    const value = params[key];
    if (!hasValue(value)) continue;
    groups.push({
      id: key,
      keyLabel: extraKeyLabel(key),
      valueLabel: typeof value === 'number' ? `#${value}` : String(value).trim(),
      keys: [key],
    });
  }

  return groups;
}

/**
 * What a saved view holds, labelled exactly like the applied chips: the chip groups a view can
 * store (coupon, customer and created dates can't be saved), then search — never a chip,
 * but kept by a view. One source for the Save-as-view summary, its suggested name and the empty
 * state's "Remove “<label>”", so a date range reads "Visit date: 14 Sep – 20 Sep" everywhere.
 */
export function viewSummaryGroups(params: BookingFilterParams, ctx: AppliedChipsCtx = {}): AppliedChipGroup[] {
  const storable = PRESET_FILTER_KEYS as FilterKey[];
  const groups = appliedChipGroups(params, { ...ctx, fullLists: true }).filter((group) =>
    group.keys.every((key) => storable.includes(key)),
  );
  if (isFilterSet(params, 'search')) {
    groups.push({
      id: 'search',
      keyLabel: __('Search', 'minpin'),
      valueLabel: sprintf(__('“%s”', 'minpin'), (params.search ?? '').trim()),
      keys: ['search'],
    });
  }
  return groups;
}

/**
 * The Filters button/header badge number: how many
 * individual VALUES are chosen, not how many fields are set. A visit-date
 * group (`when`, or a custom `slot_from`/`slot_to` range) counts once; every
 * selected status and every selected payment status counts on its own; an
 * amount range (min_total and/or max_total) counts once; every other set field
 * (employee_id, location_id, service_id, and EXTRA_FILTER_KEYS —
 * customer_id, coupon_code, after, before) counts once. `search` is never
 * counted.
 */
export function countFilterValues(params: BookingFilterParams): number {
  let count = 0;

  if (isFilterSet(params, 'when') || isFilterSet(params, 'slot_from') || isFilterSet(params, 'slot_to')) {
    count += 1;
  }

  count += statusesInOrder(params.status).length;

  const paymentStatus = params.payment_status;
  if (Array.isArray(paymentStatus)) {
    count += paymentStatus.length;
  } else if (hasValue(paymentStatus)) {
    count += 1;
  }

  count += valuesInOrder(params.origin).length;

  if (isFilterSet(params, 'employee_id')) count += 1;
  if (isFilterSet(params, 'location_id')) count += 1;
  if (isFilterSet(params, 'service_id')) count += 1;
  if (isFilterSet(params, 'min_total') || isFilterSet(params, 'max_total')) count += 1;

  for (const key of EXTRA_FILTER_KEYS) {
    if (hasValue(params[key])) count += 1;
  }

  return count;
}

function joinOr(words: string[]): string {
  if (words.length === 0) return '';
  if (words.length === 1) return words[0];
  return `${words.slice(0, -1).join(', ')} ${__('or', 'minpin')} ${words[words.length - 1]}`;
}

/** "for today" / "for tomorrow" / "in the next 7 days" / "whose visit time has already passed" / "from D" / "until D". */
function describeDate(params: BookingFilterParams): string {
  if (params.when === 'upcoming') return __('from today on', 'minpin');
  if (params.when === 'today') return __('for today', 'minpin');
  if (params.when === 'tomorrow') return __('for tomorrow', 'minpin');
  if (params.when === 'next7') return __('in the next 7 days', 'minpin');
  if (params.when === 'past') return __('whose visit time has already passed', 'minpin');

  const parts: string[] = [];
  if (isFilterSet(params, 'slot_from')) parts.push(sprintf(__('from %s', 'minpin'), params.slot_from));
  if (isFilterSet(params, 'slot_to')) parts.push(sprintf(__('until %s', 'minpin'), params.slot_to));
  return parts.join(' ');
}

/** "from 50 to 90" / "from 50" / "up to 90" — no currency symbol (values are already decimal strings). */
function describeAmount(params: BookingFilterParams): string {
  const hasMin = isFilterSet(params, 'min_total');
  const hasMax = isFilterSet(params, 'max_total');
  if (hasMin && hasMax) return sprintf(__('from %1$s to %2$s', 'minpin'), params.min_total, params.max_total);
  if (hasMin) return sprintf(__('from %s', 'minpin'), params.min_total);
  if (hasMax) return sprintf(__('up to %s', 'minpin'), params.max_total);
  return '';
}

/**
 * Plain-text empty-state sentence naming every active filter, e.g.
 * "There are no partially paid confirmed, pending or on hold bookings for tomorrow."
 */
export function describeNoResults(params: BookingFilterParams, ctx: FieldLabelsCtx = {}): string {
  const bits: string[] = [];
  const paymentStatuses = paymentStatusesInOrder(params.payment_status);
  if (paymentStatuses.length) {
    bits.push(joinOr(paymentStatuses.map((status) => PAYMENT_ADJECTIVES[status])));
  }

  const statuses = statusesInOrder(params.status);
  if (statuses.length) {
    bits.push(joinOr(statuses.map((status) => BOOKING_STATUS_META[status].label.toLowerCase())));
  }

  let sentence = bits.length
    ? sprintf(__('There are no %s bookings', 'minpin'), bits.join(' '))
    : __('There are no bookings', 'minpin');

  const dateFragment = describeDate(params);
  if (dateFragment) sentence += ` ${dateFragment}`;

  if (isFilterSet(params, 'service_id')) {
    /* translators: %s: service name. */
    sentence += ` ${sprintf(__('for %s', 'minpin'), entityLabel(params.service_id, ctx.services))}`;
  }
  if (isFilterSet(params, 'employee_id')) {
    sentence += ` ${sprintf(__('with %s', 'minpin'), entityLabel(params.employee_id, ctx.employees))}`;
  }
  if (isFilterSet(params, 'location_id')) {
    sentence += ` ${sprintf(__('at %s', 'minpin'), entityLabel(params.location_id, ctx.locations))}`;
  }
  if (hasValue(params.customer_id)) {
    sentence += ` ${sprintf(__('for customer #%d', 'minpin'), params.customer_id)}`;
  }

  if (isFilterSet(params, 'origin')) {
    /* translators: %s: where the bookings came from, e.g. "Booking form or API". */
    sentence += ` ${sprintf(__('with the source “%s”', 'minpin'), joinOr(valuesInOrder(params.origin).map((origin) => ORIGIN_LABELS[origin])))}`;
  }

  const amountFragment = describeAmount(params);
  if (amountFragment) sentence += ` ${amountFragment}`;

  if (isFilterSet(params, 'search')) {
    sentence += ` ${sprintf(__('matching “%s”', 'minpin'), (params.search ?? '').trim())}`;
  }
  if (hasValue(params.coupon_code)) {
    sentence += ` ${sprintf(__('with coupon “%s”', 'minpin'), (params.coupon_code ?? '').trim())}`;
  }
  if (hasValue(params.after)) {
    sentence += ` ${sprintf(__('created after %s', 'minpin'), (params.after ?? '').trim())}`;
  }
  if (hasValue(params.before)) {
    sentence += ` ${sprintf(__('created before %s', 'minpin'), (params.before ?? '').trim())}`;
  }

  return `${sentence}.`;
}
