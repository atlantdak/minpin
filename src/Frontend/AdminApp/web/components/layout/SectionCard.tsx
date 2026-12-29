// src/Frontend/AdminApp/web/components/layout/SectionCard.tsx
import React from 'react';

interface Props {
  title?: string;
  actions?: React.ReactNode;
  children: React.ReactNode;
  flush?: boolean;
}

export function SectionCard({ title, actions, children, flush }: Props) {
  return (
    <div className="section-card">
      {(title || actions) && (
        <div className="section-card__head">
          {title && <span className="section-card__title">{title}</span>}
          {actions && <div>{actions}</div>}
        </div>
      )}
      <div className={`section-card__bd${flush ? ' section-card__bd--flush' : ''}`}>
        {children}
      </div>
    </div>
  );
}
