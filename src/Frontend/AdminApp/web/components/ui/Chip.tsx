import * as React from 'react';

export interface ChipProps {
  id: string;
  label: React.ReactNode;
  active?: boolean;
  count?: number | null;
  icon?: React.ReactNode;
  disabled?: boolean;
  onClick?: (id: string) => void;
}

export const Chip = React.forwardRef<HTMLButtonElement, ChipProps>(function Chip(
  { id, label, active, count, icon, disabled, onClick },
  ref,
) {
  return (
    <button
      ref={ref}
      type="button"
      className={['chip', active ? 'chip--active' : ''].filter(Boolean).join(' ')}
      aria-pressed={active}
      disabled={disabled}
      onClick={() => onClick?.(id)}
    >
      {icon && (
        <span className="chip__icon" aria-hidden="true">
          {icon}
        </span>
      )}
      <span>{label}</span>
      {count != null && <span className="chip__count">{count}</span>}
    </button>
  );
});

export interface ChipGroupItem extends Omit<ChipProps, 'onClick'> {}
export interface ChipGroupProps {
  ariaLabel: string;
  items: ChipGroupItem[];
  activeId?: string;
  onSelect: (id: string) => void;
  className?: string;
}

export function ChipGroup({ ariaLabel, items, activeId, onSelect, className }: ChipGroupProps) {
  return (
    <div
      role="group"
      aria-label={ariaLabel}
      className={['chip-group', className].filter(Boolean).join(' ')}
    >
      {items.map((it) => (
        <Chip key={it.id} {...it} active={it.id === activeId} onClick={onSelect} />
      ))}
    </div>
  );
}
