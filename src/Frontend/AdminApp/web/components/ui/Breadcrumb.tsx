import { __ } from '@wordpress/i18n';
import * as React from 'react';
import { useMediaQuery } from '@web/hooks/useMediaQuery';

export interface Crumb {
  label: string;
  href?: string;
  onClick?: (e: React.MouseEvent) => void;
}

export interface BreadcrumbProps {
  items: Crumb[];
  className?: string;
}

const PHONE_QUERY = '(max-width: 767px)';

export function Breadcrumb({ items, className }: BreadcrumbProps) {
  // Task 8 (phone, global behaviour also applied here for consistency with
  // PageHeader's own breadcrumb): only a compact "‹ {nearest parent}" link.
  const isPhone = useMediaQuery(PHONE_QUERY);
  if (isPhone) {
    const parent = items.length > 1 ? items[items.length - 2] : undefined;
    if (!parent) return null;
    return (
      <nav aria-label={__('Breadcrumb', 'minpin')} className={['breadcrumb', 'breadcrumb--phone', className].filter(Boolean).join(' ')}>
        {parent.href ? (
          <a href={parent.href} onClick={parent.onClick} className="breadcrumb__back">
            <span aria-hidden="true">‹</span> {parent.label}
          </a>
        ) : (
          <span className="breadcrumb__back">
            <span aria-hidden="true">‹</span> {parent.label}
          </span>
        )}
      </nav>
    );
  }

  return (
    <nav aria-label={__('Breadcrumb', 'minpin')} className={['breadcrumb', className].filter(Boolean).join(' ')}>
      <ol>
        {items.map((c, i) => {
          const isLast = i === items.length - 1;
          return (
            <li key={`${c.label}-${i}`}>
              {isLast || !c.href ? (
                <span aria-current={isLast ? 'page' : undefined}>{c.label}</span>
              ) : (
                <a href={c.href} onClick={c.onClick}>
                  {c.label}
                </a>
              )}
              {!isLast && (
                <span className="breadcrumb__sep" aria-hidden="true">
                  ›
                </span>
              )}
            </li>
          );
        })}
      </ol>
    </nav>
  );
}
