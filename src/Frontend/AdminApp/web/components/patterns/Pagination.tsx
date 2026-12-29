import { __, sprintf } from '@wordpress/i18n';
import * as React from 'react';

export interface PaginationProps {
  page: number;
  pageCount: number;
  totalItems: number;
  pageSize: number;
  pageSizes?: number[];
  onPageChange: (p: number) => void;
  onPageSizeChange: (s: number) => void;
  className?: string;
  /** Task 6: appended to the summary as "· Times in {label}" (e.g. "Europe/Kyiv"). */
  timezoneLabel?: string;
}

function pageWindow(current: number, total: number): (number | 'ellipsis')[] {
  if (total <= 7) return Array.from({ length: total }, (_, i) => i + 1);
  const out: (number | 'ellipsis')[] = [1];
  const left = Math.max(2, current - 1);
  const right = Math.min(total - 1, current + 1);
  if (left > 2) out.push('ellipsis');
  for (let p = left; p <= right; p++) out.push(p);
  if (right < total - 1) out.push('ellipsis');
  out.push(total);
  return out;
}

export function Pagination({
  page,
  pageCount,
  totalItems,
  pageSize,
  pageSizes = [25, 50, 100],
  onPageChange,
  onPageSizeChange,
  className,
  timezoneLabel,
}: PaginationProps) {
  const start = (page - 1) * pageSize + 1;
  const end = Math.min(page * pageSize, totalItems);
  const win = pageWindow(page, pageCount);
  return (
    <nav
      className={['pagination', className].filter(Boolean).join(' ')}
      aria-label={__('Pagination', 'minpin')}
    >
      <span className="pagination__summary">
        {/* translators: 1: first row, 2: last row, 3: all rows. */ sprintf(__('%1$s–%2$s of %3$s', 'minpin'), String(start), String(end), String(totalItems))}
        {timezoneLabel ? ` · ${sprintf(/* translators: %s: time zone. */ __('Times in %s', 'minpin'), timezoneLabel)}` : ''}
      </span>
      <div className="pagination__controls">
        <button
          type="button"
          className="pg-btn"
          disabled={page <= 1}
          onClick={() => onPageChange(page - 1)}
          aria-label={__('Previous page', 'minpin')}
        >
          ‹
        </button>
        <span className="pagination__pages">
          {win.map((p, i) =>
            p === 'ellipsis' ? (
              <span key={`e${i}`} className="pg-ellipsis">
                …
              </span>
            ) : (
              <button
                key={p}
                type="button"
                className={['pg-btn', p === page ? 'is-active' : ''].filter(Boolean).join(' ')}
                aria-current={p === page ? 'page' : undefined}
                onClick={() => onPageChange(p)}
              >
                {p}
              </button>
            ),
          )}
        </span>
        <button
          type="button"
          className="pg-btn"
          disabled={page >= pageCount}
          onClick={() => onPageChange(page + 1)}
          aria-label={__('Next page', 'minpin')}
        >
          ›
        </button>
        {/* A single offered page size has nothing to choose between — the
            control would be a dropdown with one option, not a real control. */}
        {pageSizes.length > 1 && (
          <label className="pagination__size">
            <span className="visually-hidden">{__('per page', 'minpin')}</span>
            <select
              className="bk-select"
              aria-label={__('Items per page', 'minpin')}
              value={pageSize}
              onInput={(e) => onPageSizeChange(Number((e.target as HTMLSelectElement).value))}
            >
              {pageSizes.map((s) => (
                <option key={s} value={s}>
                  {sprintf(/* translators: %d: rows on a page. */ __('%d / page', 'minpin'), s)}
                </option>
              ))}
            </select>
          </label>
        )}
      </div>
    </nav>
  );
}
