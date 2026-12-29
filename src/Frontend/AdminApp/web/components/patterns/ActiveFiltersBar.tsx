import * as React from 'react';
import { __ } from '@wordpress/i18n';

export interface ActiveFilter {
  id: string;
  label: React.ReactNode;
  value: React.ReactNode;
}

export interface ActiveFiltersBarProps {
  filters: ActiveFilter[];
  onRemove: (id: string) => void;
  onClearAll: () => void;
}

export function ActiveFiltersBar({ filters, onRemove, onClearAll }: ActiveFiltersBarProps) {
  if (filters.length === 0) return null;
  return (
    <div className="active-filters" role="group" aria-label={__('Active filters', 'minpin')}>
      <span className="active-filters__label">{__('Applied:', 'minpin')}</span>
      {filters.map((f) => (
        <span key={f.id} className="af-chip">
          <span className="af-chip__key">{f.label}:</span>
          <span className="af-chip__val">{f.value}</span>
          <button
            type="button"
            className="af-chip__x"
            aria-label={`${__('Remove', 'minpin')} ${typeof f.label === 'string' ? f.label : f.id}`}
            onClick={() => onRemove(f.id)}
          >
            ×
          </button>
        </span>
      ))}
      <button type="button" className="af-clear" onClick={onClearAll}>
        {__('Clear all', 'minpin')}
      </button>
    </div>
  );
}
