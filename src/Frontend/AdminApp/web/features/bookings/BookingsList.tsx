// src/Frontend/AdminApp/web/features/bookings/BookingsList.tsx
//
// The bookings list card: the CSS-grid table (cards below the 1040px pane) plus its footer
// (pagination), or one of the list states — all inside the same card (Task 5,
// bookings-list-filters):
//
//   first load     → a skeleton shaped like the table (header row + 8 rows; 4 card skeletons narrow)
//   refetch        → the previous rows stay; only after 250ms the card turns busy (dimmed rows,
//                    a thin progress bar, aria-busy) — a fast answer never flickers
//   no results     → "No matching bookings" + the sentence naming the filters
//   no bookings    → "No bookings yet" + New booking
//   load error     → "Bookings didn’t load" + Try again + technical details; no toast
//
// Grid structure (rows state):
//   <div role="grid" aria-rowcount={totalItems}>
//     <div role="row">  (header row with role="columnheader")
//     <div role="rowgroup"> (data rows)
//   </div>
//
// Sticky header z-index: 5 (below popovers/menus at z-index: 50)
// aria-live result count announcement
//
import React, { useEffect, useState } from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { useBookings } from '@/features/bookings/booking-queries';
import { BookingRow } from '@web/features/bookings/BookingRow';
import { LoadError } from '@web/components/feedback/LoadError';
import { EmptyState, type EmptyStateAction } from '@web/components/feedback/EmptyState';
import { IconCalendarPlus, IconCalendarSearch } from '@web/components/ui/Icons';
import type { BookingEntity } from '@core/schemas/booking.schema';
import { useDelayedFlag } from '@web/hooks/useDelayedFlag';
import type { BookingFilterParams } from './descriptor';
import { groupByVisitDay, type BookingDay } from './bookingDays';

/** A refetch answered within this many ms never dims the list. */
export const REFRESH_BUSY_DELAY_MS = 250;

const SKELETON_ROW_COUNT = 8;
const SKELETON_CARD_COUNT = 4;

// ─── Column header row (table and skeleton share it, so nothing jumps on load) ─

interface GridHeadProps {
  checked: boolean;
  /** Some, but not all, of the current page's rows are checked (batch selection). Set via ref — not a DOM attribute. */
  indeterminate?: boolean;
  disabled?: boolean;
  onCheckedChange?: (checked: boolean) => void;
  /** False: an empty cell instead of the checkbox, so the columns stay in place. */
  selectable?: boolean;
  ariaSort: (col: string) => 'ascending' | 'descending' | 'none';
  /** The day this head stands under; the first column then holds only the time. */
  day?: string;
}

function BookingsGridHead({ checked, indeterminate = false, disabled, onCheckedChange, selectable = true, ariaSort, day }: GridHeadProps) {
  return (
    <div role="row" className="bookings-grid__head">
      <div role="columnheader">
        {selectable && (
          <input
            type="checkbox"
            checked={checked}
            disabled={disabled}
            ref={(el) => { if (el) el.indeterminate = indeterminate; }}
            onChange={(e) => onCheckedChange?.((e.target as HTMLInputElement).checked)}
            aria-label={day ? sprintf(/* translators: %s: a day, e.g. "Today, December 25". */ __('Select all: %s', 'minpin'), day) : __('Select all', 'minpin')}
          />
        )}
      </div>
      <div role="columnheader" aria-sort={ariaSort('visit_start')}>{day ? __('Time', 'minpin') : __('When', 'minpin')}</div>
      <div role="columnheader">{__('Customer', 'minpin')}</div>
      <div role="columnheader">{__('Service & employee', 'minpin')}</div>
      <div role="columnheader">{__('Source', 'minpin')}</div>
      <div role="columnheader" aria-sort={ariaSort('total')} style={{ justifyContent: 'flex-end', textAlign: 'right' }}>{__('Amount', 'minpin')}</div>
      <div role="columnheader" aria-sort={ariaSort('status')}>{__('Status', 'minpin')}</div>
      <div role="columnheader"><span className="visually-hidden">{__('Actions', 'minpin')}</span></div>
    </div>
  );
}

// ─── Narrow-list header ───────────────────
//
// Select-all + count + filter count, rendered only in the rows state, above
// the rows — the desktop BookingsGridHead is hidden below the 1040px pane
// (CSS), and this takes its place instead of nothing.

interface NarrowHeadProps {
  checked: boolean;
  indeterminate: boolean;
  onCheckedChange: (checked: boolean) => void;
  /** The list response's totalItems — "N bookings" reads the honest total, not the page size. */
  totalItems: number;
  /** How many of THIS PAGE's rows are selected — not the whole cross-page selection. */
  selectedCount: number;
  filterCount: number;
  onClearFilters?: () => void;
  /**
   * True while a refetch holds the previous page's rows (BookingsList's own
   * isPlaceholderData): the rows on screen are about to leave, so "select
   * all" must not be able to tick their (stale) ids — same reason
   * .bookings-grid itself goes `inert` in that window. Scoped to the
   * checkbox only: "Clear" changes filters, not selection, so it stays
   * usable during a refetch.
   */
  checkInert?: boolean;
  selectable?: boolean;
}

function BookingsNarrowHead({
  checked,
  indeterminate,
  onCheckedChange,
  totalItems,
  selectedCount,
  filterCount,
  onClearFilters,
  checkInert = false,
  selectable = true,
}: NarrowHeadProps) {
  const countText = selectedCount > 0
    ? sprintf(__('%d selected', 'minpin'), selectedCount)
    : sprintf(_n('%d booking', '%d bookings', totalItems, 'minpin'), totalItems);
  // Same reasoning/shape as BookingsList's own inertWhileHeld: a spread
  // because the admin build types JSX with React 18's attribute list, which
  // lacks `inert`; the value must be `true` (Preact assigns dom.inert — an
  // empty string would read as false).
  const checkInertProps = checkInert ? { inert: true } : {};
  return (
    <div className="bookings-narrow-head">
      {selectable && (
        <label className="bookings-narrow-head__check" {...checkInertProps}>
          <input
            type="checkbox"
            checked={checked}
            ref={(el) => { if (el) el.indeterminate = indeterminate; }}
            onChange={(e) => onCheckedChange((e.target as HTMLInputElement).checked)}
            aria-label={__('Select all bookings on this page', 'minpin')}
          />
        </label>
      )}
      <span className="bookings-narrow-head__count">{countText}</span>
      {filterCount > 0 && (
        <span className="bookings-narrow-head__filters">
          {sprintf(_n('%d filter', '%d filters', filterCount, 'minpin'), filterCount)}
          {' · '}
          <button type="button" className="bookings-narrow-head__clear" onClick={onClearFilters}>
            {__('Clear', 'minpin')}
          </button>
        </span>
      )}
    </div>
  );
}

// ─── First-load skeleton ─────────────────────────────────────────────────────
//
// Blocks sit in the table's own columns: checkbox square, two-line text, avatar + two lines,
// right-aligned amount, status pill. Widths vary per row but are fixed per render (no random).

const skWidth = (row: number, col: number, base: number) => ({ width: `${base - ((row * 7 + col * 5) % 18)}%` });

function BookingsSkeleton({ ariaSort }: { ariaSort: GridHeadProps['ariaSort'] }) {
  return (
    <>
      <span className="visually-hidden">{__('Loading bookings…', 'minpin')}</span>
      <div className="bookings-grid bookings-grid--skeleton" role="grid" aria-hidden="true">
        <BookingsGridHead checked={false} disabled ariaSort={ariaSort} />
        <div role="rowgroup">
          {Array.from({ length: SKELETON_ROW_COUNT }, (_, row) => (
            <div key={row} role="row" className="minpin-booking-skeleton-row bookings-sk-row">
              <div role="gridcell" className="bookings-sk-cell">
                <span className="sk-block bookings-sk bookings-sk--check" />
              </div>
              <div role="gridcell" className="bookings-sk-cell">
                <span className="bookings-sk-stack">
                  <span className="sk-block bookings-sk" style={skWidth(row, 0, 62)} />
                  <span className="sk-block bookings-sk bookings-sk--sub" style={skWidth(row, 1, 44)} />
                </span>
              </div>
              <div role="gridcell" className="bookings-sk-cell">
                <span className="sk-block bookings-sk bookings-sk--avatar" />
                <span className="bookings-sk-stack">
                  <span className="sk-block bookings-sk" style={skWidth(row, 2, 70)} />
                  <span className="sk-block bookings-sk bookings-sk--sub" style={skWidth(row, 3, 52)} />
                </span>
              </div>
              <div role="gridcell" className="bookings-sk-cell">
                <span className="bookings-sk-stack">
                  <span className="sk-block bookings-sk" style={skWidth(row, 4, 80)} />
                  <span className="sk-block bookings-sk bookings-sk--sub" style={skWidth(row, 5, 58)} />
                </span>
              </div>
              <div role="gridcell" className="bookings-sk-cell">
                <span className="sk-block bookings-sk" style={skWidth(row, 8, 72)} />
              </div>
              <div role="gridcell" className="bookings-sk-cell bookings-sk-cell--right">
                <span className="bookings-sk-stack bookings-sk-stack--right">
                  <span className="sk-block bookings-sk" style={skWidth(row, 6, 72)} />
                  <span className="sk-block bookings-sk bookings-sk--sub" style={skWidth(row, 7, 50)} />
                </span>
              </div>
              <div role="gridcell" className="bookings-sk-cell">
                <span className="sk-block bookings-sk bookings-sk--pill" />
              </div>
              <div role="gridcell" className="bookings-sk-cell" />
            </div>
          ))}
        </div>
      </div>
      <div className="bookings-sk-cards" aria-hidden="true">
        {Array.from({ length: SKELETON_CARD_COUNT }, (_, card) => (
          <div key={card} className="bookings-sk-card">
            <span className="bookings-sk-card__lead">
              <span className="sk-block bookings-sk bookings-sk--check" />
              <span className="sk-block bookings-sk bookings-sk--avatar" />
            </span>
            <span className="bookings-sk-stack">
              <span className="sk-block bookings-sk" style={{ width: `${60 - card * 6}%` }} />
              <span className="sk-block bookings-sk bookings-sk--sub" style={{ width: `${80 - card * 4}%` }} />
              <span className="sk-block bookings-sk bookings-sk--pill" />
            </span>
            <span className="bookings-sk-card__right">
              <span className="sk-block bookings-sk bookings-sk--amount" />
              <span className="sk-block bookings-sk bookings-sk--sub" style={{ width: '40%' }} />
            </span>
          </div>
        ))}
      </div>
    </>
  );
}

// ─── Props ────────────────────────────────────────────────────────────────────

interface BookingsListProps {
  siteTimezone?: string;
  locale?: string;
  selectedId?: number;
  onRowClick?: (id: number) => void;
  onRowAction?: (action: string, id: number) => void;
  /** True when any filter/search is active — an empty result is "No matching bookings", not "No bookings yet". */
  hasFilter?: boolean;
  /** "Clear filters" / "Clear all filters" in the no-results state. */
  onClearFilters?: () => void;
  /** "New booking" in the no-bookings state. */
  onCreateBooking?: () => void;
  /** The no-results sentence naming every active filter (describeNoResults). */
  noResultsDescription?: string;
  /**
   * Offered in the no-results state as "Remove “<label>”" next to "Clear all filters" — the page
   * passes it only while more than one filter is applied and the last-added one is still set.
   */
  removeLastFilter?: { label: string; onClick: () => void } | null;
  /** Shown under the rows (pagination); hidden in the skeleton and every state without rows. */
  footer?: React.ReactNode;
  /** Filter params forwarded to useBookings. Default {}. */
  filterParams?: BookingFilterParams;
  /** Current sort state for aria-sort headers */
  orderby?: string;
  order?: 'asc' | 'desc';
  /** Batch selection state */
  selectedIds?: Set<number>;
  onCheck?: (id: number, checked: boolean) => void;
  onCheckAll?: (checked: boolean) => void;
  /** Aliases matching useBookingSelection API */
  onToggle?: (id: number, checked: boolean) => void;
  onToggleAll?: (ids: number[]) => void;
  /**
   * The Filters button/header badge number (countFilterValues(filterParams))
   * — the page computes it since it owns the filter params. Drives the
   * narrow header's "N filters · Clear"; 0 hides it.
   */
  filterCount?: number;
  /** Checkboxes for batch actions and one-tap Confirm; off for a viewer who may not change bookings. */
  selectable?: boolean;
  /** The tabs over the rows; they stay in place in every state. */
  tabs?: React.ReactNode;
  /** The site has no bookings at all: the first-booking screen, whatever tab is open. */
  siteEmpty?: boolean;
  /** Empty-state title when the viewer added nothing to the tab, or only searched. */
  emptyTitle?: string;
  /** What the no-results state offers first; "Clear filters" when omitted. */
  clearLabel?: string;
  /** "Show the form" in the no-bookings state, for those who may open Settings. */
  onShowForm?: () => void;
  /** Rows ordered by the visit: a heading per day. */
  groupByDay?: boolean;
  now?: Date;
  onOpenCustomer?: (customerId: number) => void;
}

// ─── BookingsList ─────────────────────────────────────────────────────────────

export function BookingsList({
  siteTimezone,
  locale,
  selectedId,
  onRowClick,
  onRowAction,
  hasFilter = false,
  onClearFilters,
  onCreateBooking,
  noResultsDescription,
  removeLastFilter,
  footer,
  filterParams = {},
  orderby,
  order,
  selectedIds = new Set(),
  onCheck,
  onCheckAll,
  onToggle,
  onToggleAll,
  filterCount = 0,
  selectable = true,
  tabs,
  siteEmpty = false,
  emptyTitle,
  clearLabel,
  onShowForm,
  groupByDay = false,
  now,
  onOpenCustomer,
}: BookingsListProps) {
  // Merge alias props
  const effectiveOnCheck = onToggle ?? onCheck;
  const cardRef = React.useRef<HTMLDivElement>(null);
  // keepPreviousData: the page's own useBookings(requestParams) call passes the same options —
  // one query, one observer config (BookingsListPage.dedup.test.tsx).
  const {
    isFetching = false,
    isPlaceholderData = false,
    isError,
    error,
    data,
    refetch,
  } = useBookings(filterParams, { keepPreviousData: true }) as {
    isFetching?: boolean;
    isPlaceholderData?: boolean;
    isError: boolean;
    error?: unknown;
    data?: { data: BookingEntity[]; totalItems: number; totalPages: number };
    refetch?: () => unknown;
  };
  const bookings = data?.data ?? [];
  const totalItems = data?.totalItems ?? 0;

  // While the next request runs (isPlaceholderData), TanStack hands back the PREVIOUS result, but
  // hasFilter, the sentence and "Remove …" already describe the NEW URL. The empty state keeps what
  // it said for the last settled result, so it can't flip — "No bookings yet" after Clear filters,
  // a vanished Remove button, a sentence about data not fetched yet — before the data does.
  const emptyViewNow = {
    hasFilter,
    description: noResultsDescription,
    removeLastLabel: removeLastFilter?.label ?? null,
    title: emptyTitle,
    clearLabel,
    siteEmpty,
  };
  const settledEmptyViewRef = React.useRef(emptyViewNow);
  if (!isPlaceholderData) settledEmptyViewRef.current = emptyViewNow;
  const emptyView = settledEmptyViewRef.current;

  // An error wins over rows still held from the previous request — they are not the answer.
  const state = isError
    ? 'error'
    : data === undefined
      ? 'loading'
      : bookings.length === 0
        ? emptyView.hasFilter && !emptyView.siteEmpty ? 'no-results' : 'no-bookings'
        : 'rows';

  // What is on screen (rows, or an empty state) belongs to the previous filters/page/sort while
  // the new request runs. A background refresh of the same request (no placeholder) stays quiet.
  const refreshing = useDelayedFlag(
    state !== 'error' && state !== 'loading' && isPlaceholderData && isFetching,
    REFRESH_BUSY_DELAY_MS,
  );

  // Sort direction for aria-sort
  const ariaSort = (col: string): 'ascending' | 'descending' | 'none' => {
    if (orderby !== col) return 'none';
    return order === 'asc' ? 'ascending' : 'descending';
  };

  let content: React.ReactNode;
  if (state === 'loading') {
    content = <BookingsSkeleton ariaSort={ariaSort} />;
  } else if (state === 'error') {
    content = (
      <LoadError
        title={__('Bookings didn’t load', 'minpin')}
        error={error}
        onRetry={refetch ? () => void refetch() : undefined}
        isRetrying={isFetching}
      />
    );
  } else if (state === 'no-results') {
    const actions: EmptyStateAction[] = [];
    const heldLabel = emptyView.removeLastLabel;
    if (heldLabel !== null) {
      actions.push({
        label: sprintf(__('Remove “%s”', 'minpin'), heldLabel),
        // Runs only while the page still offers that same filter: a held button must never remove a
        // different one (the handler itself always comes from the current props).
        onClick: () => {
          if (removeLastFilter && removeLastFilter.label === heldLabel) removeLastFilter.onClick();
        },
        variant: 'outline',
      });
      if (onClearFilters) actions.push({ label: __('Clear all filters', 'minpin'), onClick: onClearFilters, variant: 'ghost' });
    } else if (onClearFilters) {
      actions.push({ label: emptyView.clearLabel ?? __('Clear filters', 'minpin'), onClick: onClearFilters, variant: 'outline' });
      if (onCreateBooking) actions.push({ label: __('New booking', 'minpin'), onClick: onCreateBooking });
    }
    content = (
      <EmptyState
        icon={IconCalendarSearch}
        pose="think"
        title={emptyView.title ?? __('No matching bookings', 'minpin')}
        description={emptyView.description}
        actions={actions}
      />
    );
  } else if (state === 'no-bookings') {
    content = (
      <EmptyState
        icon={IconCalendarPlus}
        pose="wave"
        title={__('No bookings yet', 'minpin')}
        description={onCreateBooking
          ? __('Your first booking will appear here. Add one yourself or show customers the booking form.', 'minpin')
          : __('The first booking will appear here.', 'minpin')}
        actions={[
          ...(onShowForm ? [{ label: __('Show the form', 'minpin'), onClick: onShowForm, variant: 'outline' as const }] : []),
          ...(onCreateBooking ? [{ label: __('New booking', 'minpin'), onClick: onCreateBooking }] : []),
        ]}
      />
    );
  } else {
    const allChecked = bookings.every((b) => selectedIds.has(b.id));
    const someChecked = bookings.some((b) => selectedIds.has(b.id));
    const indeterminate = someChecked && !allChecked;
    const selectedOnPage = bookings.filter((b) => selectedIds.has(b.id)).length;
    const allIds = bookings.map((b) => b.id);
    const handleCheckAllChange = (checked: boolean) => {
      if (onToggleAll) {
        onToggleAll(checked ? allIds : []);
      } else {
        onCheckAll?.(checked);
      }
    };
    // While the next request runs, these rows belong to the previous filters/page and are about to
    // leave the screen: `inert` stops ticking them (keyboard too — pointer-events alone doesn't) and
    // Select all. Only the grid, not the card body: the pager below keeps its focus while paging.
    // A spread because the admin build types JSX with React 18's attribute list, which lacks `inert`;
    // the value must be `true` (Preact assigns dom.inert — an empty string would read as false).
    const inertWhileHeld = isPlaceholderData ? { inert: true } : {};
    const visitRange = { from: filterParams.slot_from, to: filterParams.slot_to };
    const page = filterParams.page ?? 1;
    const days = groupByDay
      ? groupByVisitDay(bookings, { timeZone: siteTimezone ?? 'UTC', locale: locale ?? 'en-US', now: now ?? new Date(), range: visitRange })
      : null;
    const focusCard = () => cardRef.current?.focus();
    const grid = (rows: BookingEntity[], day?: BookingDay) => {
      const checked = rows.filter((b) => selectedIds.has(b.id)).length;
      return (
        <div
          role="grid"
          aria-label={day ? sprintf(/* translators: %s: a day, e.g. "Today, December 25". */ __('Bookings: %s', 'minpin'), day.title) : __('Bookings', 'minpin')}
          aria-rowcount={day ? undefined : totalItems}
          className="bookings-grid"
        >
          <BookingsGridHead
            checked={checked === rows.length}
            indeterminate={checked > 0 && checked < rows.length}
            ariaSort={ariaSort}
            onCheckedChange={day
              // One day's checkbox leaves what is chosen on the other days alone.
              ? (on) => {
                const ids = new Set(selectedIds);
                for (const { id } of rows) { if (on) ids.add(id); else ids.delete(id); }
                onToggleAll?.([...ids]);
              }
              : handleCheckAllChange}
            selectable={selectable}
            day={day?.title}
          />
          <div role="rowgroup">
            {rows.map((booking) => (
              <BookingRow
                key={booking.id}
                booking={booking}
                selected={booking.id === selectedId}
                siteTimezone={siteTimezone}
                locale={locale}
                isChecked={selectedIds.has(booking.id)}
                onCheck={effectiveOnCheck}
                selectable={selectable}
                onClick={(id) => onRowClick?.(id)}
                onAction={(action, id) => onRowAction?.(action, id)}
                timeOnly={day !== undefined}
                visitRange={visitRange}
                canConfirm={selectable}
                onConfirmed={focusCard}
                onOpenCustomer={onOpenCustomer}
              />
            ))}
          </div>
        </div>
      );
    };
    content = (
      <>
        {/* Task 3 round 2: below the 1040px pane the desktop grid head is
            hidden (CSS) — this select-all + count + filter-count header
            takes its place, inside the same .bookings-card, above the rows. */}
        <BookingsNarrowHead
          checked={allChecked}
          indeterminate={indeterminate}
          onCheckedChange={handleCheckAllChange}
          totalItems={totalItems}
          selectedCount={selectedOnPage}
          filterCount={filterCount}
          onClearFilters={onClearFilters}
          checkInert={isPlaceholderData}
          selectable={selectable}
        />
        <div {...inertWhileHeld}>
          {/* aria-live result count for screen readers */}
          <span className="visually-hidden" aria-live="polite">
            {sprintf(_n('%d booking', '%d bookings', totalItems, 'minpin'), totalItems)}
          </span>
          {days === null ? grid(bookings) : days.map((day, index) => {
            // A day cut by the edge of the page: its rows here are not all of its bookings.
            const cut = (index === 0 && page > 1) || (index === days.length - 1 && page < (data?.totalPages ?? 1));
            return (
              <section key={day.key} className="bk-day" aria-label={day.title}>
                <h2 className="bk-day__title">
                  {day.title}
                  {!cut && (
                    <span className="bk-day__count">
                      {sprintf(_n('%d booking', '%d bookings', day.bookings.length, 'minpin'), day.bookings.length)}
                    </span>
                  )}
                </h2>
                {grid(day.bookings, day)}
              </section>
            );
          })}
        </div>
      </>
    );
  }

  // The card contract (background/border/radius/shadow/overflow) lives
  // unconditionally on .bookings-card now — the old
  // .bookings-card--state modifier carried that CSS only for the non-rows
  // states and is now dead weight (design guard: tests/js/design/
  // table-system.test.ts's card-contract check on the top-level rule).
  const cardClassName = [
    'bookings-card',
    refreshing ? 'is-refreshing' : '',
  ]
    .filter(Boolean)
    .join(' ');

  return (
    <div ref={cardRef} tabIndex={-1} className={cardClassName} aria-busy={state === 'loading' || refreshing ? 'true' : 'false'}>
      <div className="bookings-card__progress" aria-hidden="true" />
      {tabs && !(state === 'no-bookings' && emptyView.siteEmpty) && <div className="bk-tabs">{tabs}</div>}
      <div className="bookings-card__body">
        {content}
        {state === 'rows' && footer}
      </div>
    </div>
  );
}
