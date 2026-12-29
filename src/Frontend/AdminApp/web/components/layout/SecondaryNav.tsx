// src/Frontend/AdminApp/web/components/layout/SecondaryNav.tsx
import React from 'react';
import { __ } from '@wordpress/i18n';
import { Link } from '@web/router/Link';
import type { AppRoutePatch } from '@core/routing/AppRoute';

interface Tab {
  id: string;
  label: string;
  to: AppRoutePatch;
  active?: boolean;
  count?: number;
}

export function SecondaryNav({ tabs }: { tabs: Tab[] }) {
  return (
    <nav className="sec-nav" aria-label={__('Section', 'minpin')}>
      {tabs.map((t) => (
        <Link key={t.id} to={t.to} className={`sec-nav__tab ${t.active ? 'active' : ''}`}>
          {t.label}{t.count !== undefined && ` (${t.count})`}
        </Link>
      ))}
    </nav>
  );
}
