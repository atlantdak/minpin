/**
 * useBookingSelection — M1.9
 *
 * Set-based selection state hook for the bookings list.
 * Manages which booking IDs are selected for batch actions.
 */
import { useState, useCallback } from 'react';

export interface BookingSelectionHook {
  selectedIds: Set<number>;
  count: number;
  toggle: (id: number, checked: boolean) => void;
  clear: () => void;
  selectAll: (ids: number[]) => void;
  setFailed: (failedIds: number[]) => void;
  /**
   * Keep only the selected ids among `ids` (the rows on screen); never adds any. Ids kept
   * selected after a failed batch (setFailed) go too once their rows leave the screen.
   */
  retain: (ids: number[]) => void;
}

export function useBookingSelection(): BookingSelectionHook {
  const [selectedIds, setSelectedIds] = useState<Set<number>>(new Set());

  const toggle = useCallback((id: number, checked: boolean) => {
    setSelectedIds((prev) => {
      const next = new Set(prev);
      if (checked) {
        next.add(id);
      } else {
        next.delete(id);
      }
      return next;
    });
  }, []);

  const clear = useCallback(() => {
    setSelectedIds(new Set());
  }, []);

  const selectAll = useCallback((ids: number[]) => {
    setSelectedIds(new Set(ids));
  }, []);

  // After a batch action, keep only failed ids selected for retry
  const setFailed = useCallback((failedIds: number[]) => {
    setSelectedIds(new Set(failedIds));
  }, []);

  // The selection only ever holds the setFailed ids or ticks, so filtering the one Set keeps both
  // consistent. Nothing dropped → the same Set, so calling it after every settle costs no render.
  const retain = useCallback((ids: number[]) => {
    setSelectedIds((prev) => {
      const keep = new Set(ids);
      const next = new Set(Array.from(prev).filter((id) => keep.has(id)));
      return next.size === prev.size ? prev : next;
    });
  }, []);

  return {
    selectedIds,
    count: selectedIds.size,
    toggle,
    clear,
    selectAll,
    setFailed,
    retain,
  };
}
