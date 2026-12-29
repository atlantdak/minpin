// src/Frontend/AdminApp/web/components/feedback/EmptyState.tsx
import React from 'react';
import { IconPackageOpen } from '@web/components/ui/Icons';
import { Mascot, type MascotPose } from '@web/components/ui/Mascot';

export interface EmptyStateAction {
  label: string;
  onClick: () => void;
  /** Button look; primary when omitted. */
  variant?: 'primary' | 'outline' | 'ghost';
  disabled?: boolean;
}

interface Props {
  title: string;
  description?: React.ReactNode;
  /** One primary button — the original API (Schedules, Customers, EntityListView). */
  action?: { label: string; onClick: () => void };
  /** Several buttons, in order, each with its own variant. */
  actions?: EmptyStateAction[];
  icon?: React.ComponentType<{ size?: number; color?: string }>;
  /**
   * The mascot instead of the icon tile: `wave` for an empty list, `think` when
   * nothing was found or a load failed (the default for `tone="warning"`),
   * `flat` for a small spot inside a card.
   */
  pose?: MascotPose;
  /** `warning` is for a failed load: calm, not red. */
  tone?: 'brand' | 'warning';
  /** Rendered below the actions — e.g. a "Technical details" disclosure. */
  children?: React.ReactNode;
}

export function EmptyState({
  title,
  description,
  action,
  actions,
  icon: Icon = IconPackageOpen,
  tone = 'brand',
  pose = tone === 'warning' ? 'think' : undefined,
  children,
}: Props) {
  const warning = tone === 'warning';
  const tile = (
    <div className={warning ? 'state__icon-wrap state__icon-wrap--warning' : 'state__icon-wrap'}>
      <Icon size={32} color={warning ? 'var(--warning-ink)' : 'var(--brand)'} />
    </div>
  );
  return (
    <div className={pose ? `state state--${pose}` : 'state'} role={warning ? 'alert' : undefined}>
      {pose ? <Mascot pose={pose} fallback={tile} /> : tile}
      <div className="state__title">{title}</div>
      {description && <div className="state__desc">{description}</div>}
      {action && (
        <div className="state__actions">
          <button className="btn btn--primary" onClick={action.onClick}>{action.label}</button>
        </div>
      )}
      {actions && actions.length > 0 && (
        <div className="state__actions">
          {actions.map((item) => (
            <button
              key={item.label}
              type="button"
              className={`btn btn--${item.variant ?? 'primary'}`}
              onClick={item.onClick}
              disabled={item.disabled}
            >
              {item.label}
            </button>
          ))}
        </div>
      )}
      {children}
    </div>
  );
}
