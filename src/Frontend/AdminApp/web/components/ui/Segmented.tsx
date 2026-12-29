// src/Frontend/AdminApp/web/components/ui/Segmented.tsx
import React from 'react';

export interface SegmentedOption {
  id: string;
  label: string;
  /** Shown muted after the label (under it when the segment is narrow). */
  count?: number;
}

interface Props {
  options: SegmentedOption[];
  value: string | null;
  onChange: (id: string) => void;
  /** Names the group for screen readers, e.g. "Status". */
  ariaLabel?: string;
}

/** One choice out of a few, all in sight. On phone the segments share the full width equally. */
export function Segmented({ options, value, onChange, ariaLabel }: Props) {
  return (
    <div className="seg" role="group" aria-label={ariaLabel}>
      {options.map((option) => (
        <button
          key={option.id}
          type="button"
          className="seg__item"
          aria-pressed={option.id === value}
          onClick={() => onChange(option.id)}
        >
          <span>{option.label}</span>
          {option.count !== undefined && <span className="seg__count">{option.count}</span>}
        </button>
      ))}
    </div>
  );
}
