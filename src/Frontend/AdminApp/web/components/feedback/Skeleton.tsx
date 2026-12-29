// src/Frontend/AdminApp/web/components/feedback/Skeleton.tsx
//
// The one look of a screen that has not loaded yet. Build the placeholder from
// the screen's own layout classes, with <Sk> where the data goes, so nothing
// moves when it arrives. CSS keeps it invisible for the first 200ms: a quick
// answer shows no placeholder at all (admin-spa.css, SKELETON).
import React from 'react';
import { __ } from '@wordpress/i18n';

export interface SkeletonProps {
  /** What is loading, for a screen reader. */
  label?: string;
  className?: string;
  children: React.ReactNode;
}

export function Skeleton({ label = __('Loading…', 'minpin'), className, children }: SkeletonProps) {
  return (
    <div role="status">
      <span className="sr-only">{label}</span>
      <div className={['sk', className].filter(Boolean).join(' ')} aria-hidden="true">{children}</div>
    </div>
  );
}

/** One block: a line of text by default. */
export function Sk({ w = '100%', h = 14, className = '' }: { w?: number | string; h?: number | string; className?: string }) {
  return <span className={`sk-block ${className}`.trim()} style={{ width: w, height: h }} />;
}

/** Tiles to choose from in New booking. */
export function SkTiles({ count }: { count: number }) {
  return (
    <div className="nb-tiles">
      {Array.from({ length: count }, (_, i) => (
        <div key={i} className="nb-tile sk-tile"><Sk w={`${70 - (i % 3) * 12}%`} /><Sk w="45%" h={12} /></div>
      ))}
    </div>
  );
}
