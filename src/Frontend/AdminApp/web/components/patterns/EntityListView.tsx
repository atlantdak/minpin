// src/Frontend/AdminApp/web/components/patterns/EntityListView.tsx
import React, { useState, useEffect, type ReactNode } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { EmptyState } from '@web/components/feedback/EmptyState';
import { LoadError, type LoadErrorProps } from '@web/components/feedback/LoadError';
import { Menu, type MenuItem } from '@web/components/ui/Menu';
import { useMediaQuery } from '@web/hooks/useMediaQuery';
import { useDelayedFlag } from '@web/hooks/useDelayedFlag';
import { Sk } from '@web/components/feedback/Skeleton';

/** The catalog layout turns its table into cards here: below it five columns no longer fit beside the rail. */
export const CATALOG_NARROW = '(max-width: 1120px)';

const SK_WIDTHS = [
  [72, 38, 28, 36],
  [52, 55, 24, 42],
  [78, 44, 32, 30],
  [62, 48, 36, 38],
  [68, 42, 26, 44],
];

function LeadSkeleton({ widths }: { widths: number[] }) {
  return (
    <div className="cat-lead sk-names">
      <span className="cat-lead__media"><Sk w={36} h={36} className="sk-round" /></span>
      <div className="sk-names"><Sk w={`${widths[0]}%`} /><Sk w={`${widths[1]}%`} h={12} /></div>
    </div>
  );
}

function TableSkeleton<T>({ columns }: { columns: Column<T>[] }) {
  return (
    <table className="elv__table elv__table--sk">
      <thead>
        <tr>
          {columns.map((col) => (
            <th key={col.key} className={col.hideOnTablet ? 'col-hide-tab' : ''}>{col.label}</th>
          ))}
        </tr>
      </thead>
      <tbody>
        {SK_WIDTHS.map((widths, i) => (
          <tr key={i}>
            {columns.map((col, j) => (
              <td key={col.key} className={col.hideOnTablet ? 'col-hide-tab' : ''}>
                <Sk w={`${widths[j % 4]}%`} />
              </td>
            ))}
          </tr>
        ))}
      </tbody>
    </table>
  );
}

/**
 * RowActionsMenu — the single "⋯" row-action button shared by every table
 * (Task 7 controller addition: Services/Employees/Locations/Coupons rows now
 * look identical to the Bookings row's "⋯" menu instead of showing separate
 * text buttons). Renders nothing when the row offers no actions (e.g. an
 * active Service row today) — no placeholder control shown for it.
 */
function RowActionsMenu<T>({
  row,
  rowActions,
  rowActionsLabel,
}: {
  row: T;
  rowActions: (row: T) => MenuItem[];
  rowActionsLabel?: (row: T) => string;
}) {
  const items = rowActions(row);
  if (!items || items.length === 0) return null;
  const label = rowActionsLabel ? rowActionsLabel(row) : String((row as { id: number | string }).id);
  return (
    <Menu
      trigger={
        <button
          type="button"
          className="row-actions-trigger"
          aria-label={sprintf(/* translators: %s: name of the record. */ __('Actions for %s', 'minpin'), label)}
          onClick={(e) => e.stopPropagation()}
        >
          ⋯
        </button>
      }
      items={items}
      align="end"
      ariaLabel={sprintf(/* translators: %s: name of the record. */ __('Actions for %s', 'minpin'), label)}
    />
  );
}

function useIsMobile(): boolean {
  const [isMobile, setIsMobile] = useState(false);
  useEffect(() => {
    if (typeof window.matchMedia !== 'function') return;
    const mq = window.matchMedia('(max-width: 767px)');
    setIsMobile(mq.matches);
    const handler = (e: MediaQueryListEvent) => setIsMobile(e.matches);
    mq.addEventListener('change', handler);
    return () => mq.removeEventListener('change', handler);
  }, []);
  return isMobile;
}

export interface Column<T> {
  key: string;
  label: string;
  primary?: boolean;
  subtext?: (row: T) => React.ReactNode;
  /** render is required for mobile card path and columns-based desktop path.
   *  On the rowRender path (desktop), this is never called for tbody — pass `() => null`
   *  if you only intend to use rowRender. The Column type keeps render required to preserve
   *  backwards compatibility and ensure mobile cards always have a renderer. */
  render: (row: T) => React.ReactNode;
  hideOnTablet?: boolean;
  /**
   * Catalog layout (`lead`), narrow rows: `badge` sits beside the name, `hidden` is left out
   * (the lead already says it), otherwise the column is a labelled fact.
   */
  card?: 'badge' | 'hidden' | 'wide';
}

/** The first cell of the catalog layout: a picture, a name that opens the row, a quiet second line. */
export interface RowLead {
  media?: ReactNode;
  title: ReactNode;
  sub?: ReactNode;
  /** Address of the row's page. A plain click goes through `onRowClick`; a new tab uses this. */
  href?: string;
}

export interface EntityListViewProps<T extends { id: number | string }> {
  columns: Column<T>[];
  rows: T[];
  total: number;
  isLoading?: boolean;
  /** The rows answer the previous search or page; the new ones are on their way. */
  isRefreshing?: boolean;
  loadingState?: React.ReactNode;
  emptyState?: React.ReactNode;
  emptyIcon?: React.ComponentType<{ size?: number; color?: string }>;
  emptyTitle?: string;
  emptyDescription?: string;
  emptyAction?: { label: string; onClick: () => void };
  /** Set while a search is on: an empty result is then "nothing found", not "nothing yet". */
  search?: { onClear: () => void };
  onRowClick?: (row: T) => void;
  pagination?: { page: number; pageSize: number; onChange: (page: number) => void; totalPages?: number };
  /**
   * Row actions, returned as a list of Menu items (Task 7: unified "⋯" menu
   * across every table). Return an empty array when the row has no actions —
   * no button is rendered for that row (e.g. an active Service row today).
   */
  rowActions?: (row: T) => MenuItem[];
  /** Accessible name for the row's "⋯" trigger ("Actions for {name}"); defaults to the row id. */
  rowActionsLabel?: (row: T) => string;
  toolbar?: React.ReactNode;
  /**
   * Custom row renderer for desktop/tablet table body. Mobile card path unchanged.
   * When provided, overrides the built-in columns-based <tr> generation on desktop.
   * The callback receives per-row ARIA context; the caller is responsible for
   * rendering a <tr> with role="row" and forwarding aria-selected.
   *
   * Spec §3.1 — used by BookingsList to compose BookingRow as the row renderer.
   * The caller is also responsible for setting a stable `key` on the returned
   * element so React can reconcile the list correctly.
   */
  rowRender?: (row: T, context: { isSelected: boolean }) => ReactNode;
  /**
   * Selected row id (for aria-selected on rowRender path). Undefined = no selection.
   * Spec §9.2.
   */
  selectedId?: number | string;
  /**
   * Turns on the catalog layout: the lead is the first column, `columns` are the rest, the toolbar
   * stays in place while loading and when nothing matches, and the table becomes cards at
   * CATALOG_NARROW instead of 767px.
   */
  lead?: (row: T) => RowLead;
  /** The rows did not arrive: shown instead of the empty state. Catalog layout only. */
  failed?: LoadErrorProps | false;
  /** Header of the lead column. */
  leadLabel?: string;
  /** One visible button before the "⋯" menu, on wide tables only; keep the same action in the menu. */
  rowExtra?: (row: T) => ReactNode;
}

function Lead({ media, title, sub, href }: RowLead) {
  const name = href ? (
    <a
      href={href}
      className="cat-lead__name"
      onClick={(e) => {
        if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) e.stopPropagation();
        else e.preventDefault(); // the row's own click handler opens it
      }}
    >
      {title}
    </a>
  ) : <span className="cat-lead__name">{title}</span>;
  return (
    <div className="cat-lead">
      {/* Decoration: the name beside it says the same. */}
      {media && <span className="cat-lead__media" aria-hidden="true">{media}</span>}
      <div className="cat-lead__text">
        {name}
        {sub ? <div className="cat-lead__sub">{sub}</div> : null}
      </div>
    </div>
  );
}

const stop = (e: React.MouseEvent) => e.stopPropagation();

function CatalogRows<T extends { id: number | string }>({
  columns, rows, isLoading, onRowClick, rowActions, rowActionsLabel, rowExtra, lead, leadLabel,
}: EntityListViewProps<T>) {
  const narrow = useMediaQuery(CATALOG_NARROW);
  const hasActions = !!(rowActions || rowExtra);

  if (narrow && isLoading) {
    return (
      <div className="cat-cards" aria-hidden="true">
        {SK_WIDTHS.map((widths, i) => (
          <div key={i} className="cat-card">
            <div className="cat-card__top"><LeadSkeleton widths={widths} /></div>
            <div className="cat-card__facts">
              {[2, 3].map((n) => <div key={n} className="sk-lines"><Sk w="40%" h={12} /><Sk w={`${widths[n] * 2}%`} /></div>)}
            </div>
          </div>
        ))}
      </div>
    );
  }

  if (narrow) {
    const badges = columns.filter((c) => c.card === 'badge');
    const facts = columns.filter((c) => !c.card || c.card === 'wide');
    return (
      <ul className="cat-cards">
        {rows.map((row) => (
          <li key={row.id} className="cat-card" onClick={() => onRowClick?.(row)}>
            <div className="cat-card__top">
              <Lead {...lead!(row)} />
              <div className="cat-card__side">
                {badges.map((col) => <React.Fragment key={col.key}>{col.render(row)}</React.Fragment>)}
                {rowActions && (
                  <span onClick={stop}>
                    <RowActionsMenu row={row} rowActions={rowActions} rowActionsLabel={rowActionsLabel} />
                  </span>
                )}
              </div>
            </div>
            {facts.length > 0 && (
              <dl className="cat-card__facts">
                {facts.map((col) => (
                  <div key={col.key} className={col.card === 'wide' ? 'cat-card__wide' : undefined}>
                    <dt>{col.label}</dt>
                    <dd>{col.render(row)}</dd>
                  </div>
                ))}
              </dl>
            )}
          </li>
        ))}
      </ul>
    );
  }

  return (
    <table className="elv__table elv__table--cat">
      <thead>
        <tr>
          <th scope="col">{leadLabel}</th>
          {columns.map((col) => <th key={col.key} scope="col">{col.label}</th>)}
          {hasActions && <th scope="col"><span className="visually-hidden">{__('Actions', 'minpin')}</span></th>}
        </tr>
      </thead>
      <tbody>
        {isLoading ? SK_WIDTHS.map((widths, i) => (
          <tr key={i} aria-hidden="true">
            {[null, ...columns, ...(hasActions ? [null] : [])].map((_, j) => (
              <td key={j}>{j === 0 ? <LeadSkeleton widths={widths} /> : <Sk w={`${widths[j % 4]}%`} />}</td>
            ))}
          </tr>
        )) : rows.map((row) => (
          <tr key={row.id} onClick={() => onRowClick?.(row)}>
            <td><Lead {...lead!(row)} /></td>
            {columns.map((col) => <td key={col.key}>{col.render(row)}</td>)}
            {hasActions && (
              <td className="elv__actions-cell" onClick={stop}>
                <div className="cat-actions">
                  {rowExtra?.(row)}
                  {rowActions && <RowActionsMenu row={row} rowActions={rowActions} rowActionsLabel={rowActionsLabel} />}
                </div>
              </td>
            )}
          </tr>
        ))}
      </tbody>
    </table>
  );
}

export function EntityListView<T extends { id: number | string }>(props: EntityListViewProps<T>) {
  const { columns, rows, isLoading, loadingState, emptyState, emptyIcon, emptyTitle, emptyDescription, emptyAction, search, onRowClick, pagination, rowActions, rowActionsLabel, toolbar, rowRender, selectedId, lead, failed } = props;
  const isMobile = useIsMobile();
  const refreshing = useDelayedFlag(props.isRefreshing === true);

  if (isLoading && !lead) return (
    <div className="elv elv--loading">
      {loadingState ?? <TableSkeleton columns={columns} />}
    </div>
  );
  const empty = emptyState ?? (search ? (
    <EmptyState
      pose="think"
      title={__('Nothing found', 'minpin')}
      description={__('Check the spelling or try a shorter search.', 'minpin')}
      actions={[{ label: __('Clear search', 'minpin'), onClick: search.onClear, variant: 'outline' }]}
    />
  ) : (
    <EmptyState
      pose="wave"
      title={emptyTitle ?? __('No items', 'minpin')}
      description={emptyDescription}
      action={emptyAction}
      icon={emptyIcon}
    />
  ));

  if (lead) return (
    <section className={`elv elv--cat${refreshing ? ' is-refreshing' : ''}`} aria-busy={isLoading || refreshing || undefined}>
      <div className="bookings-card__progress" aria-hidden="true" />
      {toolbar && <div className="cat-toolbar">{toolbar}</div>}
      <div className="elv__rows">{failed ? <LoadError {...failed} /> : !isLoading && rows.length === 0 ? empty : <CatalogRows {...props} />}</div>
      {!failed && !isLoading && rows.length > 0 && pagination && <Pager {...pagination} />}
    </section>
  );
  if (rows.length === 0) return <div className="elv elv--empty">{empty}</div>;

  const primary = columns.find((c) => c.primary) ?? columns[0];

  return (
    <div className="elv">
      {/* Task 6 — one table design system: the redundant "N items" bar is gone
          (the page subtitle already states the count); the toolbar slot only
          renders when a caller actually passes one, so every table starts
          with its header row. */}
      {toolbar && <div className="elv__toolbar">{toolbar}</div>}

      {/* Desktop/tablet: table (hidden on mobile)
          TODO(5b-3b-m7): Up/Down arrow-key roving-tabindex focus management deferred. */}
      {!isMobile && (
        <table
          className="elv__table"
          role="grid"
        >
          <thead>
            <tr>
              {columns.map((col) => (
                <th key={col.key} className={col.hideOnTablet ? 'col-hide-tab' : ''}>{col.label}</th>
              ))}
              {/* Only render the actions header column on the columns-based path */}
              {!rowRender && rowActions && <th style={{ width: 80 }}></th>}
            </tr>
          </thead>
          <tbody>
            {rowRender
              ? /* rowRender path: caller owns <tr> creation + a11y */
                rows.map((row) => rowRender(row, { isSelected: row.id === selectedId }))
              : /* columns-based path: built-in <tr> generation */
                rows.map((row) => (
                  <tr key={row.id} onClick={() => onRowClick?.(row)}>
                    {columns.map((col) => (
                      <td key={col.key} className={col.hideOnTablet ? 'col-hide-tab' : ''}>
                        {col.render(row)}
                        {col.subtext && <div className="elv__row-sub">{col.subtext(row)}</div>}
                      </td>
                    ))}
                    {rowActions && (
                      <td className="elv__actions-cell" onClick={(e) => e.stopPropagation()}>
                        <RowActionsMenu row={row} rowActions={rowActions} rowActionsLabel={rowActionsLabel} />
                      </td>
                    )}
                  </tr>
                ))
            }
          </tbody>
        </table>
      )}

      {/* Mobile: card list (shown on mobile) */}
      {isMobile && (
        <div className="elv__cards">
          {rows.map((row) => (
            <div key={row.id} className="elv-card" onClick={() => onRowClick?.(row)}>
              <div className="elv-card__top">
                <div>
                  <div className="elv-card__name">{primary.render(row)}</div>
                  {primary.subtext && <div className="elv-card__sub">{primary.subtext(row)}</div>}
                </div>
                {rowActions && (
                  <div onClick={(e) => e.stopPropagation()}>
                    <RowActionsMenu row={row} rowActions={rowActions} rowActionsLabel={rowActionsLabel} />
                  </div>
                )}
              </div>
              <div className="elv-card__meta">
                {columns.filter((c) => c !== primary).map((col) => (
                  <span key={col.key}><strong>{col.label}:</strong> {col.render(row)}</span>
                ))}
              </div>
            </div>
          ))}
        </div>
      )}

      {pagination && <Pager {...pagination} />}
    </div>
  );
}

function Pager({ page, onChange, totalPages = 1 }: NonNullable<EntityListViewProps<{ id: number }>['pagination']>) {
  if (totalPages <= 1) return null;
  return (
    <div className="elv__pagination flex items-center justify-end gap-3">
      <button type="button" className="btn btn--subtle btn--sm" disabled={page <= 1} onClick={() => onChange(page - 1)}>
        {__('Previous', 'minpin')}
      </button>
      <span className="text-body text-ink-muted tabular-nums">{sprintf(/* translators: 1: page, 2: all pages. */ __('Page %1$d of %2$d', 'minpin'), page, totalPages)}</span>
      <button type="button" className="btn btn--subtle btn--sm" disabled={page >= totalPages} onClick={() => onChange(page + 1)}>
        {__('Next', 'minpin')}
      </button>
    </div>
  );
}
