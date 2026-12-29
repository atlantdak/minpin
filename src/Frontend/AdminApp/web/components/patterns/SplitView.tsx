import React, { useRef, useCallback, type ReactNode } from 'react';

// ---------------------------------------------------------------------------
// Types
// ---------------------------------------------------------------------------

export interface SplitViewProps {
  leftPane: ReactNode;
  rightPane: ReactNode;
  /** Current ratio of left pane width to total width — [0.2, 0.8] */
  ratio: number;
  onRatioChange: (next: number) => void;
  /** Minimum left pane width in px — used to clamp during drag */
  minLeftPx?: number;
  /** Minimum right pane width in px — used to clamp during drag */
  minRightPx?: number;
}

// ---------------------------------------------------------------------------
// Component
// ---------------------------------------------------------------------------

/**
 * Two-pane split layout with a draggable separator handle.
 *
 * - Drag to resize: pointer capture on the separator div.
 * - Keyboard resize: handled externally via onKeyDown prop.
 * - ARIA: role="separator" + aria-orientation + aria-valuenow/min/max.
 *
 * The caller owns `ratio` state (via useSplitRatio) — this is a controlled
 * component. onRatioChange fires on every pointer move while dragging.
 */
export function SplitView({
  leftPane,
  rightPane,
  ratio,
  onRatioChange,
  minLeftPx = 280,
  minRightPx = 480,
}: SplitViewProps) {
  const containerRef = useRef<HTMLDivElement>(null);
  const dragging = useRef(false);

  // -------------------------------------------------------------------------
  // Drag handlers — pointer capture keeps events on the separator even when
  // the cursor moves outside it during a fast drag.
  // -------------------------------------------------------------------------

  const handlePointerDown = useCallback((e: React.PointerEvent<HTMLDivElement>) => {
    dragging.current = true;
    // setPointerCapture keeps events on the handle even if cursor leaves it.
    // Guard + try/catch: jsdom doesn't implement pointer capture and some
    // mobile browsers may throw on certain pointer types.
    const el = e.currentTarget as HTMLDivElement;
    if (typeof el.setPointerCapture === 'function') {
      try {
        el.setPointerCapture(e.pointerId);
      } catch {
        // Silently ignore — pointer capture is an optimisation, not required
        // for correct drag behaviour (the container handles pointer events too).
      }
    }
  }, []);

  const handlePointerMove = useCallback(
    (e: React.PointerEvent<HTMLDivElement>) => {
      if (!dragging.current || !containerRef.current) return;
      const rect = containerRef.current.getBoundingClientRect();
      const totalWidth = rect.width;
      if (totalWidth === 0) return;
      const x = e.clientX - rect.left;
      const minRatio = minLeftPx / totalWidth;
      const maxRatio = 1 - minRightPx / totalWidth;
      const newRatio = Math.max(minRatio, Math.min(maxRatio, x / totalWidth));
      onRatioChange(newRatio);
    },
    [onRatioChange, minLeftPx, minRightPx],
  );

  const handlePointerUp = useCallback(() => {
    dragging.current = false;
  }, []);

  // -------------------------------------------------------------------------
  // Keyboard resize
  // -------------------------------------------------------------------------

  const handleKeyDown = useCallback(
    (e: React.KeyboardEvent<HTMLDivElement>) => {
      const STEP = 0.05;
      switch (e.key) {
        case 'ArrowRight':
          e.preventDefault();
          onRatioChange(ratio + STEP);
          break;
        case 'ArrowLeft':
          e.preventDefault();
          onRatioChange(ratio - STEP);
          break;
        case 'Home':
          e.preventDefault();
          onRatioChange(0.2);
          break;
        case 'End':
          e.preventDefault();
          onRatioChange(0.8);
          break;
        default:
          break;
      }
    },
    [ratio, onRatioChange],
  );

  // -------------------------------------------------------------------------
  // Render
  // -------------------------------------------------------------------------

  const leftPct = `${(ratio * 100).toFixed(2)}%`;

  return (
    <div
      ref={containerRef}
      className="minpin-split-view"
      style={{
        display: 'grid',
        // Use `1fr` for the right column so the grid total stays at exactly the
        // container width. `${leftPct} 4px ${rightPct}` would sum to 100% + 4px,
        // overflowing the container and clipping the right pane when
        // overflow:hidden is applied.
        gridTemplateColumns: `${leftPct} 4px 1fr`,
        height: '100%',
        overflow: 'hidden',
      }}
    >
      <div className="minpin-split-view__left" style={{ overflow: 'hidden' }}>
        {leftPane}
      </div>

      <div
        role="separator"
        aria-orientation="vertical"
        aria-valuenow={Math.round(ratio * 100)}
        aria-valuemin={20}
        aria-valuemax={80}
        tabIndex={0}
        className="minpin-split-view__handle"
        style={{ cursor: 'col-resize', userSelect: 'none' }}
        onPointerDown={handlePointerDown}
        onPointerMove={handlePointerMove}
        onPointerUp={handlePointerUp}
        onKeyDown={handleKeyDown}
      />

      <div className="minpin-split-view__right" style={{ overflow: 'hidden' }}>
        {rightPane}
      </div>
    </div>
  );
}
