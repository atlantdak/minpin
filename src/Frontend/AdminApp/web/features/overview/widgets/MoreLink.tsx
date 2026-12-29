// MoreLink.tsx — "View all ›" of an Overview card.
import React from 'react';
import type { AppRoutePatch } from '@core/routing/AppRoute';
import { Link } from '@web/router/Link';
import { IconChevronRight } from '@web/components/ui/Icons';

export function MoreLink({ to, label, about }: { to: AppRoutePatch; label: string; about: string }) {
  return (
    <Link to={to} className="ov-more" aria-label={`${label}: ${about}`}>
      <span>{label}</span>
      <IconChevronRight size={14} />
    </Link>
  );
}
