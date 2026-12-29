// src/Frontend/AdminApp/web/components/patterns/FormSection.tsx
import React from 'react';

interface Props {
  title: React.ReactNode;
  description?: React.ReactNode;
  /** id of the heading, so a group inside can be labelled by it. */
  titleId?: string;
  /** Extra classes added to `form-section`. */
  className?: string;
  /** Shown at the right of the header. */
  headerExtra?: React.ReactNode;
  /** id of the body, for a toggle's aria-controls. */
  bodyId?: string;
  /** A folded card draws only its header. */
  collapsed?: boolean;
  /** Heading level: 2 right under the page title, 3 (default) inside a titled group. */
  level?: 2 | 3;
  children: React.ReactNode;
}

export function FormSection({ title, description, titleId, className, headerExtra, bodyId, collapsed = false, level = 3, children }: Props) {
  const Heading = `h${level}` as 'h2' | 'h3';
  return (
    <section className={className ? `form-section ${className}` : 'form-section'}>
      <div className={headerExtra ? 'form-section__hd form-section__hd--extra' : 'form-section__hd'}>
        <div className="form-section__hd-txt">
          <Heading className="form-section__title" id={titleId}>{title}</Heading>
          {description && <div className="form-section__desc">{description}</div>}
        </div>
        {headerExtra}
      </div>
      {collapsed ? null : (
        <div className="form-section__bd" id={bodyId}>
          {children}
        </div>
      )}
    </section>
  );
}
