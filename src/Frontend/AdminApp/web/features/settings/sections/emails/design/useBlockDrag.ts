// Dragging a block of the email by its handle, with a mouse or a finger
// (pointer events). The list only shows where the block will land; the order
// changes on release. Escape and a cancelled gesture change nothing.
import * as React from 'react';

export interface BlockDrag {
  id: string;
  /** Place of the block in the list without it. */
  to: number;
}

export interface BlockDragOptions {
  order: string[];
  onMove: (id: string, to: number) => void;
}

/** The row of a block carries this attribute; its nested row belongs to it. */
export const DRAG_ROW = 'data-drag-row';

export function useBlockDrag({ order, onMove }: BlockDragOptions) {
  const [drag, setDrag] = React.useState<BlockDrag | null>(null);
  const live = React.useRef<BlockDrag | null>(null);
  const list = React.useRef<HTMLUListElement>(null);

  const update = (next: BlockDrag | null) => {
    live.current = next;
    setDrag(next);
  };

  /** How many of the other blocks have their middle above the pointer. */
  const placeAt = (id: string, y: number): number =>
    order.filter((other) => {
      if (other === id) return false;
      const row = list.current?.querySelector(`[${DRAG_ROW}="${other}"]`)?.getBoundingClientRect();
      return row !== undefined && y > row.top + row.height / 2;
    }).length;

  const dragging = drag !== null;
  // The page must not see Escape as "close the settings of the block".
  React.useEffect(() => {
    if (!dragging) return;
    const cancel = (event: KeyboardEvent) => {
      if (event.key !== 'Escape') return;
      event.preventDefault();
      event.stopPropagation();
      update(null);
    };
    document.addEventListener('keydown', cancel, true);
    return () => document.removeEventListener('keydown', cancel, true);
  }, [dragging]);

  const handleProps = (id: string) => ({
    onPointerDown: (event: React.PointerEvent<HTMLElement>) => {
      if (event.button !== 0) return;
      event.currentTarget.setPointerCapture?.(event.pointerId);
      update({ id, to: order.indexOf(id) });
    },
    onPointerMove: (event: React.PointerEvent<HTMLElement>) => {
      if (live.current?.id !== id) return;
      const to = placeAt(id, event.clientY);
      if (to !== live.current.to) update({ id, to });
    },
    onPointerUp: () => {
      const done = live.current;
      if (done?.id !== id) return;
      update(null);
      if (done.to !== order.indexOf(id)) onMove(id, done.to);
    },
    onPointerCancel: () => update(null),
  });

  return { drag, list, handleProps };
}
