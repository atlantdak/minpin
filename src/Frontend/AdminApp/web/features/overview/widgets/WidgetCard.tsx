// src/Frontend/AdminApp/web/features/overview/widgets/WidgetCard.tsx
import React from 'react';

export interface WidgetCardProps {
  title: React.ReactNode;
  subtitle?: React.ReactNode;
  action?: React.ReactNode;
  footer?: React.ReactNode;
  bodyClassName?: string;
  className?: string;
  children: React.ReactNode;
}

export function WidgetCard({
  title,
  subtitle,
  action,
  footer,
  bodyClassName = 'ov-card__body',
  className = '',
  children,
}: WidgetCardProps) {
  const id = React.useId();
  return (
    <section
      aria-labelledby={id}
      className={`flex h-full flex-col rounded-2xl border border-line bg-surface shadow-soft ${className}`.trim()}
    >
      <header className="ov-card__head">
        <div className="min-w-0">
          <h2 id={id} className="m-0 text-title font-semibold tracking-title text-ink">{title}</h2>
          {subtitle && <p className="m-0 mt-1 text-meta text-ink-muted">{subtitle}</p>}
        </div>
        {action && <div className="shrink-0">{action}</div>}
      </header>
      <div className={`flex-1 ${bodyClassName}`}>{children}</div>
      {footer && <footer className="border-t border-line-soft px-5 py-3">{footer}</footer>}
    </section>
  );
}
