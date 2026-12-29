import React from 'react';
import { __ } from '@wordpress/i18n';
import { Segmented } from '@web/components/ui/Segmented';
import type { StatusCounts } from '@core/catalog/facts';

export type StatusFilter = 'all' | 'active' | 'inactive' | 'trashed';

const STATUSES: readonly string[] = ['all', 'active', 'inactive', 'trashed'] satisfies StatusFilter[];

/** A status out of the address, where anything may stand. */
export const statusFilterOf = (value: string): StatusFilter => (STATUSES.includes(value) ? (value as StatusFilter) : 'all');

/** The status each tab asks the server for. */
export const STATUS_PARAM: Record<Exclude<StatusFilter, 'all'>, string> = {
  active: 'published',
  inactive: 'draft',
  trashed: 'trashed',
};

interface Props {
  value: StatusFilter;
  onChange: (value: StatusFilter) => void;
  /** Left out while the numbers are not known exactly. */
  counts?: StatusCounts | null;
}

export function StatusTabs({ value, onChange, counts }: Props) {
  const options = [
    { id: 'all', label: __('All', 'minpin') },
    { id: 'active', label: __('Active', 'minpin') },
    { id: 'inactive', label: __('Inactive', 'minpin') },
    { id: 'trashed', label: __('Trashed', 'minpin') },
  ].map((option) => ({ ...option, count: counts?.[option.id as StatusFilter] }));
  return (
    <Segmented
      options={options}
      value={value}
      onChange={(id) => onChange(id as StatusFilter)}
      ariaLabel={__('Status', 'minpin')}
    />
  );
}
