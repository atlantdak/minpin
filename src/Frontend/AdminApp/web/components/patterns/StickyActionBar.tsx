// src/Frontend/AdminApp/web/components/patterns/StickyActionBar.tsx
// P6: Replace .btn btn--* with <Button> component per TailAdmin Pro spec.
import React from 'react';
import { Button } from '@web/components/ui/Button';
import type { ButtonVariant } from '@web/components/ui/Button';

/** Maps StickyActionBar variant names to Button variant names. */
function mapVariant(v?: string): ButtonVariant {
  if (v === 'primary') return 'primary';
  if (v === 'danger') return 'danger';
  if (v === 'subtle' || v === 'default') return 'outline';
  return 'outline';
}

interface Action { id: string; label: string; onClick: () => void; variant?: 'primary' | 'default' | 'danger' | 'subtle'; disabled?: boolean; }
interface Props { info?: React.ReactNode; actions: Action[]; dirty?: boolean; className?: string; }

/**
 * Button order is the bar's rule, not the caller's: secondary actions
 * (Cancel, Discard) first, the primary action last — at the far right, where
 * the eye ends and the hand expects "go". Callers may list them in any order.
 */
export function orderActions<T extends { variant?: string }>(actions: T[]): T[] {
  return [
    ...actions.filter((a) => a.variant !== 'primary'),
    ...actions.filter((a) => a.variant === 'primary'),
  ];
}

export function StickyActionBar({ info, actions, dirty, className: extraClassName }: Props) {
  const className = ['sticky-bar', dirty ? 'sticky-bar--dirty' : '', extraClassName ?? '']
    .filter(Boolean)
    .join(' ');
  return (
    <div className={className}>
      {info && <div className="sticky-bar__info">{info}</div>}
      <div className="sticky-bar__actions">
        {orderActions(actions).map((a) => (
          <Button
            key={a.id}
            variant={mapVariant(a.variant)}
            size="sm"
            disabled={a.disabled}
            onClick={a.onClick}
          >
            {a.label}
          </Button>
        ))}
      </div>
    </div>
  );
}
