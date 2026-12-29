// src/Frontend/AdminApp/web/components/ui/Segmented.tsx
import React, { useLayoutEffect, useRef } from 'react';

export interface SegmentedOption {
  id: string;
  label: string;
  /** Shown muted after the label (under it when the segment is narrow). */
  count?: number;
}

interface Props {
  options: SegmentedOption[];
  value: string | null;
  onChange: (id: string) => void;
  /** Names the group for screen readers, e.g. "Status". */
  ariaLabel?: string;
}

/** True when a name of a segment is wider than the segment or takes a second line. */
const isCut = (seg: HTMLElement): boolean =>
  [...seg.children].some((item) => item.scrollWidth > item.clientWidth + 1 || [...item.children].some((part) => {
    const { offsetWidth, offsetHeight } = part as HTMLElement;
    return offsetWidth > item.clientWidth - 4 || offsetHeight > parseFloat(getComputedStyle(part).lineHeight) * 1.6;
  }));

/**
 * One choice out of a few, all in sight. On phone the segments share the full width equally; in a
 * language with longer words they take even rows (`data-rows` holds how many segments there are).
 */
export function Segmented({ options, value, onChange, ariaLabel }: Props) {
  const ref = useRef<HTMLDivElement>(null);
  const words = options.map((option) => `${option.label} ${option.count ?? ''}`).join('|');

  useLayoutEffect(() => {
    const seg = ref.current;
    if (!seg || typeof ResizeObserver === 'undefined') return;
    let width = -1;
    const fit = () => {
      if (seg.clientWidth === width) return;
      width = seg.clientWidth;
      seg.removeAttribute('data-rows');
      if (isCut(seg)) seg.setAttribute('data-rows', String(seg.children.length));
    };
    const observer = new ResizeObserver(fit);
    observer.observe(seg);
    fit();
    return () => observer.disconnect();
  }, [words]);

  return (
    <div ref={ref} className="seg" role="group" aria-label={ariaLabel}>
      {options.map((option) => (
        <button
          key={option.id}
          type="button"
          className="seg__item"
          aria-pressed={option.id === value}
          onClick={() => onChange(option.id)}
        >
          <span>{option.label}</span>
          {option.count !== undefined && <span className="seg__count">{option.count}</span>}
        </button>
      ))}
    </div>
  );
}
