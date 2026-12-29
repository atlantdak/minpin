// bookingTabs.ts — the tabs over the bookings list: Upcoming, To confirm, Unpaid, Past, All.
//
// A tab pins the "which bookings" filters (visit date, status, payment) and an order. Everything else
// (search, employee, location, amounts…) is kept when the tab changes and never unselects it.
import { __ } from '@wordpress/i18n';
import type { BookingFilterParams } from '../descriptor';
import { PRESET_FILTER_KEYS, SCHEDULED_STATUSES, TO_CONFIRM_STATUSES, isFilterSet, presetMatches, type PresetFields } from './bookingPresets';

export type BookingTabId = 'upcoming' | 'confirm' | 'unpaid' | 'past' | 'all';

export interface BookingTab {
  id: BookingTabId;
  label: string;
  fields: PresetFields;
  /** The natural order of the tab, used unless the URL names another one. */
  sort: { orderby: 'visit_start' | 'date_created_gmt'; order: 'asc' | 'desc' } | null;
  /** The list has nothing to show and only the tab narrows it. */
  empty: string;
}

/** The filters a tab owns. */
const TAB_KEYS: (keyof PresetFields)[] = ['when', 'slot_from', 'slot_to', 'status', 'payment_status'];

const SOONEST = { orderby: 'visit_start', order: 'asc' } as const;

/** A function, not a constant: the labels are translated when they are shown. */
export function bookingTabs(): BookingTab[] {
  return [
    {
      id: 'upcoming',
      label: __('Upcoming', 'minpin'),
      fields: { when: 'upcoming', status: SCHEDULED_STATUSES },
      sort: SOONEST,
      empty: __('No upcoming bookings', 'minpin'),
    },
    {
      id: 'confirm',
      label: __('To confirm', 'minpin'),
      fields: { status: TO_CONFIRM_STATUSES },
      sort: SOONEST,
      empty: __('Nothing to confirm', 'minpin'),
    },
    {
      id: 'unpaid',
      label: __('Unpaid', 'minpin'),
      // Money is still expected: a cancelled or missed visit is not a debt.
      fields: { payment_status: ['unpaid', 'partial'], status: [...SCHEDULED_STATUSES, 'completed'] },
      sort: SOONEST,
      empty: __('Everything is paid', 'minpin'),
    },
    {
      id: 'past',
      label: __('Past', 'minpin'),
      fields: { when: 'past' },
      sort: { orderby: 'visit_start', order: 'desc' },
      empty: __('No past bookings', 'minpin'),
    },
    { id: 'all', label: __('All', 'minpin'), fields: {}, sort: null, empty: __('No bookings yet', 'minpin') },
  ];
}

/** The tab the filters describe, or null when visit date, status or payment were chosen by hand. */
export function activeTab(params: BookingFilterParams): BookingTab | null {
  return bookingTabs().find((tab) =>
    presetMatches(tab.fields, params)
    && TAB_KEYS.every((key) => key in tab.fields || !isFilterSet(params, key))) ?? null;
}

/** The params without what the tab itself pins — what the viewer added on top of it. */
export function withoutTab(params: BookingFilterParams, tab: BookingTab | null): BookingFilterParams {
  if (!tab) return params;
  const rest = { ...params };
  for (const key of TAB_KEYS) delete rest[key];
  return rest;
}

/** The change that opens a tab: its own filters and order, nothing left of the previous one's. */
export function tabPatch(tab: BookingTab): Partial<BookingFilterParams> {
  const patch: Record<string, unknown> = { orderby: undefined, order: undefined };
  for (const key of PRESET_FILTER_KEYS) {
    if (TAB_KEYS.includes(key)) patch[key] = tab.fields[key];
  }
  return patch as Partial<BookingFilterParams>;
}
