// src/Frontend/AdminApp/web/components/patterns/FilterBar.tsx
import React from 'react';
import { __ } from '@wordpress/i18n';
import { Segmented } from '@web/components/ui/Segmented';
import { IconSearch } from '@web/components/ui/Icons';

interface Chip { id: string; label: string; active?: boolean; onClick?: () => void; }
interface Props {
  searchValue?: string;
  searchPlaceholder?: string;
  onSearchChange?: (v: string) => void;
  chips?: Chip[];
  extra?: React.ReactNode;
}

export function FilterBar({ searchValue = '', searchPlaceholder, onSearchChange, chips = [], extra }: Props) {
  return (
    <div className="filter-bar">
      <div className="filter-bar__search">
        <span className="filter-bar__search-icon" aria-hidden="true">
          <IconSearch size={14} />
        </span>
        <input
          type="search"
          className="bk-input"
          value={searchValue}
          placeholder={searchPlaceholder ?? __('Search…', 'minpin')}
          onChange={(e) => onSearchChange?.(e.target.value)}
        />
      </div>
      {chips.length > 0 && (
        <Segmented
          options={chips}
          value={chips.find((c) => c.active)?.id ?? null}
          onChange={(id) => chips.find((c) => c.id === id)?.onClick?.()}
          ariaLabel={__('Status', 'minpin')}
        />
      )}
      {extra}
    </div>
  );
}
