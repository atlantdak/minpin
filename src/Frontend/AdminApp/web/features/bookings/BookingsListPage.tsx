// src/Frontend/AdminApp/web/features/bookings/BookingsListPage.tsx
//
// BookingsListPage — URL-connected container for BookingsList.
//
// Responsibilities:
//  - Reads route params (Record<string,string>) and parses into BookingFilterParams.
//  - Handles comma-serialized status array (status=confirmed,pending → ['confirmed','pending']).
//  - Provides updateParams() helper that merges patches, resets page, serializes to URL.
//  - Wires BookingsList + the one-row toolbar (search, Filters, Sort, applied chips, Views) + the
//    Save-as-view dialog (round 2 Task 6).
//
// Deviations from plan sketch (preserved as TODOs):
//  - per_page preference: TODO(5b-3c): read per_page from preferences when bookingsPerPage
//    is added to preferences schema.
//
import React from 'react';
import { useRoute, useSetRoute } from '@web/router/RouterProvider';
import { useOptionalBootPayload } from '@web/providers/BootProvider';
import { useBookingCapabilities } from '@web/capabilities/useBookingCapabilities';
import { useDirtyNavigation } from '@web/providers/DirtyNavigationContext';
import { BookingsListParamsSchema, type BookingFilterParams } from './descriptor';
import { siteToday, toBookingRequestParams, whenRange } from './filters/bookingDateRange';
import { BookingsList } from './BookingsList';
import { useBookings, useUpdateBooking as useUpdateBookingById } from '@/features/bookings/booking-queries';
import { Pagination } from '@web/components/patterns/Pagination';
import { PageHeader } from '@web/components/layout/PageHeader';
import { AppliedChips } from './filters/AppliedChips';
import { ViewsMenu } from './filters/ViewsMenu';
import { SaveViewDialog, VIEW_NAME_MAX } from './filters/SaveViewDialog';
import {
  PRESET_FILTER_KEYS,
  activeFilterKeys,
  appliedChipGroups,
  builtinPresets,
  countFilterValues,
  describeNoResults,
  isFilterSet,
  presetPatch,
  SCHEDULED_STATUSES,
  viewMatchesExactly,
  viewSummaryGroups,
  type AppliedChipsCtx,
  type BookingPreset,
  type FilterKey,
  type PresetFields,
} from './filters/bookingPresets';
import { useEmployees } from '@web/features/employees/employee-queries';
import { useLocations } from '@web/features/locations/location-queries';
import { useServices } from '@web/features/services/service-queries';
import { activeTab, bookingTabs, tabPatch, withoutTab, type BookingTab } from './filters/bookingTabs';
import { Segmented } from '@web/components/ui/Segmented';
import { BookingsViewSwitch } from './calendar/BookingsViewSwitch';
import { useMediaQuery } from '@web/hooks/useMediaQuery';
import { mayOpen } from '@web/capabilities/useCanOpenModule';
import { useSavedViews, MAX_SAVED_VIEWS, type SavedView } from './hooks/useSavedViews';
import { BookingsSearchField } from './filters/BookingsSearchField';
import { FiltersControl } from './filters/FiltersControl';
import { SortMenu, resolveActiveSort } from './filters/SortMenu';
import { IconDownload, IconPlus } from '@web/components/ui/Icons';
import { useRestClient } from '@web/providers/RestClientProvider';
import { useCsvExport } from '@web/files/useCsvExport';
import { exportBookingsCsv } from './exportBookings';
import { BatchActionsBar, type BulkStatusTarget } from './BatchActionsBar';
import { useBookingSelection } from './hooks/useBookingSelection';
import { CancelReasonFields, NO_REASON, givenReason } from './CancelReasonFields';
import { useBatchAction } from './hooks/useBatchAction';
import { BOOKING_TRANSITIONS, BOOKING_STATUS_META, type BookingStatus, type CancellationInput } from '@core/schemas/booking.schema';
import { useOptionalAppNotices } from '@web/providers/NoticesProvider';
import { ConfirmDialog } from '@web/components/feedback/ConfirmDialog';
import { useBreakOverlapConfirmation } from './useBreakOverlapConfirmation';
import { statusChangeErrorMessage } from './bookingWriteErrorMessages';
import { __, _n, sprintf } from '@wordpress/i18n';

// URL params that are not filters — every filter reset keeps them (hasFilter reads the filter keys
// themselves: activeFilterKeys).
// Note: URL pagination uses `paged` (NOT `page`) — `page` is reserved by
// WordPress for the admin slug (`page=minpin`) and would clobber the SPA
// route; see serializeRoute.ts. The downstream BookingFilterParams still
// uses `page` (REST API contract); translation happens at the URL boundary.
const NON_FILTER_URL_KEYS = new Set(['paged', 'per_page', 'orderby', 'order']);

/**
 * Serialize a BookingFilterParams patch value to a string for URL params.
 * Returns undefined to signal "remove this key".
 *
 * Fix 4: whitespace-only strings are treated as absent
 *   (trimmed === '' → undefined) so "   " never reaches the URL or hasFilter.
 */
function serializeValue(value: unknown): string | undefined {
  if (value === undefined || value === null || value === '') return undefined;
  if (Array.isArray(value)) {
    if (value.length === 0) return undefined;
    return value.join(',');
  }
  if (typeof value === 'number') return String(value);
  if (typeof value === 'string') {
    // Fix 4: treat whitespace-only strings as absent
    return value.trim() === '' ? undefined : value;
  }
  return String(value);
}

// ─── Saved views / applied filters ────────────────────────────────────────────

/** The filter a view or a field change added last — the empty state offers to remove it. */
interface LastApplied {
  /** Set when it was added — "Remove" is offered only while all of them still are. */
  keys: FilterKey[];
  /** What "Remove" clears: a field change's whole chip group (e.g. both ends of a date range), a view's keys. */
  removeKeys: FilterKey[];
  label: string;
}

type ViewDialogState =
  | { mode: 'save'; initialName: string }
  | { mode: 'rename'; view: SavedView };

/**
 * The set filters as a saved view's fields. Status is always stored as a list:
 * the profile rejects a bare string (UserPreferencesSchema::assertSavedViewStatuses).
 * payment_status is also stored as a list once it is set — the profile
 * still accepts a bare string too, but new saves normalise to a list.
 */
function presetFieldsOf(params: BookingFilterParams): PresetFields {
  const fields: Record<string, unknown> = {};
  for (const key of PRESET_FILTER_KEYS) {
    if (!isFilterSet(params, key)) continue;
    const value = params[key];
    fields[key] = key === 'status' || key === 'payment_status' || key === 'origin'
      ? (Array.isArray(value) ? [...value] : [value])
      : value;
  }
  return fields as PresetFields;
}

// ─── BookingsListPage ─────────────────────────────────────────────────────────

export function BookingsListPage() {
  const boot = useOptionalBootPayload();
  // A read-only viewer (accountant) gets the list without creating, selecting or batch actions.
  const canManage = useBookingCapabilities().manage_bookings;
  const siteTimezone = boot?.env.timezone ?? 'UTC';
  const locale = boot?.env.localeBcp47 ?? boot?.env.locale ?? 'en-US';
  const route = useRoute();
  const setRoute = useSetRoute();
  // Below this the toolbar has no room for the view switch.
  const narrow = useMediaQuery('(max-width: 1023px)');
  const { requestNavigation } = useDirtyNavigation();
  const selection = useBookingSelection();
  const batch = useBatchAction();
  const isBatchRunning = batch.isRunning;
  const updateBooking = useUpdateBookingById();
  const breakConfirmation = useBreakOverlapConfirmation();
  const notices = useOptionalAppNotices();
  // The batch bar's "Cancel N bookings…" asks first (owner feedback: it used to cancel at once).
  const [batchCancelAsked, setBatchCancelAsked] = React.useState(false);
  const [cancellation, setCancellation] = React.useState(NO_REASON);
  const restClient = useRestClient();
  const savedViews = useSavedViews();
  // Undo after "Delete view" must restore into the LATEST list: the hook's callbacks close over the
  // views of their own render, and the one captured when deleting still contains the deleted view.
  const savedViewsRef = React.useRef(savedViews);
  savedViewsRef.current = savedViews;
  // Read by the list's empty state: "Remove <label>" undoes the last thing added.
  const [lastApplied, setLastApplied] = React.useState<LastApplied | null>(null);
  const [viewDialog, setViewDialog] = React.useState<ViewDialogState | null>(null);
  // Phone: while the search field has focus the toolbar folds its buttons away (.is-searching).
  const [searchFocused, setSearchFocused] = React.useState(false);
  // The Filters button — where focus goes when a chip's × removed the last chip.
  const filtersTriggerRef = React.useRef<HTMLButtonElement>(null);
  // Employee/location names for the applied chips, the save dialog and the empty-state sentence —
  // the same queries the Filters panel loads (TanStack shares them); "#id" until they arrive.
  const employeesQuery = useEmployees({ per_page: 100 });
  const locationsQuery = useLocations({ per_page: 100 });
  const servicesQuery = useServices({ per_page: 100 });

  // Raw URL params (string dict — filter params only; booking ID is in route.entityId)
  const rawParams: Record<string, string> = route?.params ?? {};

  // Pre-process comma-serialized status/payment_status before Zod parse.
  // When status contains a comma (e.g. "confirmed,pending") it is split into an array
  // so the Zod union can match BookingStatus[]. A single-string value (no comma) is
  // passed through unchanged and handled by the string branch of the union directly.
  // Task 4: payment_status follows the same comma-split rule.
  //
  // Fix 3: each fragment is trimmed so "confirmed, pending " (with
  //   stray spaces) produces ['confirmed', 'pending']. Empty fragments are dropped.
  const rawForParse: Record<string, unknown> = { ...rawParams };
  if (typeof rawParams.status === 'string' && rawParams.status.includes(',')) {
    rawForParse.status = rawParams.status.split(',').map((s) => s.trim()).filter(Boolean);
  }
  if (typeof rawParams.payment_status === 'string' && rawParams.payment_status.includes(',')) {
    rawForParse.payment_status = rawParams.payment_status.split(',').map((s) => s.trim()).filter(Boolean);
  }
  if (typeof rawParams.origin === 'string' && rawParams.origin.includes(',')) {
    rawForParse.origin = rawParams.origin.split(',').map((s) => s.trim()).filter(Boolean);
  }
  // URL→schema key translation: WP reserves `page` for its admin slug, so we
  // round-trip pagination through `paged` in the URL. The schema (and REST
  // contract) uses `page`, so alias before per-field parse.
  if (rawForParse.paged !== undefined) {
    rawForParse.page = rawForParse.paged;
    delete rawForParse.paged;
  }

  // Parse + validate per-field: iterate schema shape, validate each key independently,
  // keep valid values, silently drop invalid ones (dev-only console.warn for observability).
  //
  // Fix 1: replaces the previous `.catch({}).parse(rawForParse)` whole-schema
  //   fallback, which would collapse ALL filters when ONE field was invalid (e.g. a malformed
  //   slot_from=2026-99-99 would also drop a valid status=confirmed). Per-field validation
  //   preserves valid fields independently of invalid ones.
  //   Choice: per-field loop (~20 LoC) rather than safeParse+log because it achieves genuine
  //   partial recovery vs. a whole-object fallback. The log path is kept (dev-only) for
  //   observability without surfacing anything to the user.
  const shape = BookingsListParamsSchema.shape as Record<string, { safeParse: (v: unknown) => { success: boolean; data?: unknown } }>;
  const parsed: Record<string, unknown> = {};
  for (const [key, fieldSchema] of Object.entries(shape)) {
    const raw = rawForParse[key];
    if (raw === undefined) continue;
    const result = fieldSchema.safeParse(raw);
    if (result.success) {
      parsed[key] = result.data;
    } else if (process.env.NODE_ENV !== 'production') {
      console.warn(`[BookingsListPage] URL param "${key}" failed validation — dropped.`, raw);
    }
  }
  const filterParams = parsed as BookingFilterParams;

  // Every filter set in the URL, search included (whitespace-only strings and empty lists don't count).
  // hasFilter: any of them — pagination, page size and sort never count.
  const hasFilter = activeFilterKeys(filterParams).length > 0;

  // The open tab, and what the viewer added on top of it: only the latter is a "filter" on screen —
  // chips, the badge on Filters and "Clear" speak about it, the tab speaks for itself.
  const tab = activeTab(filterParams);
  const ownParams = withoutTab(filterParams, tab);
  const activeKeys = activeFilterKeys(ownParams);

  // Effective request params (Task 15e — Defect C: page-size mismatch, Defect D:
  // shown sort ≠ sent sort). Computed once, here, and reused for the list request,
  // the pager's page size, and SortMenu's currentOrderby/currentOrder, so the
  // three can never disagree again:
  //   - per_page: URL value if valid, else 25;
  //   - orderby/order: URL value if it names a known sort, else the saved
  //     localStorage choice, else newest-first (date_created_gmt/desc).
  // filterParams itself is left un-defaulted — chips/hasFilter/the URL must not
  // treat these defaults as active filters (activeFilterKeys never counts page, per_page or sort).
  const effectivePerPage = filterParams.per_page ?? 25;
  const effectiveSort = resolveActiveSort(filterParams.orderby, filterParams.order, tab?.sort);
  const effectiveParams: BookingFilterParams = {
    ...filterParams,
    per_page: effectivePerPage,
    orderby: effectiveSort.orderby,
    order: effectiveSort.order,
  };

  // The selection belongs to the rows on screen: another page, page size, filter, search or sort
  // starts a new one. Kept across pages, bookings selected out of sight stayed counted by the batch
  // bar — "Cancel 25 bookings…" on a page with nothing ticked (owner bug report).
  // listKey is the URL-derived effective params (not the ISO request params below) — it changes
  // only when a filter/sort/page actually changes, never on every render.
  const listKey = JSON.stringify(effectiveParams);
  const listKeyRef = React.useRef(listKey);
  const clearSelection = selection.clear;
  React.useEffect(() => {
    if (listKeyRef.current === listKey) return;
    listKeyRef.current = listKey;
    clearSelection();
  }, [listKey, clearSelection]);

  // `now` feeds the relative `when` filter and the "today" header count. Recomputed
  // only when the URL-derived params actually change (listKey) — never a fresh `new Date()`
  // every render, which would otherwise shift the list's own query key on every re-render.
  //
  // A tab left open past midnight: when it becomes visible again on another SITE day, `now` moves
  // on, so "Today" (the list and the header count) asks for that day. On the same day nothing
  // changes, so the query keys stay stable — no refetch just for showing the tab.
  const [dayRollover, setDayRollover] = React.useState(0);
  // eslint-disable-next-line react-hooks/exhaustive-deps -- both say when the time is read again
  const now = React.useMemo(() => new Date(), [listKey, dayRollover]);
  const nowRef = React.useRef(now);
  nowRef.current = now;
  React.useEffect(() => {
    function onVisibilityChange(): void {
      if (document.visibilityState !== 'visible') return;
      if (siteToday(siteTimezone, new Date()) !== siteToday(siteTimezone, nowRef.current)) {
        setDayRollover((n) => n + 1);
      }
    }
    document.addEventListener('visibilitychange', onVisibilityChange);
    return () => document.removeEventListener('visibilitychange', onVisibilityChange);
  }, [siteTimezone]);

  // Request params actually sent over the wire: `when`/date-only slot_from/slot_to are
  // converted to UTC ISO instants in the site time zone here — REST v3's
  // slot_from/slot_to args require `format: date-time` and reject a bare date.
  const requestParams = toBookingRequestParams(effectiveParams, siteTimezone, now);

  // Fetch list data here to check if selectedId is in the current result set.
  // TanStack Query deduplicates this with the same call inside BookingsList —
  // both receive requestParams (and the same keepPreviousData option), so the two calls
  // share one query key. The header counts below get no placeholder data.
  const {
    data: listData,
    isError: listIsError = false,
    isPlaceholderData: listIsPlaceholder = false,
  } = useBookings(requestParams, { keepPreviousData: true });

  // The rows on screen: none on a load error (BookingsList shows the error, not held rows).
  const visibleBookings = listIsError ? [] : listData?.data ?? [];
  const visibleIdsKey = visibleBookings.map((b) => b.id).join(',');

  // Mass actions never touch a booking the admin can't see. Once the answer settles (or fails),
  // anything selected that isn't among its rows is dropped — e.g. a row ticked by keyboard on the
  // previous page's rows while the next page loaded, or a booking that left the list on refetch.
  const retainSelection = selection.retain;
  React.useEffect(() => {
    if (listIsPlaceholder && !listIsError) return;
    retainSelection(visibleIdsKey === '' ? [] : visibleIdsKey.split(',').map(Number));
  }, [visibleIdsKey, listIsPlaceholder, listIsError, selection.selectedIds, retainSelection]);

  // Header subtitle counts: the total is a separate,
  // always-unfiltered count (never listData.totalItems, which reflects the active filters),
  // and "today" is the site-zone today range — both per_page:1 so we don't pay for rows.
  // "Today" counts only visits still on the schedule (SCHEDULED_STATUSES), like the
  // "Today's schedule" view and the Overview tile: cancellations are not visits.
  const totalCountQuery = useBookings({ per_page: 1 });
  // Memoized with `now`: the range is the same object until the day or the filters change.
  const todayRange = React.useMemo(() => whenRange('today', siteTimezone, now), [siteTimezone, now]);
  const todayCountQuery = useBookings({ ...todayRange, status: SCHEDULED_STATUSES, per_page: 1 });

  // The tabs' numbers come after the list, not before it. They describe the whole site, so they are
  // shown (and asked for) only while nothing else narrows the list. "Upcoming" is in the subtitle too.
  const listSettled = listData !== undefined || listIsError;
  const countParams = React.useMemo(
    () => Object.fromEntries(bookingTabs().map(({ id, fields }) =>
      [id, { ...toBookingRequestParams({ ...fields }, siteTimezone, now), per_page: 1 }])),
    [siteTimezone, now],
  );
  const showCounts = activeKeys.length === 0;
  const countsOn = { enabled: listSettled && showCounts };
  const upcomingCountQuery = useBookings(countParams.upcoming, { enabled: listSettled });
  const confirmCountQuery = useBookings(countParams.confirm, countsOn);
  const unpaidCountQuery = useBookings(countParams.unpaid, countsOn);
  const pastCountQuery = useBookings(countParams.past, countsOn);
  const tabCounts: Record<string, number | undefined> = {
    upcoming: upcomingCountQuery.data?.totalItems,
    confirm: confirmCountQuery.data?.totalItems,
    unpaid: unpaidCountQuery.data?.totalItems,
    past: pastCountQuery.data?.totalItems,
    all: totalCountQuery.data?.totalItems,
  };

  // ─── Route helpers ────────────────────────────────────────────────────────

  /**
   * Merge a patch into current raw params, reset page to '1', and push to URL.
   * Patch values that serialize to undefined are removed from the param set.
   */
  function updateParams(patch: Partial<BookingFilterParams>): void {
    const next: Record<string, string> = { ...rawParams };

    for (const [key, value] of Object.entries(patch)) {
      // schema→URL key translation: page → paged (see top-of-file note)
      const urlKey = key === 'page' ? 'paged' : key;
      const serialized = serializeValue(value);
      if (serialized === undefined) {
        delete next[urlKey];
      } else {
        next[urlKey] = serialized;
      }
    }

    // Reset pagination on any filter change
    next.paged = '1';

    setRoute({ params: next });
  }

  function openDetail(id: number): void {
    // M5.1: navigate to full-page detail route using entityId.
    // Filter params (rawParams) are preserved as returnParams so back-to-list restores them.
    requestNavigation(() => {
      setRoute({ view: 'detail', entityId: id, params: { ...rawParams } });
    });
  }

  function createNew(): void {
    setRoute({ view: 'new' });
  }

  // ─── Views / applied chips / saved views ──────────────────────────────────

  const chipCtx: AppliedChipsCtx = {
    employees: (employeesQuery.data?.items ?? []).map((employee) => ({ id: employee.id, label: employee.name })),
    locations: (locationsQuery.data?.items ?? []).map((location) => ({ id: location.id, label: location.name })),
    services: (servicesQuery.data?.items ?? []).map((service) => ({ id: service.id, label: service.name })),
    currency: boot?.settingsSummary.currencySymbol ?? '',
    currencyPosition: boot?.settingsSummary.currencyPosition,
    locale,
  };
  // One chip per filter group (search is never a chip) — the toolbar's chips and the saved view's suggested name.
  const chipGroups = appliedChipGroups(ownParams, chipCtx);

  /** Drops lastApplied once any of its keys is cleared — it no longer describes what's on screen. */
  function forgetLastApplied(removedKeys: FilterKey[]): void {
    setLastApplied((prev) => (prev && prev.keys.some((key) => removedKeys.includes(key)) ? null : prev));
  }

  /**
   * A change from the Filters panel or search. Applies it, and when it sets a filter remembers the
   * chip group that holds it (label = the group's label, e.g. "Visit date" for either end of a date
   * range) so "Remove" clears the whole group, as its chip's × does; a change that only clears fields
   * forgets lastApplied if it covered them. Sort-only patches leave lastApplied alone.
   */
  function changeFilters(patch: Partial<BookingFilterParams>): void {
    updateParams(patch);
    const changed = PRESET_FILTER_KEYS.filter((key) => key in patch);
    if (changed.length === 0) return;
    const next: BookingFilterParams = { ...filterParams, ...patch };
    const added = changed.filter((key) => isFilterSet(next, key));
    if (added.length === 0) {
      forgetLastApplied(changed);
      return;
    }
    const group = viewSummaryGroups(next, chipCtx).find((g) => g.keys.includes(added[0]));
    if (group) {
      const nextActive = activeFilterKeys(next);
      setLastApplied({
        keys: group.keys.filter((key) => nextActive.includes(key)),
        removeKeys: group.keys,
        label: group.keyLabel,
      });
    }
  }

  /** The non-filter URL params (sort, page size) — every filter reset keeps them. */
  function nonFilterUrlParams(): Record<string, string> {
    const next: Record<string, string> = {};
    for (const key of NON_FILTER_URL_KEYS) {
      if (key !== 'paged' && rawParams[key] !== undefined) next[key] = rawParams[key];
    }
    return next;
  }

  /**
   * A suggested or saved view from the Views menu. Its fields REPLACE every filter (search
   * included) — the sort and page size stay, back to page 1.
   */
  function applyView(view: BookingPreset): void {
    const next = nonFilterUrlParams();
    for (const [key, value] of Object.entries(presetPatch(view.fields))) {
      const serialized = serializeValue(value);
      if (serialized !== undefined) next[key] = serialized;
    }
    next.paged = '1';
    setRoute({ params: next });
    const viewKeys = PRESET_FILTER_KEYS.filter((key) => isFilterSet(view.fields, key));
    setLastApplied({ keys: viewKeys, removeKeys: viewKeys, label: view.label });
  }

  /** An applied chip's ×: clears exactly that chip's keys. */
  function removeFilterKeys(keys: FilterKey[]): void {
    updateParams(Object.fromEntries(keys.map((key) => [key, undefined])) as Partial<BookingFilterParams>);
    forgetLastApplied(keys);
  }

  /**
   * "Clear all" (chips, Filters panel, empty state): every filter the viewer added (search too)
   * goes; the open tab, the sort and page size stay, back to page 1. Only the non-filter URL keys
   * survive, so no filter the chips can't show is left behind either.
   */
  function clearAppliedFilters(): void {
    if (tab && activeKeys.length > 0) {
      openTab(tab, nonFilterUrlParams());
      return;
    }
    showAllBookings();
  }

  /** A tab keeps what the viewer added (search, employee, amounts…) and brings its own order. */
  function openTab(next: BookingTab, base: Record<string, string> = rawParams): void {
    const params = { ...base };
    for (const [key, value] of Object.entries(tabPatch(next))) {
      // "Clear" keeps the order the viewer chose; only opening another tab resets it.
      if (base !== rawParams && (key === 'orderby' || key === 'order')) continue;
      const serialized = serializeValue(value);
      if (serialized === undefined) delete params[key];
      else params[key] = serialized;
    }
    params.paged = '1';
    setRoute({ params });
    setLastApplied(null);
  }

  /** Every filter goes, the tab included. */
  function showAllBookings(): void {
    const next = nonFilterUrlParams();
    next.paged = '1';
    setRoute({ params: next });
    setLastApplied(null);
  }

  /**
   * Why "Save current view…" can't save right now, or null: a view holds the Filters panel's
   * fields and search, so it needs one of those — filters set only through other screens (coupon,
   * customer, created dates) can't be stored; the server keeps at most MAX_SAVED_VIEWS.
   */
  let saveViewBlockedHint: string | null = null;
  if (!PRESET_FILTER_KEYS.some((key) => isFilterSet(filterParams, key))) {
    saveViewBlockedHint = activeFilterKeys(filterParams).length > 0
      ? __("These filters can't be saved as a view", 'minpin')
      : __('Choose filters first', 'minpin');
  } else if (savedViews.views.length >= MAX_SAVED_VIEWS) {
    saveViewBlockedHint = __('You can keep up to 30 views. Delete one to save another.', 'minpin');
  }

  function openSaveViewDialog(): void {
    if (saveViewBlockedHint !== null) return;
    // Named after what the view stores, as its chips read: filters a view can't hold (coupon,
    // customer, …) and search (the field shows it, not a chip) are left out.
    const initialName = viewSummaryGroups(filterParams, chipCtx)
      .filter((group) => group.id !== 'search')
      .map((group) => group.valueLabel)
      .join(' · ')
      .slice(0, VIEW_NAME_MAX)
      .trim();
    setViewDialog({ mode: 'save', initialName });
  }

  function openRenameViewDialog(id: string): void {
    const view = savedViews.views.find((v) => v.id === id);
    if (view) setViewDialog({ mode: 'rename', view });
  }

  function submitViewDialog(name: string): void {
    if (viewDialog === null) return;
    // The dialog closes at once (the list updates optimistically); what the profile answers decides
    // the notice — "saved" only once stored, an error (and the rollback) when refused.
    if (viewDialog.mode === 'save') {
      savedViews.save(name, presetFieldsOf(filterParams), {
        onSuccess: () =>
          notices?.addNotice({ status: 'success', content: sprintf(__('View “%s” saved.', 'minpin'), name) }),
        onError: () => notices?.addNotice({ status: 'error', content: __('The view wasn’t saved. Try again.', 'minpin') }),
      });
    } else {
      savedViews.rename(viewDialog.view.id, name, {
        onError: () =>
          notices?.addNotice({ status: 'error', content: __('The view wasn’t renamed. Try again.', 'minpin') }),
      });
    }
    setViewDialog(null);
  }

  function deleteView(id: string): void {
    // "Deleted" with Undo shows at once; a refused PATCH rolls the view back and says so. Undo after
    // that is a no-op (restore() skips a view that is already listed).
    const removed = savedViews.remove(id, {
      onError: () =>
        notices?.addNotice({ status: 'error', content: __('The view wasn’t deleted. Try again.', 'minpin') }),
    });
    if (removed === null) return;
    notices?.addNotice({
      status: 'success',
      content: sprintf(__('View “%s” deleted.', 'minpin'), removed.view.label),
      actions: [
        {
          label: __('Undo', 'minpin'),
          onClick: () =>
            savedViewsRef.current.restore(removed.view, removed.index, {
              onError: () =>
                notices?.addNotice({ status: 'error', content: __('The view wasn’t restored. Try again.', 'minpin') }),
            }),
        },
      ],
    });
  }

  // ─── Export ───────────────────────────────────────────────────────────────

  /** Every booking of the current filters and search as a CSV file, not only the page on screen. */
  const exportAction = useCsvExport(
    (signal) => exportBookingsCsv(restClient, requestParams, signal),
    () => `bookings-${siteToday(siteTimezone, new Date())}.csv`,
    {
      done: (count) => sprintf(_n('%d booking exported.', '%d bookings exported.', count, 'minpin'), count),
      failed: __('The bookings weren’t exported and no file was saved. Try again.', 'minpin'),
    },
    listIsError || !listData?.totalItems,
  );

  // ─── Batch action helpers ─────────────────────────────────────────────────

  /**
   * One booking of a batch status change. Reviving a booking re-checks its reservations: over a
   * break the admin is asked (D18) and the change repeats with confirm_break_overlap; a refusal over
   * reservations is shown with the booking number. Errors and a declined break are rethrown, so the
   * batch counts the booking as failed.
   */
  async function updateBookingStatus(id: number, status: BookingStatus, cancellation?: CancellationInput, confirmBreakOverlap = false): Promise<void> {
    try {
      await updateBooking.mutateAsync({
        id,
        data: { status, ...(cancellation ? { cancellation } : {}), ...(confirmBreakOverlap ? { confirm_break_overlap: true } : {}) },
      });
    } catch (err) {
      const question = confirmBreakOverlap ? null : breakConfirmation.askToBookDuringBreak(err);
      if (question) {
        if (!(await question)) throw new Error(__('The booking was left unchanged.', 'minpin'));
        await updateBookingStatus(id, status, cancellation, true);
        return;
      }
      const message = statusChangeErrorMessage(err);
      if (message !== null) {
        notices?.addNotice({ status: 'error', content: sprintf(__('Booking #%1$d: %2$s', 'minpin'), id, message) });
      }
      throw err;
    }
  }

  /*
   * Which selected bookings a batch cancel would touch: only rows on screen whose status can move
   * to cancelled (completed, no-show, cancelled and refunded can't — FSM). A booking whose status
   * isn't known here is never counted, so the bar can't offer to cancel what the admin can't see.
   */
  const statusById = new Map<number, BookingStatus>(visibleBookings.map((b) => [b.id, b.status]));
  // Counted and acted on only while on screen — also in the render before the retain effect runs.
  const selectedIdList = Array.from(selection.selectedIds).filter((id) => statusById.has(id));
  const cancellableIds = selectedIdList.filter((id) => {
    const status = statusById.get(id);
    return status !== undefined && BOOKING_TRANSITIONS[status].includes('cancelled');
  });
  const skippedCount = selectedIdList.length - cancellableIds.length;

  async function cancelSelectedBookings(): Promise<void> {
    setBatchCancelAsked(false);
    const ids = cancellableIds;
    const startedOnList = listKeyRef.current;
    const { succeeded } = await batch.run(ids, (id, _signal) => updateBookingStatus(id, 'cancelled', givenReason(cancellation)));
    const done = new Set(succeeded);
    // Failed (and, after Abort, unprocessed) bookings stay selected for another try.
    const left = ids.filter((id) => !done.has(id));
    if (succeeded.length > 0) {
      notices?.addNotice({
        status: 'success',
        content: sprintf(_n('%d booking cancelled.', '%d bookings cancelled.', succeeded.length, 'minpin'), succeeded.length),
      });
    }
    if (left.length > 0) {
      notices?.addNotice({
        status: 'error',
        content: sprintf(
          _n(
            '%d booking was not cancelled and is still selected.',
            '%d bookings were not cancelled and are still selected.',
            left.length,
            'minpin',
          ),
          left.length,
        ),
      });
    }
    // Moved to another page meanwhile: that list started its own selection — don't tick rows it doesn't show.
    if (listKeyRef.current === startedOnList) selection.setFailed(left);
  }

  /**
   * Bulk "Change status". `ids` already came from BatchActionsBar's own
   * eligibleForStatus() — only bookings whose current status allows this target. setFailed()
   * REPLACES the whole selection with `left`, so a booking that was selected but not eligible
   * for this target (never in `ids`) is dropped from the selection along with the ones that
   * succeeded — exactly like a fully successful run clears the selection.
   */
  async function changeSelectedStatus(target: BulkStatusTarget, ids: number[]): Promise<void> {
    const startedOnList = listKeyRef.current;
    const { succeeded } = await batch.run(ids, (id, _signal) => updateBookingStatus(id, target));
    const done = new Set(succeeded);
    const left = ids.filter((id) => !done.has(id));
    if (succeeded.length > 0) {
      notices?.addNotice({
        status: 'success',
        content: sprintf(
          _n('%1$d booking is now %2$s.', '%1$d bookings are now %2$s.', succeeded.length, 'minpin'),
          succeeded.length,
          BOOKING_STATUS_META[target].label,
        ),
      });
    }
    if (left.length > 0) {
      notices?.addNotice({
        status: 'error',
        content: sprintf(
          _n(
            '%d booking didn’t change and is still selected.',
            '%d bookings didn’t change and are still selected.',
            left.length,
            'minpin',
          ),
          left.length,
        ),
      });
    }
    if (listKeyRef.current === startedOnList) selection.setFailed(left);
  }

  /** "Cancel bookings…" — an info notice instead of the dialog when nothing selected can move
   * to cancelled; otherwise the existing confirm-first dialog (batchCancelMessage below). */
  function requestCancelSelected(): void {
    if (cancellableIds.length === 0) {
      notices?.addNotice({
        status: 'info',
        content: __(
          'None of the selected bookings can be cancelled — they are already completed, no-show, cancelled or refunded.',
          'minpin',
        ),
      });
      return;
    }
    setCancellation(NO_REASON);
    setBatchCancelAsked(true);
  }

  const batchCancelMessage = [
    _n(
      'It will be marked as Cancelled and its time slot becomes free for new bookings.',
      'They will be marked as Cancelled and their time slots become free for new bookings.',
      cancellableIds.length,
      'minpin',
    ),
    __('Customers get a cancellation email if that notification is turned on.', 'minpin'),
    skippedCount > 0
      ? sprintf(
          _n(
            '%d selected booking is completed, no-show, already cancelled or refunded — it stays as it is.',
            '%d selected bookings are completed, no-show, already cancelled or refunded — they stay as they are.',
            skippedCount,
            'minpin',
          ),
          skippedCount,
        )
      : null,
    __('You can restore a cancelled booking later from its page.', 'minpin'),
  ]
    .filter((line): line is string => line !== null)
    .join('\n\n');

  // ─── Render helpers ──────────────────────────────────────────────────────

  // Suggested views first, then saved views; the first one that describes the list exactly is
  // checked in the Views menu and names its button.
  const suggestedViews = builtinPresets();
  const viewPresets: BookingPreset[] = savedViews.views.map((view) => ({
    id: view.id,
    label: view.label,
    fields: view.filters,
    saved: true,
  }));
  const matchedView =
    [...suggestedViews, ...viewPresets].find((view) => viewMatchesExactly(view.fields, filterParams)) ?? null;

  // The list's no-results state: the sentence naming the filters, and "Remove “<label>”" for the
  // last-added filter — only while its keys are still set and removing it leaves another filter.
  const search = filterParams.search?.trim();
  const onlySearch = Boolean(search) && activeKeys.length === 1;
  const noResultsDescription = onlySearch
    ? __('Try another name, email or booking number.', 'minpin')
    : describeNoResults(filterParams, chipCtx);
  const removeLastFilter =
    lastApplied !== null &&
    lastApplied.keys.length > 0 &&
    lastApplied.keys.every((key) => activeKeys.includes(key)) &&
    activeKeys.some((key) => !lastApplied.removeKeys.includes(key))
      ? { label: lastApplied.label, onClick: () => removeFilterKeys(lastApplied.removeKeys) }
      : null;

  const filters = (
    <>
      {/* Round 2 Task 6: one row — search · Filters · Sort · applied chips (wide panes) · Views. */}
      <div className={`bookings-toolbar${searchFocused ? ' is-searching' : ''}`}>
        <BookingsSearchField
          value={filterParams.search}
          onChange={(search) => changeFilters({ search: search || undefined })}
          onFocusChange={setSearchFocused}
        />
        {/* Round 2 Task 5: ONE "Filters" button (badge = number of chosen values)
            opens ONE panel — a popover on desktop/tablet, a bottom sheet on phone —
            holding Visit date, Status, Payment, Employee/Location and Amount. */}
        <div className="bookings-toolbar__item">
          <FiltersControl
            value={filterParams}
            count={countFilterValues(ownParams)}
            onChange={changeFilters}
            onClearAll={clearAppliedFilters}
            resultCount={listIsPlaceholder ? null : listData?.totalItems ?? null}
            totalCount={totalCountQuery.data?.totalItems ?? null}
            disabled={isBatchRunning}
            triggerRef={filtersTriggerRef}
          />
        </div>
        <div className="bookings-toolbar__item">
          <SortMenu
            currentOrderby={effectiveSort.orderby}
            currentOrder={effectiveSort.order}
            preferred={tab?.sort}
            onSort={({ orderby, order }) => updateParams({ orderby, order })}
            disabled={isBatchRunning}
          />
        </div>
        <AppliedChips
          groups={chipGroups}
          onRemove={(group) => removeFilterKeys(group.keys)}
          onClearAll={clearAppliedFilters}
          disabled={isBatchRunning}
          fallbackFocusRef={filtersTriggerRef}
        />
        <div className="bookings-toolbar__item bookings-toolbar__item--views">
          <ViewsMenu
            suggested={suggestedViews}
            views={viewPresets}
            matchedId={matchedView?.id ?? null}
            hasFilter={hasFilter}
            saveBlockedHint={saveViewBlockedHint}
            onShowAll={showAllBookings}
            onApply={applyView}
            onSave={openSaveViewDialog}
            onRename={openRenameViewDialog}
            onDelete={deleteView}
            disabled={isBatchRunning}
          />
        </div>
      </div>
      {viewDialog !== null && (
        <SaveViewDialog
          open
          mode={viewDialog.mode}
          initialName={viewDialog.mode === 'save' ? viewDialog.initialName : viewDialog.view.label}
          isNameTaken={(name) =>
            savedViews.isNameTaken(name, viewDialog.mode === 'rename' ? viewDialog.view.id : undefined)
          }
          onSubmit={submitViewDialog}
          onClose={() => setViewDialog(null)}
          params={filterParams}
          ctx={chipCtx}
        />
      )}
    </>
  );

  const currentPage = filterParams.page ?? 1;
  const totalItems = listData?.totalItems ?? 0;
  const totalPages = listData?.totalPages ?? 0;

  const tabs = bookingTabs();
  const canOpen = (moduleId: string): boolean => {
    const entry = boot?.routing?.routeRegistry?.[moduleId];
    return entry !== undefined && mayOpen(entry.capability, boot?.viewer.capabilities ?? {});
  };
  // Only the tab is empty: say so. Only the search found nothing: name it. Else the filters' sentence.
  const emptyTitle = activeKeys.length === 0
    ? tab?.empty
    : onlySearch ? sprintf(/* translators: %s: what was typed in the search. */ __('No one matches “%s”', 'minpin'), search) : undefined;
  const clearLabel = activeKeys.length === 0
    ? __('Show all bookings', 'minpin')
    : onlySearch ? __('Clear search', 'minpin') : undefined;

  const listPanel = (
    <>
      {/* Task 6 — one table design system: the grid + pagination share one
          card (same background/border/radius/shadow as every other list's
          .elv), matching the Bookings design reference. BookingsList renders
          that card: it shows the pagination only under rows, and the
          skeleton / no-results / no-bookings / error states inside the card. */}
      <BookingsList
        filterParams={requestParams}
        siteTimezone={siteTimezone}
        locale={locale}
        hasFilter={hasFilter}
        onClearFilters={clearAppliedFilters}
        clearLabel={clearLabel}
        emptyTitle={emptyTitle}
        siteEmpty={totalCountQuery.data?.totalItems === 0}
        onShowForm={canOpen('settings') ? () => setRoute({ module: 'settings', view: 'edit', tab: 'form', entityId: null, params: {} }) : undefined}
        onOpenCustomer={canOpen('customers')
          ? (id) => requestNavigation(() => setRoute({ module: 'customers', view: 'detail', tab: null, entityId: id, params: {} }))
          : undefined}
        groupByDay={effectiveSort.orderby === 'visit_start'}
        now={now}
        tabs={(
          <Segmented
            ariaLabel={__('Which bookings', 'minpin')}
            value={tab?.id ?? null}
            onChange={(id) => { const next = tabs.find((t) => t.id === id); if (next) openTab(next); }}
            options={tabs.map(({ id, label }) => ({ id, label, count: showCounts ? tabCounts[id] : undefined }))}
          />
        )}
        noResultsDescription={noResultsDescription}
        removeLastFilter={removeLastFilter}
        onCreateBooking={canManage ? createNew : undefined}
        selectable={canManage}
        onRowClick={openDetail}
        filterCount={countFilterValues(ownParams)}
        selectedIds={selection.selectedIds}
        onToggle={selection.toggle}
        onToggleAll={(ids) => {
          if (ids.length > 0) {
            selection.selectAll(ids);
          } else {
            selection.clear();
          }
        }}
        footer={
          <Pagination
            page={currentPage}
            pageCount={totalPages}
            totalItems={totalItems}
            pageSize={effectivePerPage}
            timezoneLabel={siteTimezone}
            onPageChange={(p) => {
              const next: Record<string, string> = { ...rawParams };
              next.paged = String(p);
              setRoute({ params: next });
            }}
            onPageSizeChange={(s) => {
              const next: Record<string, string> = { ...rawParams };
              next.per_page = String(s);
              next.paged = '1';
              setRoute({ params: next });
            }}
          />
        }
      />
      {canManage && <BatchActionsBar
        selectedIds={selectedIdList}
        statusById={statusById}
        onClearSelection={selection.clear}
        isRunning={batch.isRunning}
        progress={batch.progress}
        onAbort={batch.abort}
        onChangeStatus={(target, ids) => void changeSelectedStatus(target, ids)}
        onCancel={requestCancelSelected}
      />}
      <ConfirmDialog
        isOpen={batchCancelAsked && cancellableIds.length > 0}
        title={sprintf(_n('Cancel %d booking?', 'Cancel %d bookings?', cancellableIds.length, 'minpin'), cancellableIds.length)}
        message={
          <>
            {batchCancelMessage}
            <CancelReasonFields value={cancellation} onChange={setCancellation} />
          </>
        }
        warning={null}
        destructive
        confirmLabel={sprintf(_n('Cancel %d booking', 'Cancel %d bookings', cancellableIds.length, 'minpin'), cancellableIds.length)}
        cancelLabel={_n('Keep booking', 'Keep bookings', cancellableIds.length, 'minpin')}
        onConfirm={() => void cancelSelectedBookings()}
        onCancel={() => setBatchCancelAsked(false)}
      />
      {breakConfirmation.dialog}
    </>
  );

  // ─── Shared page header (visible h1 + create button) ─────────────────────
  // Rendered in all branches except mobile-with-detail (that view has its own
  // back-button header and detail title already).

  // Never show "0 bookings" while the counts are still loading or failed to load — a blank
  // subtitle (loading) or an explicit unavailable message (error) beats a false zero.
  // A non-breaking space (not '') while loading: PageHeader only renders the subtitle
  // element for a truthy value, and keeping the element mounted avoids a layout jump
  // once the counts arrive.
  const countsError = upcomingCountQuery.isError || todayCountQuery.isError;
  const countsLoading = upcomingCountQuery.data === undefined || todayCountQuery.data === undefined;
  let headerSubtitle = '\u00A0'; // non-breaking space (see comment above)
  if (countsError) {
    headerSubtitle = __('Booking counts are unavailable', 'minpin');
  } else if (!countsLoading) {
    const upcoming = upcomingCountQuery.data?.totalItems ?? 0;
    const todayCount = todayCountQuery.data?.totalItems ?? 0;
    headerSubtitle = sprintf(
      /* translators: 1: number of upcoming bookings, 2: how many of them are today */
      __('%1$d upcoming, %2$d today', 'minpin'),
      upcoming,
      todayCount,
    );
  }

  // Dark-mode toggle removed (deferred): the previous theme menu lived only on
  // this page and the dark theme was non-uniform. Dark mode returns in a
  // dedicated slice with uniform tokens + a global control. useTheme hook + dark
  // CSS vars are kept dormant for that work.
  const pageHeader = (
    <PageHeader
      title={__('Bookings', 'minpin')}
      subtitle={headerSubtitle}
      breadcrumbs={[
        { label: __('Overview', 'minpin'), to: { module: 'home' } },
        { label: __('Bookings', 'minpin') },
      ]}
      toolbar={filters}
      rightSlot={narrow ? undefined : <BookingsViewSwitch value="list" />}
      secondaryActions={[
        { id: 'export-bookings', ...exportAction },
      ]}
      primaryActions={!canManage ? [] : [
        {
          id: 'create-booking',
          label: __('New booking', 'minpin'),
          icon: <IconPlus size={14} />,
          onClick: createNew,
          variant: 'primary',
        },
      ]}
    />
  );

  // ─── Render ───────────────────────────────────────────────────────────────

  // M5.1: Full-width list, no SplitView. Detail navigates to a full-page route via
  // setRoute({ view: 'detail', entityId: N }) handled by BookingsFeature.
  return (
    <section className="minpin-bookings-page" aria-label={__('Bookings', 'minpin')}>
      {narrow && <div className="cal-switch"><BookingsViewSwitch value="list" /></div>}
      {pageHeader}
      {listPanel}
    </section>
  );
}
